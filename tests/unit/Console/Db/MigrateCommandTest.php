<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Db\MigrateCommand;
use Scriptlog\Console\Command\Db\MigrateCreateCommand;
use Scriptlog\Console\Command\Db\MigrateRollbackCommand;
use Scriptlog\Console\Command\Db\MigrateStatusCommand;
use Scriptlog\Console\Contract\SchemaConnection;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\SchemaMigrationService;

final class MigrateCommandTest extends TestCase
{
    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sl-migcmd-' . bin2hex(random_bytes(4));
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

    public function testMigrateStatusListsPending(): void
    {
        $this->writeNewStyle('migrate-a-first.php');
        $cmd = new MigrateStatusCommand($this->service());
        $out = $this->mem();
        $err = $this->mem();

        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'db:migrate:status', '--json')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        rewind($out);
        $json = json_decode(stream_get_contents($out), true);
        $this->assertSame('scriptlog-cli/1', $json['schema']);
        $this->assertCount(1, $json['data']['migrations']);
        $this->assertSame('pending', $json['data']['migrations'][0]['status']);
    }

    public function testMigrateDryRunDoesNotApply(): void
    {
        $this->writeNewStyle('migrate-a-first.php');
        $cmd = new MigrateCommand($this->service());
        $out = $this->mem();
        $err = $this->mem();

        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'db:migrate', '--dry-run')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertFileDoesNotExist($this->dir . '/.migrate-a-first.ran');
    }

    public function testMigrateAppliesPending(): void
    {
        $this->writeNewStyle('migrate-a-first.php');
        $cmd = new MigrateCommand($this->service());
        $out = $this->mem();
        $err = $this->mem();

        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'db:migrate')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertFileExists($this->dir . '/.migrate-a-first.ran');
    }

    public function testMigrateCreateScaffoldsFile(): void
    {
        $cmd = new MigrateCreateCommand($this->service());
        $out = $this->mem();
        $err = $this->mem();

        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'db:migrate:create', 'Add Example Table')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $files = glob($this->dir . '/migrate-*.php');
        $this->assertNotEmpty($files);
    }

    public function testRollbackDryRunReports(): void
    {
        $this->writeNewStyle('migrate-a-first.php');
        $svc = $this->service(array(array('migration' => 'migrate-a-first.php', 'batch' => 1, 'executed_at' => '2026-12-18 00:00:00')));
        $cmd = new MigrateRollbackCommand($svc);
        $out = $this->mem();
        $err = $this->mem();

        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'db:migrate:rollback', '--dry-run', '--json')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        rewind($out);
        $json = json_decode(stream_get_contents($out), true);
        $this->assertTrue($json['data']['dry_run']);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function service(array $rows = array()): SchemaMigrationService
    {
        return new SchemaMigrationService($this->fakeConn($rows), $this->dir, $this->dir);
    }

    /**
     * @return resource
     */
    private function mem()
    {
        return fopen('php://memory', 'w+');
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function fakeConn(array $rows): SchemaConnection
    {
        return new class($rows) implements SchemaConnection {
            /** @var array<int, array<string, mixed>> */
            public $rows;
            /** @param array<int, array<string, mixed>> $rows */
            public function __construct(array $rows) { $this->rows = $rows; }
            public function execute(string $sql, array $params = array()): void { }
            public function query(string $sql, array $params = array()): array
            {
                if (strpos($sql, 'MAX(batch)') !== false) {
                    $max = 0;
                    foreach ($this->rows as $row) { $b = (int) ($row['batch'] ?? 0); if ($b > $max) { $max = $b; } }
                    return array(array('max_batch' => $max));
                }
                if (strpos($sql, 'INSERT INTO') === 0) {
                    $this->rows[] = array('migration' => (string) ($params['migration'] ?? ''), 'batch' => (int) ($params['batch'] ?? 0), 'executed_at' => (string) ($params['executed_at'] ?? ''));
                    return array();
                }
                if (strpos($sql, 'DELETE FROM') === 0) {
                    $remaining = array();
                    foreach ($this->rows as $row) {
                        if ((string) ($row['migration'] ?? '') !== (string) ($params['migration'] ?? '')) { $remaining[] = $row; }
                    }
                    $this->rows = $remaining;
                    return array();
                }
                return $this->rows;
            }
            public function table(string $name): string { return 'tpglkl_' . $name; }
            public function prefix(): string { return 'tpglkl_'; }
            public function pdo(): \PDO { return new \PDO('sqlite::memory:'); }
        };
    }

    private function writeNewStyle(string $file): void
    {
        $mark = $this->dir . '/.' . str_replace('.php', '.ran', $file);
        $down = $this->dir . '/.' . str_replace('.php', '.down', $file);
        $content = "<?php\nif (PHP_SAPI !== 'cli') { http_response_code(404); exit; }\n\$migration = (static function (): array { return array('name'=>'x','tables'=>array('tbl_x'),'up'=>static function (PDO \$pdo, string \$prefix): void { file_put_contents(" . var_export($mark, true) . ", 'up'); }, 'down'=>static function (PDO \$pdo, string \$prefix): void { file_put_contents(" . var_export($down, true) . ", 'down'); }); })();\nif (realpath((string) (\$_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) { exit(0); }\nreturn \$migration;\n";
        file_put_contents($this->dir . '/' . $file, $content);
    }
}
