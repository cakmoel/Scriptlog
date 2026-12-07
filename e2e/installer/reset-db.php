<?php

/**
 * Reset one installer e2e database.
 *
 * Drops and recreates the database the browser wizard will install into, so
 * every run starts from the same empty state ("database exists, no tables" -
 * exactly what a hosting control panel gives a first-time user).
 *
 * CLI only. Credentials come from the environment, falling back to the local
 * development defaults:
 *   SCRIPTLOG_E2E_DB_HOST (default 127.0.0.1)
 *   SCRIPTLOG_E2E_DB_PORT (default 3306)
 *   SCRIPTLOG_E2E_DB_USER (default blogwareuser)
 *   SCRIPTLOG_E2E_DB_PASS (default userblogware)
 *
 * Usage: php e2e/installer/reset-db.php <database-name>
 *
 * @category E2E Fixture
 * @package  Scriptlog
 * @license  MIT
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$database = isset($argv[1]) ? trim((string) $argv[1], " \t\n\r\0\x0B") : '';

if ($database === '' || preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
    fwrite(STDERR, "reset-db: expected a database name made of letters, digits and underscores.\n");
    exit(1);
}

$host = getenv('SCRIPTLOG_E2E_DB_HOST');
$port = getenv('SCRIPTLOG_E2E_DB_PORT');
$user = getenv('SCRIPTLOG_E2E_DB_USER');
$pass = getenv('SCRIPTLOG_E2E_DB_PASS');

$host = ($host === false || $host === '') ? '127.0.0.1' : $host;
$port = ($port === false || $port === '') ? '3306' : (int) $port;
$user = ($user === false || $user === '') ? 'blogwareuser' : $user;
$pass = ($pass === false) ? 'userblogware' : $pass;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $link = new mysqli($host, $user, $pass, '', $port);
    $link->set_charset('utf8mb4');
    $link->query('DROP DATABASE IF EXISTS `' . $database . '`');
    $link->query('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $link->close();
} catch (mysqli_sql_exception $exception) {
    fwrite(STDERR, 'reset-db: ' . $exception->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, 'reset-db: ' . $database . " recreated.\n");
exit(0);
