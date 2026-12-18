<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\SchemaConnection;
use Scriptlog\Console\Exception\UnavailableException;
use Scriptlog\Console\Exception\UsageException;

/**
 * Runs install/migrate-*.php scripts and tracks them in tbl_migrations.
 *
 * New-style migrations return an array with up/down callables and are
 * inspectable/dry-runnable. Legacy procedural migrations are executed as
 * standalone scripts and are recorded as non-reversible.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
final class SchemaMigrationService
{
    /** @var SchemaConnection */
    private $connection;

    /** @var string */
    private $migrationsDir;

    /** @var string */
    private $appRoot;

    /**
     * @param SchemaConnection $connection Schema connection
     * @param string $migrationsDir Directory containing migrate-*.php scripts
     * @param string $appRoot Application root for standalone script execution
     */
    public function __construct(SchemaConnection $connection, string $migrationsDir, string $appRoot)
    {
        $this->connection = $connection;
        $this->migrationsDir = rtrim($migrationsDir, DIRECTORY_SEPARATOR);
        $this->appRoot = rtrim($appRoot, DIRECTORY_SEPARATOR);
    }

    /**
     * Discover migration scripts in filename order.
     *
     * @return array<int, array{migration:string,path:string,kind:string,reversible:bool,tables:array<int,string>}>
     */
    public function discovered(): array
    {
        $files = glob($this->migrationsDir . DIRECTORY_SEPARATOR . 'migrate-*.php');
        if (!is_array($files)) {
            $files = array();
        }
        sort($files, SORT_STRING);

        $items = array();
        foreach ($files as $path) {
            $name = basename($path);
            $meta = $this->inspect($path);
            $items[] = array(
                'migration' => $name,
                'path' => $path,
                'kind' => $meta['kind'],
                'reversible' => $meta['reversible'],
                'tables' => $meta['tables'],
            );
        }

        return $items;
    }

    /**
     * Return migration status rows.
     *
     * @return array<int, array{migration:string,status:string,batch:int|null,executed_at:string|null,kind:string,reversible:bool,tables:array<int,string>}>
     */
    public function status(): array
    {
        $applied = $this->appliedMap();
        $rows = array();
        foreach ($this->discovered() as $item) {
            $record = $applied[$item['migration']] ?? null;
            $rows[] = array(
                'migration' => $item['migration'],
                'status' => $record === null ? 'pending' : 'applied',
                'batch' => $record === null ? null : (int) $record['batch'],
                'executed_at' => $record === null ? null : (string) $record['executed_at'],
                'kind' => $item['kind'],
                'reversible' => $item['reversible'],
                'tables' => $item['tables'],
            );
        }
        return $rows;
    }

    /**
     * Apply pending migrations.
     *
     * @param int $step Maximum number of migrations to apply (0 = all)
     * @param bool $dryRun Report only, do not execute
     * @return array{dry_run:bool,applied:array<int,string>,skipped:array<int,string>,planned:array<int,array{migration:string,kind:string,tables:array<int,string>}>}
     */
    public function migrate(int $step = 0, bool $dryRun = false): array
    {
        if ($step < 0) {
            throw new UsageException('Step must be zero or a positive integer.');
        }

        $appliedMap = $this->appliedMap();
        $pending = array();
        foreach ($this->discovered() as $item) {
            if (!isset($appliedMap[$item['migration']])) {
                $pending[] = $item;
            }
        }

        if ($step > 0) {
            $pending = array_slice($pending, 0, $step);
        }

        $planned = array();
        foreach ($pending as $item) {
            $planned[] = array('migration' => $item['migration'], 'kind' => $item['kind'], 'tables' => $item['tables']);
        }

        if ($dryRun) {
            $names = array();
            foreach ($pending as $item) {
                $names[] = $item['migration'];
            }
            return array('dry_run' => true, 'applied' => $names, 'skipped' => array(), 'planned' => $planned);
        }

        $this->ensureTrackingTable();
        $batch = $this->nextBatch();
        $applied = array();
        $skipped = array();

        foreach ($pending as $item) {
            if ($item['kind'] === 'new') {
                $migration = $this->loadNewStyle($item['path']);
                $up = $migration['up'] ?? null;
                if (!is_callable($up)) {
                    throw new \RuntimeException('Migration has no callable up(): ' . $item['migration']);
                }
                $up($this->connection->pdo(), $this->connection->prefix());
                $this->record($item['migration'], $batch);
                $applied[] = $item['migration'];
                continue;
            }

            // Legacy procedural script: run as standalone PHP process for isolation.
            $ok = $this->runLegacyScript($item['path']);
            if (!$ok) {
                throw new \RuntimeException('Legacy migration failed: ' . $item['migration']);
            }
            $this->record($item['migration'], $batch);
            $applied[] = $item['migration'];
        }

        return array('dry_run' => false, 'applied' => $applied, 'skipped' => $skipped, 'planned' => $planned);
    }

    /**
     * Roll back migrations from the latest batch (or N steps).
     *
     * @param int $step Number of migrations to roll back (0 = whole last batch)
     * @param bool $dryRun Report only, do not execute
     * @return array{dry_run:bool,rolled_back:array<int,string>,skipped:array<int,string>,planned:array<int,array{migration:string,kind:string,reversible:bool}>}
     */
    public function rollback(int $step = 0, bool $dryRun = false): array
    {
        if ($step < 0) {
            throw new UsageException('Step must be zero or a positive integer.');
        }

        $applied = $this->appliedRows();
        if ($applied === array()) {
            return array('dry_run' => $dryRun, 'rolled_back' => array(), 'skipped' => array(), 'planned' => array());
        }

        $lastBatch = 0;
        foreach ($applied as $row) {
            $batch = (int) ($row['batch'] ?? 0);
            if ($batch > $lastBatch) {
                $lastBatch = $batch;
            }
        }

        $targets = array();
        foreach (array_reverse($applied) as $row) {
            $batch = (int) ($row['batch'] ?? 0);
            if ($step === 0) {
                if ($batch === $lastBatch) {
                    $targets[] = (string) ($row['migration'] ?? '');
                }
            } else {
                $targets[] = (string) ($row['migration'] ?? '');
            }
        }
        if ($step > 0) {
            $targets = array_slice($targets, 0, $step);
        }

        $byName = array();
        foreach ($this->discovered() as $item) {
            $byName[$item['migration']] = $item;
        }

        $planned = array();
        foreach ($targets as $name) {
            $item = $byName[$name] ?? array('kind' => 'legacy', 'reversible' => false);
            $planned[] = array('migration' => $name, 'kind' => (string) $item['kind'], 'reversible' => (bool) $item['reversible']);
        }

        if ($dryRun) {
            $rolled = array();
            $skipped = array();
            foreach ($planned as $item) {
                if ($item['reversible']) {
                    $rolled[] = $item['migration'];
                } else {
                    $skipped[] = $item['migration'];
                }
            }
            return array('dry_run' => true, 'rolled_back' => $rolled, 'skipped' => $skipped, 'planned' => $planned);
        }

        $rolledBack = array();
        $skipped = array();
        foreach ($targets as $name) {
            $item = $byName[$name] ?? null;
            if ($item === null || $item['kind'] !== 'new' || !$item['reversible']) {
                $skipped[] = $name;
                continue;
            }
            $migration = $this->loadNewStyle((string) $item['path']);
            $down = $migration['down'] ?? null;
            if (!is_callable($down)) {
                $skipped[] = $name;
                continue;
            }
            $down($this->connection->pdo(), $this->connection->prefix());
            $this->forget($name);
            $rolledBack[] = $name;
        }

        return array('dry_run' => false, 'rolled_back' => $rolledBack, 'skipped' => $skipped, 'planned' => $planned);
    }

    /**
     * Scaffold a new migration script.
     *
     * @param string $name Human-readable migration name
     * @return string Created file path
     */
    public function create(string $name): string
    {
        $slug = $this->slugify($name);
        if ($slug === '') {
            throw new UsageException('Migration name must contain at least one letter or number.');
        }

        $file = $this->migrationsDir . DIRECTORY_SEPARATOR . 'migrate-' . $slug . '.php';
        if (file_exists($file)) {
            throw new UsageException('Migration already exists: ' . basename($file));
        }

        $tableName = 'tbl_' . str_replace('-', '_', $slug);
        $template = $this->template($name, $slug, $tableName);
        $written = @file_put_contents($file, $template, LOCK_EX);
        if ($written === false) {
            throw new \RuntimeException('Failed to write migration file: ' . $file);
        }

        return $file;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function appliedMap(): array
    {
        $map = array();
        foreach ($this->appliedRows() as $row) {
            $name = (string) ($row['migration'] ?? '');
            if ($name !== '') {
                $map[$name] = $row;
            }
        }
        return $map;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function appliedRows(): array
    {
        try {
            $table = $this->connection->table('tbl_migrations');
            $rows = $this->connection->query('SELECT migration, batch, executed_at FROM ' . $this->quoteIdentifier($table) . ' ORDER BY batch ASC, id ASC');
            return $rows;
        } catch (\Throwable $e) {
            return array();
        }
    }

    private function ensureTrackingTable(): void
    {
        $table = $this->connection->table('tbl_migrations');
        $sql = "CREATE TABLE IF NOT EXISTS " . $this->quoteIdentifier($table) . " (
            id BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) NOT NULL,
            batch INT NOT NULL DEFAULT 1,
            executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_cli_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $this->connection->execute($sql);
    }

    private function nextBatch(): int
    {
        $table = $this->connection->table('tbl_migrations');
        try {
            $rows = $this->connection->query('SELECT MAX(batch) AS max_batch FROM ' . $this->quoteIdentifier($table));
            $max = isset($rows[0]['max_batch']) ? (int) $rows[0]['max_batch'] : 0;
            return $max + 1;
        } catch (\Throwable $e) {
            return 1;
        }
    }

    private function record(string $migration, int $batch): void
    {
        $table = $this->connection->table('tbl_migrations');
        $sql = 'INSERT INTO ' . $this->quoteIdentifier($table) . ' (migration, batch, executed_at) VALUES (:migration, :batch, :executed_at)';
        $this->connection->query($sql, array(
            'migration' => $migration,
            'batch' => $batch,
            'executed_at' => gmdate('Y-m-d H:i:s'),
        ));
    }

    private function forget(string $migration): void
    {
        $table = $this->connection->table('tbl_migrations');
        $sql = 'DELETE FROM ' . $this->quoteIdentifier($table) . ' WHERE migration = :migration';
        $this->connection->query($sql, array('migration' => $migration));
    }

    /**
     * @param string $path Migration file path
     * @return array{kind:string,reversible:bool,tables:array<int,string>}
     */
    private function inspect(string $path): array
    {
        if (!$this->isNewStyleFile($path)) {
            return array('kind' => 'legacy', 'reversible' => false, 'tables' => array());
        }

        try {
            $migration = $this->loadNewStyle($path);
        } catch (\Throwable $e) {
            return array('kind' => 'new', 'reversible' => false, 'tables' => array());
        }

        $tables = array();
        if (isset($migration['tables']) && is_array($migration['tables'])) {
            foreach ($migration['tables'] as $table) {
                if (is_string($table) && $table !== '') {
                    $tables[] = $table;
                }
            }
        }

        return array(
            'kind' => 'new',
            'reversible' => isset($migration['down']) && is_callable($migration['down']),
            'tables' => $tables,
        );
    }

    private function isNewStyleFile(string $path): bool
    {
        $content = @file_get_contents($path);
        if (!is_string($content)) {
            return false;
        }
        return strpos($content, '$migration') !== false
            && (strpos($content, "return \$migration") !== false || strpos($content, 'return (static function') !== false)
            && strpos($content, "'up'") !== false;
    }

    /**
     * @param string $path Migration file path
     * @return array<string, mixed>
     */
    private function loadNewStyle(string $path): array
    {
        $result = require $path;
        if (!is_array($result)) {
            throw new \RuntimeException('New-style migration must return an array: ' . basename($path));
        }
        return $result;
    }

    private function runLegacyScript(string $path): bool
    {
        $php = defined('PHP_BINARY') ? PHP_BINARY : 'php';
        $command = 'cd ' . escapeshellarg($this->appRoot) . ' && ' . escapeshellarg($php) . ' ' . escapeshellarg($path);
        $output = array();
        $exitCode = 1;
        exec($command . ' 2>&1', $output, $exitCode);
        return $exitCode === 0;
    }

    private function slugify(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        if (!is_string($slug)) {
            $slug = '';
        }
        $slug = trim($slug, '-');
        return $slug;
    }

    private function quoteIdentifier(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new \RuntimeException('Unsafe SQL identifier: ' . $name);
        }
        return '`' . $name . '`';
    }

    private function template(string $name, string $slug, string $tableName): string
    {
        $title = $name;
        $safeSlug = $slug;
        $safeTable = $tableName;
        $date = gmdate('Y-m-d H:i:s') . ' UTC';
        $phpOpen = '<' . '?php';
        return $phpOpen . "\n\n/**\n * " . $title . " migration.\n *\n * Generated: " . $date . "\n */\n\nif (PHP_SAPI !== 'cli') {\n    http_response_code(404);\n    exit;\n}\n\n" .
            "\$migration = (static function (): array {\n" .
            "    return array(\n" .
            "        'name' => '" . $safeSlug . "',\n" .
            "        'tables' => array('" . $safeTable . "'),\n" .
            "        'up' => static function (PDO \$pdo, string \$prefix): void {\n" .
            "            \$tableName = \$prefix . '" . $safeTable . "';\n" .
            "            \$sql = \"CREATE TABLE IF NOT EXISTS `{\$tableName}` (\n" .
            "                `id` BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,\n" .
            "                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP\n" .
            "            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci\";\n" .
            "            \$pdo->exec(\$sql);\n" .
            "        },\n" .
            "        'down' => static function (PDO \$pdo, string \$prefix): void {\n" .
            "            \$tableName = \$prefix . '" . $safeTable . "';\n" .
            "            \$pdo->exec(\"DROP TABLE IF EXISTS `{\$tableName}`\");\n" .
            "        },\n" .
            "    );\n" .
            "})();\n\n" .
            "if (realpath((string) (\$_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {\n" .
            "    \$config = require __DIR__ . '/../config.php';\n" .
            "    \$dsn = sprintf(\n" .
            "        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',\n" .
            "        \$config['db']['host'],\n" .
            "        \$config['db']['port'] ?? 3306,\n" .
            "        \$config['db']['name']\n" .
            "    );\n" .
            "    \$pdo = new PDO(\$dsn, \$config['db']['user'], \$config['db']['pass'], array(\n" .
            "        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n" .
            "    ));\n" .
            "    \$prefix = (string) (\$config['db']['prefix'] ?? '');\n" .
            "    \$up = \$migration['up'];\n" .
            "    \$up(\$pdo, \$prefix);\n" .
            "    echo \"Migration completed successfully.\\n\";\n" .
            "    exit(0);\n" .
            "}\n\n" .
            "return \$migration;\n";
    }
}
