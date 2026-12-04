<?php

// Idempotency-Key replay state migration.

// C2: this script runs DDL with the full database credentials. Web
// execution is unauthenticated by design (no bootstrap, no login), so refuse
// everything except CLI. Upgrades run `php install/migrate-*.php` over SSH/cron.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}


/**
 * API Idempotency Table Migration
 *
 * Creates the dedicated tbl_api_idempotency table that persists Idempotency-Key
 * replay state (request fingerprint + recorded outcome) for safe mobile retries.
 * Uses the configured table prefix from config.php.
 *
 * Usage:
 *   php install/migrate-api-idempotency.php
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
    $tableName = $prefix . 'tbl_api_idempotency';

    $sql = "CREATE TABLE IF NOT EXISTS `{$tableName}` (
        `id` BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` BIGINT(20) UNSIGNED NOT NULL,
        `idempotency_key` VARCHAR(255) NOT NULL,
        `request_fingerprint` VARCHAR(64) NOT NULL,
        `response_code` SMALLINT UNSIGNED DEFAULT NULL,
        `response_body` TEXT DEFAULT NULL,
        `resource_id` BIGINT(20) UNSIGNED DEFAULT NULL,
        `expires_at` DATETIME DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_user_idempotency_key` (`user_id`, `idempotency_key`),
        UNIQUE KEY `uk_user_idempotency_key` (`user_id`, `idempotency_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $pdo->exec($sql);

    echo "Created table: {$tableName}\n";

    echo "Migration completed successfully.\n";
} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
