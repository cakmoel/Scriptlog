<?php
/**
 * coverage-merge.php
 *
 * Merges raw Xdebug line coverage collected from child PHP processes into a
 * parent PHPUnit coverage object, then writes a single Clover report.
 *
 * This exists because tests that run code in subprocesses (API controller
 * tests, bootstrap request coverage) are invisible to the parent collector.
 * Child processes write raw Xdebug data when SCRIPTLOG_CHILD_COVERAGE_DIR is
 * set; this script appends that data to the parent report.
 *
 * Usage:
 *   php bin/coverage-merge.php <parent.cov> <children-dir> [clover.xml]
 *
 * Arguments:
 *   parent.cov    CodeCoverage object written by phpunit --coverage-php
 *   children-dir  Directory containing raw child coverage JSON files
 *   clover.xml    Output path (default build/coverage/clover.xml)
 *
 * Exit codes:
 *   0  Merge completed
 *   2  Invalid usage or unreadable input
 *
 * @category CLI Utility
 * @license MIT
 * @version 1.0
 */

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Report\Clover;

if (PHP_SAPI !== 'cli') {
    header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 403 Forbidden', true, 403);
    exit('This script is CLI-only.');
}

require dirname(__DIR__) . '/lib/vendor/autoload.php';

$parentPath = isset($argv[1]) ? $argv[1] : '';
$childrenDir = isset($argv[2]) ? $argv[2] : '';
$outputPath = isset($argv[3]) ? $argv[3] : 'build/coverage/clover.xml';

if ($parentPath === '' || $childrenDir === '') {
    fwrite(STDERR, "Usage: php bin/coverage-merge.php <parent.cov> <children-dir> [clover.xml]\n");
    exit(2);
}

if (!is_file($parentPath)) {
    fwrite(STDERR, 'Parent coverage file not found: ' . $parentPath . "\n");
    exit(2);
}

if (!is_dir($childrenDir)) {
    fwrite(STDERR, 'Children coverage directory not found: ' . $childrenDir . "\n");
    exit(2);
}

// phpunit --coverage-php writes a PHP file that returns a CodeCoverage object.
$coverage = require $parentPath;

if (!$coverage instanceof CodeCoverage) {
    fwrite(STDERR, 'Parent coverage file does not contain a CodeCoverage object: ' . $parentPath . "\n");
    exit(2);
}

$children = glob(rtrim($childrenDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.json');

if ($children === false) {
    $children = array();
}

$merged = 0;
$skipped = 0;

foreach ($children as $childFile) {
    $data = json_decode((string) file_get_contents($childFile), true);

    if (!is_array($data) || $data === array()) {
        $skipped++;
        continue;
    }

    $coverage->append(
        RawCodeCoverageData::fromXdebugWithoutPathCoverage($data),
        basename($childFile)
    );

    $merged++;
}

$outputDir = dirname($outputPath);

if ($outputDir !== '' && !is_dir($outputDir)) {
    @mkdir($outputDir, 0777, true);
}

(new Clover())->process($coverage, $outputPath);

printf(
    "Merged %d child coverage file(s), skipped %d, into %s\n",
    $merged,
    $skipped,
    $outputPath
);

exit(0);
