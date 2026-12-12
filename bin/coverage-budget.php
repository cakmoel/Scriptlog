<?php
/**
 * coverage-budget.php
 *
 * CLI gate for the 90 percent coverage plan. Reads a Clover XML report and
 * checks the line coverage of the first-party scope against a threshold.
 *
 * Third-party files are removed from the calculation, matching the scope
 * documented in plan/COVERAGE_90_PERCENT_PLAN.md:
 * - lib/core/Util.php
 * - lib/utility/htmlawed.php
 * - lib/core/HTMLPurifier* (also excluded in phpunit.xml)
 * - lib/vendor/**
 * - lib/utility/db-mysqli.php
 *
 * Usage:
 *   php bin/coverage-budget.php [clover.xml] [--threshold=90] [--enforce-areas] [--json]
 *
 * Options:
 *   --threshold=N    Minimum line percentage for the first-party scope (default 90)
 *   --enforce-areas  Also fail when an area is below its Stage plan target
 *   --json           Print a machine-readable report
 *   --help           Show this help
 *
 * Exit codes:
 *   0  Budget met
 *   1  Coverage below budget
 *   2  Invalid usage, missing file, or unreadable report
 *
 * @category CLI Utility
 * @license MIT
 * @version 1.0
 */

if (PHP_SAPI !== 'cli') {
    header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 403 Forbidden', true, 403);
    exit('This script is CLI-only.');
}

/**
 * Files that are outside the first-party coverage scope.
 *
 * Suffix => written reason, kept in one place so the report can list them.
 *
 * @return array<string,string>
 */
function coverage_budget_excluded_files(): array
{
    return array(
        '/lib/core/Util.php' => 'third-party utility class',
        '/lib/utility/htmlawed.php' => 'third-party HTML purifier',
        '/lib/core/HTMLPurifier.includes.php' => 'HTMLPurifier library',
        '/lib/core/HTMLPurifier.safe-includes.php' => 'HTMLPurifier library',
        '/lib/utility/db-mysqli.php' => 'excluded in phpunit.xml',
    );
}

/**
 * Area targets from the Stage plan (91 percent buffer).
 *
 * These are percentages of an area's executable lines. They are informational
 * unless --enforce-areas is used.
 *
 * @return array<string,float>
 */
function coverage_budget_area_targets(): array
{
    return array(
        'utility' => 90.4,
        'controller' => 88.5,
        'core' => 89.4,
        'service' => 93.0,
        'dao' => 97.0,
        'model' => 96.1,
        'handler' => 91.6,
        'dto' => 100.0,
        'validator' => 100.0,
        'root' => 100.0,
    );
}

/**
 * Parse a Clover report into per-area line counts.
 *
 * @param string $path Clover XML path
 * @return array{areas: array<string,array{covered:int,total:int}>, excluded: array<string,int>}
 * @throws RuntimeException When the report is missing or malformed
 */
function coverage_budget_parse(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException('Coverage report not found: ' . $path);
    }

    $xml = simplexml_load_file($path);

    if ($xml === false || !isset($xml->project->metrics)) {
        throw new RuntimeException('Coverage report is not valid Clover XML: ' . $path);
    }

    $excludedSuffixes = coverage_budget_excluded_files();
    $excluded = array();
    $areas = array();

    foreach ($xml->project->file as $file) {
        $name = (string) $file['name'];
        $metrics = $file->metrics;
        $total = (int) $metrics['statements'];

        if ($total === 0) {
            continue;
        }

        $skip = false;
        if (strpos($name, '/lib/vendor/') !== false) {
            $skip = true;
            $excluded['lib/vendor/**'] = isset($excluded['lib/vendor/**'])
                ? $excluded['lib/vendor/**'] + $total
                : $total;
        } else {
            foreach ($excludedSuffixes as $suffix => $reason) {
                if (substr($name, -strlen($suffix)) === $suffix) {
                    $skip = true;
                    $excluded[$suffix] = isset($excluded[$suffix]) ? $excluded[$suffix] + $total : $total;
                    break;
                }
            }
        }

        if ($skip) {
            continue;
        }

        $position = strpos($name, '/lib/');
        $relative = $position === false ? $name : substr($name, $position + 5);
        $slash = strpos($relative, '/');
        $area = $slash === false ? 'root' : substr($relative, 0, $slash);

        if (!isset($areas[$area])) {
            $areas[$area] = array('covered' => 0, 'total' => 0);
        }

        $areas[$area]['covered'] += (int) $metrics['coveredstatements'];
        $areas[$area]['total'] += $total;
    }

    ksort($areas);

    return array('areas' => $areas, 'excluded' => $excluded);
}

/**
 * Percentage helper with a zero-safe denominator.
 *
 * @param int $covered Covered lines
 * @param int $total Total lines
 * @return float
 */
function coverage_budget_percent(int $covered, int $total): float
{
    return $total > 0 ? round(100 * $covered / $total, 2) : 0.0;
}

$threshold = 90.0;
$enforceAreas = false;
$asJson = false;
$showHelp = false;
$cloverPath = null;

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--enforce-areas') {
        $enforceAreas = true;
    } elseif ($argument === '--json') {
        $asJson = true;
    } elseif ($argument === '--help') {
        $showHelp = true;
    } elseif (strpos($argument, '--threshold=') === 0) {
        $threshold = (float) substr($argument, strlen('--threshold='));
    } elseif (strpos($argument, '--') === 0) {
        fwrite(STDERR, 'Unknown option: ' . $argument . "\n");
        exit(2);
    } elseif ($cloverPath === null) {
        $cloverPath = $argument;
    }
}

if ($showHelp) {
    echo "Usage: php bin/coverage-budget.php [clover.xml] [--threshold=90] [--enforce-areas] [--json]\n";
    exit(0);
}

if ($cloverPath === null) {
    $cloverPath = 'build/coverage/clover.xml';
}

try {
    $parsed = coverage_budget_parse($cloverPath);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

$areas = $parsed['areas'];
$covered = 0;
$total = 0;

foreach ($areas as $area) {
    $covered += $area['covered'];
    $total += $area['total'];
}

if ($total === 0) {
    fwrite(STDERR, "Coverage report contains no executable lines\n");
    exit(2);
}

$percent = coverage_budget_percent($covered, $total);
$targetLines = (int) ceil($threshold / 100 * $total);
$gap = max(0, $targetLines - $covered);
$areaTargets = coverage_budget_area_targets();

$failedAreas = array();
foreach ($areas as $name => $area) {
    $areaPercent = coverage_budget_percent($area['covered'], $area['total']);
    $target = $areaTargets[$name] ?? null;

    if ($enforceAreas && $target !== null && $areaPercent < $target) {
        $failedAreas[] = $name;
    }
}

$passed = $percent >= $threshold && empty($failedAreas);

if ($asJson) {
    $areaReport = array();
    foreach ($areas as $name => $area) {
        $areaReport[$name] = array(
            'covered' => $area['covered'],
            'total' => $area['total'],
            'percent' => coverage_budget_percent($area['covered'], $area['total']),
            'target' => $areaTargets[$name] ?? null,
        );
    }

    echo json_encode(array(
        'clover' => $cloverPath,
        'threshold' => $threshold,
        'covered' => $covered,
        'total' => $total,
        'percent' => $percent,
        'target_lines' => $targetLines,
        'gap' => $gap,
        'areas' => $areaReport,
        'failed_areas' => $failedAreas,
        'excluded' => $parsed['excluded'],
        'passed' => $passed,
    ), JSON_PRETTY_PRINT) . "\n";

    exit($passed ? 0 : 1);
}

printf("Coverage budget\n", $cloverPath);
printf("  clover:  %s\n", $cloverPath);
printf("  scope:   %d first-party lines", $total);

if (!empty($parsed['excluded'])) {
    $parts = array();
    foreach ($parsed['excluded'] as $name => $lines) {
        $parts[] = $name . ' (' . $lines . ')';
    }
    printf(", third-party excluded: %s", implode(', ', $parts));
}

printf("\n  total:   %d / %d = %.2f%%  (target %.2f%%)  %s\n", $covered, $total, $percent, $threshold, $passed ? 'PASS' : 'FAIL');
printf("\n  %-12s %9s %9s %8s %8s %8s\n", 'area', 'covered', 'total', 'percent', 'target', 'state');

foreach ($areas as $name => $area) {
    $areaPercent = coverage_budget_percent($area['covered'], $area['total']);
    $target = $areaTargets[$name] ?? null;

    printf(
        "  %-12s %9d %9d %7.2f%% %7s %8s\n",
        $name,
        $area['covered'],
        $area['total'],
        $areaPercent,
        $target === null ? 'n/a' : number_format($target, 1) . '%',
        ($target !== null && $areaPercent < $target) ? 'below' : 'ok'
    );
}

if ($gap > 0) {
    printf("\nResult: FAIL, %d more covered lines are needed.\n", $gap);
} elseif (!empty($failedAreas)) {
    printf("\nResult: FAIL, areas below target: %s\n", implode(', ', $failedAreas));
} else {
    printf("\nResult: PASS\n");
}

exit($passed ? 0 : 1);
