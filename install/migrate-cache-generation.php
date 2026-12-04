<?php

// CLI-only data migration: adds the full-page cache generation setting.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Cache Generation Setting Migration
 *
 * Adds the `cache_generation` row used by the versioned full-page cache key.
 * Existing rows are left untouched so a deployment does not invalidate caches
 * a second time. Uses the configured table prefix from config.php.
 *
 * Usage:
 *   php install/migrate-cache-generation.php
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
    $settingsTable = $prefix . 'tbl_settings';

    $check = $pdo->prepare("SELECT ID FROM {$settingsTable} WHERE setting_name = ?");
    $check->execute(['cache_generation']);

    if ($check->rowCount() > 0) {
        echo "Setting already exists: cache_generation\n";
    } else {
        $insert = $pdo->prepare(
            "INSERT INTO {$settingsTable} (setting_name, setting_value) VALUES (?, ?)"
        );
        $insert->execute(['cache_generation', '1']);
        echo "Created setting: cache_generation = 1\n";
    }

    echo "Migration completed successfully.\n";
} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
