<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Contract\SchemaConnection;
use Scriptlog\Console\Service\SchemaMigrationService;

final class SchemaMigrationServiceTest extends TestCase
{
    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sl-mig-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
    }

    protected function tearDown(): void
    {
        $items = glob($this->dir . '/*');
        if (is_array($items)) {
            foreach ($items as $item) {
                @unlink($item);
            }
        }
        @rmdir($this->dir);
    }

    public function testDiscoversMigrationsInFilenameOrder(): void
    {
        $this->writeNewStyle('migrate-b-second.php', 'b_second', array('tbl_b'));
        $this->writeNewStyle('migrate-a-first.php', 'a_first', array('tbl_a'));
        $svc = $this->service();

        $list = $svc->discovered();

        $this->assertSame(array('migrate-a-first.php', 'migrate-b-second.php'), array_column($list, 'migration'));
    }

    public function testStatusMarksPendingAndApplied(): void
    {
        $this->writeNewStyle('migrate-a-first.php', 'a_first', array('tbl_a'));
        $conn = $this->fakeConn(array(array('migration' => 'migrate-a-first.php', 'batch' => 1, 'executed_at' => '2026-12-18 00:00:00')));
        $svc = new SchemaMigrationService($conn, $this->dir, $this->dir);

        $status = $svc->status();

        $this->assertCount(1, $status);
        $this->assertSame('applied', $status[0]['status']);
        $this->assertSame(1, $status[0]['batch']);
    }

    public function testDryRunDoesNotExecuteOrRecord(): void
    {
        $this->writeNewStyle('migrate-a-first.php', 'a_first', array('tbl_a'));
        $conn = $this->fakeConn(array());
        $svc = new SchemaMigrationService($conn, $this->dir, $this->dir);

        $result = $svc->migrate(0, true);

        $this->assertTrue($result['dry_run']);
        $this->assertSame(array('migrate-a-first.php'), $result['applied']);
        $this->assertSame(0, $conn->execCount);
        $this->assertSame(array(), $conn->inserted);
    }

    public function testMigrateAppliesPendingNewStyleAndRecordsBatch(): void
    {
        $this->writeNewStyle('migrate-a-first.php', 'a_first', array('tbl_a'));
        $this->writeNewStyle('migrate-b-second.php', 'b_second', array('tbl_b'));
        $conn = $this->fakeConn(array(array('migration' => 'migrate-a-first.php', 'batch' => 1, 'executed_at' => '2026-12-18 00:00:00')));
        $svc = new SchemaMigrationService($conn, $this->dir, $this->dir);

        $result = $svc->migrate(0, false);

        $this->assertFalse($result['dry_run']);
        $this->assertSame(array('migrate-b-second.php'), $result['applied']);
        $this->assertCount(1, $conn->inserted);
        $this->assertSame('migrate-b-second.php', $conn->inserted[0]['migration']);
        $this->assertSame(2, $conn->inserted[0]['batch']);
        $this->assertFileExists($this->dir . '/.migrate-b-second.ran');
    }

    public function testMigrateRespectsStepLimit(): void
    {
        $this->writeNewStyle('migrate-a-first.php', 'a_first', array('tbl_a'));
        $this->writeNewStyle('migrate-b-second.php', 'b_second', array('tbl_b'));
        $conn = $this->fakeConn(array());
        $svc = new SchemaMigrationService($conn, $this->dir, $this->dir);

        $result = $svc->migrate(1, false);

        $this->assertSame(array('migrate-a-first.php'), $result['applied']);
        $this->assertCount(1, $conn->inserted);
    }

    public function testLegacyProceduralScriptIsReportedAsNonReversible(): void
    {
        $this->writeLegacy('migrate-legacy.php');
        $svc = $this->service();

        $list = $svc->discovered();

        $this->assertCount(1, $list);
        $this->assertSame('legacy', $list[0]['kind']);
        $this->assertFalse($list[0]['reversible']);
    }

    public function testRollbackReversesLastBatchNewStyleOnly(): void
    {
        $this->writeNewStyle('migrate-a-first.php', 'a_first', array('tbl_a'));
        $conn = $this->fakeConn(array(array('migration' => 'migrate-a-first.php', 'batch' => 1, 'executed_at' => '2026-12-18 00:00:00')));
        $svc = new SchemaMigrationService($conn, $this->dir, $this->dir);

        $result = $svc->rollback(0, false);

        $this->assertFalse($result['dry_run']);
        $this->assertSame(array('migrate-a-first.php'), $result['rolled_back']);
        $this->assertSame(array('migrate-a-first.php'), $conn->deleted);
        $this->assertFileExists($this->dir . '/.migrate-a-first.down');
    }

    public function testRollbackReportsNonReversibleLegacy(): void
    {
        $this->writeLegacy('migrate-legacy.php');
        $conn = $this->fakeConn(array(array('migration' => 'migrate-legacy.php', 'batch' => 1, 'executed_at' => '2026-12-18 00:00:00')));
        $svc = new SchemaMigrationService($conn, $this->dir, $this->dir);

        $result = $svc->rollback(0, false);

        $this->assertSame(array(), $result['rolled_back']);
        $this->assertSame(array('migrate-legacy.php'), $result['skipped']);
    }

    public function testCreateScaffoldsMigrationFile(): void
    {
        $svc = $this->service();

        $path = $svc->create('Add Example Table');

        $this->assertFileExists($path);
        $content = (string) file_get_contents($path);
        $this->assertStringContainsString("PHP_SAPI !== 'cli'", $content);
        $this->assertStringContainsString("'up'", $content);
        $this->assertStringContainsString("'down'", $content);
        $this->assertStringContainsString('add-example-table', $content);
    }

    private function service(): SchemaMigrationService
    {
        return new SchemaMigrationService($this->fakeConn(array()), $this->dir, $this->dir);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return SchemaConnection
     */
    private function fakeConn(array $rows): SchemaConnection
    {
        return new class($rows) implements SchemaConnection {
            /** @var array<int, array<string, mixed>> */
            public $rows;
            /** @var int */
            public $execCount = 0;
            /** @var array<int, array<string, mixed>> */
            public $inserted = array();
            /** @var array<int, string> */
            public $deleted = array();
            /** @param array<int, array<string, mixed>> $rows */
            public function __construct(array $rows) { $this->rows = $rows; }
            public function execute(string $sql, array $params = array()): void { $this->execCount++; }
            public function query(string $sql, array $params = array()): array
            {
                if (strpos($sql, 'MAX(batch)') !== false) {
                    $max = 0;
                    foreach ($this->rows as $row) {
                        $b = (int) ($row['batch'] ?? 0);
                        if ($b > $max) { $max = $b; }
                    }
                    return array(array('max_batch' => $max));
                }
                if (strpos($sql, 'SELECT migration, batch, executed_at') !== false) {
                    return $this->rows;
                }
                if (strpos($sql, 'SELECT') === 0) {
                    return $this->rows;
                }
                if (strpos($sql, 'INSERT INTO') === 0) {
                    $this->inserted[] = $params;
                    $this->rows[] = array('migration' => (string) ($params['migration'] ?? ''), 'batch' => (int) ($params['batch'] ?? 0), 'executed_at' => (string) ($params['executed_at'] ?? ''));
                    return array();
                }
                if (strpos($sql, 'DELETE FROM') === 0) {
                    $this->deleted[] = (string) ($params['migration'] ?? '');
                    $remaining = array();
                    foreach ($this->rows as $row) {
                        if ((string) ($row['migration'] ?? '') !== (string) ($params['migration'] ?? '')) {
                            $remaining[] = $row;
                        }
                    }
                    $this->rows = $remaining;
                    return array();
                }
                $this->execCount++;
                return array();
            }
            public function table(string $name): string { return 'tpglkl_' . $name; }
            public function prefix(): string { return 'tpglkl_'; }
            public function pdo(): \PDO { return new \PDO('sqlite::memory:'); }
        };
    }

    private function writeNewStyle(string $file, string $name, array $tables): void
    {
        $tablesExport = var_export($tables, true);
        $content = <<<'PHP'
<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$migration = (static function (): array {
    return array(
        'name' => '__NAME__',
        'tables' => __TABLES__,
        'up' => static function (PDO $pdo, string $prefix): void {
            file_put_contents('__MARK__', 'up');
        },
        'down' => static function (PDO $pdo, string $prefix): void {
            file_put_contents('__DOWN__', 'down');
        },
    );
})();
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    exit(0);
}
return $migration;
PHP;
        $content = str_replace('__NAME__', $name, $content);
        $content = str_replace('__TABLES__', $tablesExport, $content);
        $content = str_replace('__MARK__', $this->dir . '/.' . str_replace('.php', '.ran', $file), $content);
        $content = str_replace('__DOWN__', $this->dir . '/.' . str_replace('.php', '.down', $file), $content);
        file_put_contents($this->dir . '/' . $file, $content);
    }

    private function writeLegacy(string $file): void
    {
        $content = "<?php\nif (PHP_SAPI !== 'cli') { http_response_code(404); exit; }\necho 'legacy';\n";
        file_put_contents($this->dir . '/' . $file, $content);
    }
}
