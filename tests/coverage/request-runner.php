<?php
/**
 * Bootstrap Coverage Request Runner
 *
 * Executes one real front-controller request (index.php) in an isolated PHP
 * process and records raw Xdebug line coverage when
 * SCRIPTLOG_CHILD_COVERAGE_DIR is set. The parent PHPUnit process cannot see
 * bootstrap files (main.php, common.php, options.php, alias maps) because they
 * load before its coverage collector starts; this runner makes them
 * measurable and mergeable.
 *
 * Usage:
 *   XDEBUG_MODE=coverage SCRIPTLOG_CHILD_COVERAGE_DIR=/tmp/cov \
 *     php tests/coverage/request-runner.php [/path]
 *
 * @package Scriptlog\Tests
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__, 2);
$coverageDir = getenv('SCRIPTLOG_CHILD_COVERAGE_DIR');
$coverageMode = (string) ini_get('xdebug.mode');
$coverageEnv = (string) getenv('XDEBUG_MODE');
$coverageEnabled = stripos($coverageMode, 'coverage') !== false
    || stripos($coverageEnv, 'coverage') !== false;

if ($coverageDir !== false
    && $coverageDir !== ''
    && $coverageEnabled
    && function_exists('xdebug_start_code_coverage')
) {
    xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);

    register_shutdown_function(static function () use ($coverageDir) {
        $coverage = xdebug_get_code_coverage();

        if (!is_array($coverage) || $coverage === array()) {
            return;
        }

        if (!is_dir($coverageDir)) {
            @mkdir($coverageDir, 0777, true);
        }

        $target = $coverageDir . DIRECTORY_SEPARATOR
            . 'request-' . getmypid() . '-' . uniqid('', true) . '.json';

        @file_put_contents($target, json_encode($coverage));
    });
}

$path = isset($argv[1]) ? $argv[1] : '/';

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = $path;
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'Scriptlog coverage runner';

$_GET = array();
$_POST = array();
$_FILES = array();
$_COOKIE = array();

// Keep the request output out of the way; coverage is the only product.
ob_start();

chdir($root);

require $root . '/index.php';
