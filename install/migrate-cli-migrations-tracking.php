<?php

/**
 * CLI migrations tracking table migration.
 *
 * Creates tbl_migrations used by `scriptlog db:migrate*` to record which
 * install/migrate-*.php scripts have been applied.
 *
 * Usage:
 *   php install/migrate-cli-migrations-tracking.php
 */

// C2: this script runs DDL with the full database credentials. Web
// execution is unauthenticated by design (no bootstrap, no login), so refuse
// everything except CLI. Upgrades run `php install/migrate-*.php` over SSH/cron.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$migration = (static function (): array {
    return array(
        'name' => 'cli-migrations-tracking',
        'tables' => array('tbl_migrations'),
        'up' => static function (PDO $pdo, string $prefix): void {
            $tableName = $prefix . 'tbl_migrations';
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name"
            );
            $stmt->execute(array('table_name' => $tableName));
            $exists = (int) $stmt->fetchColumn() > 0;
            if ($exists) {
                return;
            }

            $sql = "CREATE TABLE `{$tableName}` (
        `id` BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `migration` VARCHAR(255) NOT NULL,
        `batch` INT NOT NULL DEFAULT 1,
        `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uk_cli_migration` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            $pdo->exec($sql);
        },
        'down' => static function (PDO $pdo, string $prefix): void {
            $tableName = $prefix . 'tbl_migrations';
            $pdo->exec("DROP TABLE IF EXISTS `{$tableName}`");
        },
    );
})();

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    $config = require __DIR__ . '/../config.php';

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['db']['host'],
        $config['db']['port'] ?? 3306,
        $config['db']['name']
    );

    try {
        $pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ));

        $prefix = (string) ($config['db']['prefix'] ?? '');
        $up = $migration['up'];
        $up($pdo, $prefix);

        $tableName = $prefix . 'tbl_migrations';
        echo "Ensured table: {$tableName}\n";
        echo "Migration completed successfully.\n";
    } catch (PDOException $e) {
        echo "Migration failed: " . $e->getMessage() . "\n";
        exit(1);
    }

    exit(0);
}

return $migration;
