<?php

// CLI audit log migration.

// C2: this script runs DDL with the full database credentials. Web
// execution is unauthenticated by design (no bootstrap, no login), so refuse
// everything except CLI. Upgrades run `php install/migrate-*.php` over SSH/cron.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * CLI Audit Log Table Migration
 *
 * Creates the dedicated tbl_cli_audit_log table that records CLI command
 * executions for operator accountability. This is intentionally separate from
 * tbl_privacy_logs because the CLI trust boundary is the OS user, not an
 * HTTP client IP.
 *
 * Usage:
 *   php install/migrate-cli-audit-log.php
 */

$config = require __DIR__ . '/../config.php';

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $config['db']['host'],
    $config['db']['port'] ?? 3306,
    $config['db']['name']
);

try {
    $pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $prefix = $config['db']['prefix'] ?? '';
    $tableName = $prefix . 'tbl_cli_audit_log';

    $sql = "CREATE TABLE IF NOT EXISTS `{$tableName}` (
        `id` BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `command` VARCHAR(190) NOT NULL,
        `arguments` TEXT NOT NULL,
        `os_user` VARCHAR(190) NOT NULL DEFAULT '',
        `cwd` VARCHAR(255) NOT NULL DEFAULT '',
        `exit_code` SMALLINT NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_cli_audit_command` (`command`),
        INDEX `idx_cli_audit_created_at` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $pdo->exec($sql);

    echo "Created table: {$tableName}\n";
    echo "Migration completed successfully.\n";
} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
