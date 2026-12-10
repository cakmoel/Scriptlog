<?php
/**
 * Deterministic test environment.
 *
 * Every PHPUnit process, and every subprocess it starts (API runners and the
 * built-in PHP web server), must resolve the isolated test database instead of
 * whatever `.env` / `config.php` points at for the live site.
 *
 * The values below are applied with putenv() as well as $_ENV so child
 * processes inherit them. They are applied unconditionally: a local `.env`
 * that points at the runtime database (`blogwaredb`, possibly with a stale
 * table prefix) cannot leak into a test run.
 *
 * Alternate test databases can be selected with the TEST_DB_* variables, for
 * example:
 *
 *     TEST_DB_NAME=blogware_ci php lib/vendor/bin/phpunit
 *
 * Only point those variables at a disposable database. The runtime database
 * name is rejected below.
 *
 * @package Scriptlog\Tests
 */

$scriptlogTestDatabaseDefaults = [
    'DB_HOST' => 'localhost',
    'DB_USER' => 'blogwareuser',
    'DB_PASS' => 'userblogware',
    'DB_NAME' => 'blogware_test',
    'DB_PORT' => '3306',
    'DB_PREFIX' => '',
];

foreach ($scriptlogTestDatabaseDefaults as $scriptlogTestDbKey => $scriptlogTestDbDefault) {
    $scriptlogTestDbOverride = getenv('TEST_' . $scriptlogTestDbKey);

    $scriptlogTestDbValue = ($scriptlogTestDbOverride !== false && $scriptlogTestDbOverride !== '')
        ? $scriptlogTestDbOverride
        : $scriptlogTestDbDefault;

    if ($scriptlogTestDbKey === 'DB_NAME' && strcasecmp($scriptlogTestDbValue, 'blogwaredb') === 0) {
        throw new RuntimeException(
            'Refusing to run automated tests against the runtime database "blogwaredb". '
            . 'Use a disposable test database such as "blogware_test".'
        );
    }

    putenv($scriptlogTestDbKey . '=' . $scriptlogTestDbValue);
    $_ENV[$scriptlogTestDbKey] = $scriptlogTestDbValue;
}

unset(
    $scriptlogTestDatabaseDefaults,
    $scriptlogTestDbKey,
    $scriptlogTestDbDefault,
    $scriptlogTestDbOverride,
    $scriptlogTestDbValue
);
