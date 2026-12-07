#!/usr/bin/env php
<?php

/**
 * memory-profile.php
 *
 * Repeatable memory assessment for Scriptlog / Blogware.
 *
 * Measures, per front-end route, in an isolated child PHP process:
 *   - idle memory (bare process, before any application include);
 *   - PHP heap used/allocated and peak (`memory_get_usage`/`memory_get_peak_usage`);
 *   - real process memory and peak (`/proc/self/status` VmRSS/VmHWM, getrusage);
 *   - compiled-code RAM per file and per architectural area (OPcache);
 *   - optional runtime per-file/per-function attribution (Xdebug trace);
 *   - optional SPX flat profiles, or full SPX reports for the SPX web UI.
 *
 * Nothing in `lib/` is modified. The child bootstraps the real `lib/main.php`
 * and dispatches the real route, so the numbers are the application's numbers.
 *
 * Usage:
 *   php bin/memory-profile.php
 *   php bin/memory-profile.php --all-routes
 *   php bin/memory-profile.php --route=/ --route=/blog --trace
 *   php bin/memory-profile.php --all-routes --trace --json --markdown
 *
 * Exit codes:
 *   0  Measurement completed
 *   1  Measurement failed (no route result)
 *   2  Invalid usage
 *
 * @category CLI Utility
 * @package  Scriptlog
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.15.0
 */

declare(strict_types=1);

use Scriptlog\Core\MemoryProfiler;
use Scriptlog\Core\XdebugMemoryTrace;

if (PHP_SAPI !== 'cli') {
    header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 403 Forbidden', true, 403);
    exit('This script is CLI-only.');
}

$mpRoot = dirname(__DIR__);
$mpArgv = isset($_SERVER['argv']) && is_array($_SERVER['argv']) ? $_SERVER['argv'] : array();
$mpOptions = mp_parse_args($mpArgv);

if (isset($mpOptions['error']) && $mpOptions['error'] !== '') {
    fwrite(STDERR, 'Error: ' . $mpOptions['error'] . PHP_EOL . PHP_EOL);
    mp_print_help();
    exit(2);
}

if ($mpOptions['help']) {
    mp_print_help();
    exit(0);
}

if (!file_exists($mpRoot . '/config.php')) {
    fwrite(STDERR, 'Error: config.php is missing. Install or configure the application first.' . PHP_EOL);
    exit(1);
}

if ($mpOptions['child']) {
    mp_run_child($mpRoot, $mpOptions);
    exit(0);
}

/*
 * The parent only renders results. Re-exec once so OPcache is enabled for this
 * CLI process; `opcache.enable_cli` is PHP_INI_SYSTEM and cannot be changed at
 * runtime.
 */
mp_ensure_opcache_cli($mpArgv);

defined('SCRIPTLOG') || define('SCRIPTLOG', true);

require_once $mpRoot . '/lib/core/MemoryProfiler.php';
require_once $mpRoot . '/lib/core/XdebugMemoryTrace.php';

$mpStartedAt = microtime(true);
$mpOutDir = mp_resolve_output_dir($mpRoot, $mpOptions['out']);

if (!is_dir($mpOutDir) && !@mkdir($mpOutDir, 0775, true) && !is_dir($mpOutDir)) {
    fwrite(STDERR, 'Error: cannot create output directory: ' . $mpOutDir . PHP_EOL);
    exit(1);
}

if ($mpOptions['web']) {
    exit(mp_run_web($mpRoot, $mpOptions, $mpOutDir));
}

$mpSkip = mp_skip_paths($mpOptions);
$mpInventory = MemoryProfiler::scanInventory($mpRoot, $mpSkip);
$mpRoutes = mp_resolve_routes($mpOptions);

if ($mpRoutes === array()) {
    fwrite(STDERR, 'Error: no route selected. Use --route=/path or --all-routes.' . PHP_EOL);
    exit(2);
}

$mpTraceDir = '';
if ($mpOptions['trace']) {
    if (!extension_loaded('xdebug')) {
        fwrite(STDERR, 'Warning: --trace requested but Xdebug is not loaded; continuing without traces.' . PHP_EOL);
        $mpOptions['trace'] = false;
    } else {
        $mpTraceDir = $mpOutDir . '/traces-' . date('Ymd-His');
        if (!is_dir($mpTraceDir)) {
            @mkdir($mpTraceDir, 0775, true);
        }
    }
}

$mpSpxDir = '';
$mpSpxExtension = '';

if ($mpOptions['spx'] || $mpOptions['spx_full']) {
    if (!mp_spx_available($mpRoot)) {
        fwrite(
            STDERR,
            'Warning: --spx requested but the SPX extension is not loaded and build/spx/spx.so was not found; continuing without SPX.'
            . PHP_EOL
        );
        $mpOptions['spx'] = false;
        $mpOptions['spx_full'] = false;
    } else {
        $mpSpxDir = $mpOutDir . '/spx';

        if (!is_dir($mpSpxDir)) {
            @mkdir($mpSpxDir, 0775, true);
        }

        $mpSpxExtension = mp_spx_extension_path($mpRoot);

        if ($mpOptions['trace']) {
            fwrite(
                STDERR,
                'Warning: SPX and Xdebug tracing are both instrumenting extensions; measurements include their combined overhead.'
                . PHP_EOL
            );
        }
    }
}

$mpRouteResults = array();
$mpFailures = 0;

foreach ($mpRoutes as $mpIndex => $mpRoute) {
    $mpSlug = mp_slug($mpRoute, $mpIndex);
    $mpResultFile = $mpOutDir . '/route-' . $mpSlug . '.json';
    $mpTraceName = 'mp_' . $mpSlug;
    $mpSpxBefore = $mpSpxDir !== '' ? mp_spx_report_keys($mpSpxDir) : array();
    $mpCommand = mp_child_command(
        $mpRoute,
        $mpResultFile,
        $mpTraceDir,
        $mpTraceName,
        $mpOptions,
        $mpSpxDir,
        $mpSpxExtension
    );

    $mpExecOutput = array();
    $mpExitCode = 0;
    @exec($mpCommand . ' 2>&1', $mpExecOutput, $mpExitCode);

    $mpRaw = null;

    if (is_readable($mpResultFile)) {
        $mpJson = @file_get_contents($mpResultFile);

        if (is_string($mpJson) && $mpJson !== '') {
            $mpDecoded = json_decode($mpJson, true);

            if (is_array($mpDecoded)) {
                $mpRaw = $mpDecoded;
            }
        }
    }

    if ($mpRaw === null) {
        $mpFailures++;
        $mpRouteResults[] = array(
            'route' => $mpRoute,
            'label' => mp_route_label($mpRoute),
            'error' => 'No measurement result (exit code ' . $mpExitCode . '): ' . implode(' | ', array_slice($mpExecOutput, -3)),
        );
        continue;
    }

    $mpTraceData = null;

    if ($mpOptions['trace'] && $mpTraceDir !== '') {
        $mpMatches = glob($mpTraceDir . '/' . $mpTraceName . '.xt*');

        if (is_array($mpMatches) && $mpMatches !== array()) {
            $mpTraceData = XdebugMemoryTrace::parseFile($mpMatches[0], $mpRoot);
        }
    }

    $mpSpxData = null;

    if ($mpSpxDir !== '') {
        if ($mpOptions['spx_full']) {
            $mpSpxData = mp_spx_collect_reports($mpSpxDir, $mpSpxBefore);
        } else {
            $mpSpxData = mp_parse_spx_flat($mpExecOutput);
        }
    }

    $mpRouteResults[] = mp_normalize_route_result($mpRoot, $mpRoute, $mpRaw, $mpTraceData, $mpSpxData);
}

/*
 * Resolve traced functions to declaring files using only the files the
 * measured requests actually loaded: several themes declare the same function
 * names, so scanning the whole inventory would pick the wrong theme.
 */
if ($mpOptions['trace']) {
    $mpLoadedUnion = array();

    foreach ($mpRouteResults as $mpRouteResult) {
        if (!isset($mpRouteResult['loaded_files']) || !is_array($mpRouteResult['loaded_files'])) {
            continue;
        }

        foreach ($mpRouteResult['loaded_files'] as $mpLoadedFile) {
            $mpLoadedUnion[(string) $mpLoadedFile] = true;
        }
    }

    $mpSymbols = mp_build_symbol_map($mpRoot, array_keys($mpLoadedUnion));

    foreach ($mpRouteResults as $mpResultIndex => $mpRouteResult) {
        if (!isset($mpRouteResult['trace']['functions']) || !is_array($mpRouteResult['trace']['functions'])) {
            continue;
        }

        foreach ($mpRouteResult['trace']['functions'] as $mpFunction => $mpStats) {
            $mpRouteResults[$mpResultIndex]['trace']['functions'][$mpFunction]['file'] =
                XdebugMemoryTrace::resolveFunctionFile((string) $mpFunction, $mpSymbols, $mpRoot);
        }
    }
}

$mpCompileAll = null;

if ($mpOptions['compile_all']) {
    $mpCompileAll = MemoryProfiler::compileAll(
        $mpRoot,
        array('lib', 'admin', 'api', 'install', 'public/themes'),
        $mpSkip
    );
}

$mpReport = mp_build_report(
    $mpRoot,
    $mpOptions,
    $mpInventory,
    $mpRouteResults,
    $mpCompileAll,
    $mpStartedAt
);

$mpTimestamp = date('Ymd-His');
$mpJsonPath = $mpOutDir . '/memory-' . $mpTimestamp . '.json';
$mpMarkdownPath = $mpOutDir . '/memory-' . $mpTimestamp . '.md';
$mpLatestJson = $mpOutDir . '/memory-latest.json';
$mpLatestMarkdown = $mpOutDir . '/memory-latest.md';

@file_put_contents($mpJsonPath, mp_render_json($mpReport));
@file_put_contents($mpLatestJson, mp_render_json($mpReport));

$mpMarkdown = mp_render_markdown($mpReport, $mpOptions);
@file_put_contents($mpMarkdownPath, $mpMarkdown);
@file_put_contents($mpLatestMarkdown, $mpMarkdown);

if ($mpOptions['json']) {
    fwrite(STDOUT, mp_render_json($mpReport) . PHP_EOL);
} elseif ($mpOptions['markdown']) {
    fwrite(STDOUT, $mpMarkdown);
} else {
    fwrite(STDOUT, mp_render_console($mpReport, $mpOptions));
}

fwrite(STDERR, PHP_EOL . 'Artifacts: ' . $mpJsonPath . PHP_EOL);
fwrite(STDERR, '            ' . $mpMarkdownPath . PHP_EOL);

exit($mpFailures > 0 ? 1 : 0);

/* -------------------------------------------------------------------------
 * CLI helpers
 * ---------------------------------------------------------------------- */

/**
 * Parses command-line arguments without depending on getopt() repetition quirks.
 *
 * @param array<int,string> $argv Raw argv.
 * @return array<string,mixed> Normalised options.
 */
function mp_parse_args(array $argv): array
{
    $options = array(
        'help' => false,
        'json' => false,
        'markdown' => false,
        'trace' => false,
        'spx' => false,
        'spx_full' => false,
        'web' => false,
        'web_url' => '',
        'web_timeout' => 30,
        'spx_key' => '',
        'spx_data_dir' => '',
        'all_routes' => false,
        'include_vendor' => false,
        'compile_all' => false,
        'child' => false,
        'top' => 20,
        'out' => 'build/memory',
        'routes' => array(),
        'child_route' => '',
        'child_result' => '',
        'child_trace_dir' => '',
        'child_trace_name' => '',
        'error' => '',
    );

    $count = count($argv);

    for ($i = 1; $i < $count; $i++) {
        $arg = (string) $argv[$i];

        if ($arg === '--help' || $arg === '-h') {
            $options['help'] = true;
            continue;
        }

        if ($arg === '--json') {
            $options['json'] = true;
            continue;
        }

        if ($arg === '--markdown') {
            $options['markdown'] = true;
            continue;
        }

        if ($arg === '--trace') {
            $options['trace'] = true;
            continue;
        }

        if ($arg === '--spx') {
            $options['spx'] = true;
            continue;
        }

        if ($arg === '--spx-full') {
            $options['spx'] = true;
            $options['spx_full'] = true;
            continue;
        }

        if ($arg === '--web') {
            $options['web'] = true;
            continue;
        }

        if ($arg === '--all-routes') {
            $options['all_routes'] = true;
            continue;
        }

        if ($arg === '--include-vendor') {
            $options['include_vendor'] = true;
            continue;
        }

        if ($arg === '--compile-all') {
            $options['compile_all'] = true;
            continue;
        }

        if ($arg === '--child') {
            $options['child'] = true;
            continue;
        }

        $value = mp_take_option($argv, $i, $arg);

        if ($value === null) {
            $options['error'] = 'Unknown option: ' . $arg;
            return $options;
        }

        list($name, $optionValue) = $value;

        switch ($name) {
            case '--route':
                $options['routes'][] = $optionValue;
                break;
            case '--routes':
                foreach (explode(',', $optionValue) as $route) {
                    $route = trim($route, " \n\r\t\v\x00");

                    if ($route !== '') {
                        $options['routes'][] = $route;
                    }
                }
                break;
            case '--out':
                $options['out'] = $optionValue;
                break;
            case '--top':
                $options['top'] = max(0, (int) $optionValue);
                break;
            case '--web-url':
                $options['web_url'] = $optionValue;
                break;
            case '--web-timeout':
                $options['web_timeout'] = max(1, (int) $optionValue);
                break;
            case '--spx-key':
                $options['spx_key'] = $optionValue;
                break;
            case '--spx-data-dir':
                $options['spx_data_dir'] = $optionValue;
                break;
            case '--child-route':
                $options['child_route'] = $optionValue;
                break;
            case '--child-result':
                $options['child_result'] = $optionValue;
                break;
            case '--child-trace-dir':
                $options['child_trace_dir'] = $optionValue;
                break;
            case '--child-trace-name':
                $options['child_trace_name'] = $optionValue;
                break;
            default:
                $options['error'] = 'Unknown option: ' . $arg;
                return $options;
        }
    }

    return $options;
}

/**
 * Reads a `--name=value` or `--name value` option.
 *
 * @param array<int,string> $argv Raw argv.
 * @param int               $index Current index (advanced for separate values).
 * @param string            $arg   Current argument.
 * @return array{0:string,1:string}|null Name/value pair, or null when the token is not an option.
 */
function mp_take_option(array $argv, int &$index, string $arg): ?array
{
    if (strpos($arg, '--') !== 0) {
        return null;
    }

    $equals = strpos($arg, '=');

    if ($equals !== false) {
        return array(substr($arg, 0, $equals), substr($arg, $equals + 1));
    }

    $knownWithValue = array(
        '--route',
        '--routes',
        '--out',
        '--top',
        '--web-url',
        '--web-timeout',
        '--spx-key',
        '--spx-data-dir',
        '--child-route',
        '--child-result',
        '--child-trace-dir',
        '--child-trace-name',
    );

    if (in_array($arg, $knownWithValue, true)) {
        if (!isset($argv[$index + 1])) {
            return array($arg, '');
        }

        $index++;

        return array($arg, (string) $argv[$index]);
    }

    return null;
}

/**
 * Prints CLI help.
 *
 * @return void
 */
function mp_print_help(): void
{
    fwrite(STDOUT, <<<HELP
Scriptlog memory profile

Usage:
  php bin/memory-profile.php [options]

Options:
  --route=/path           Measure one route. Repeatable.
  --routes=/a,/b          Comma-separated routes.
  --all-routes            Measure the documented front-end route set.
  --trace                 Deep runtime attribution with Xdebug function traces.
  --spx                   Capture an SPX flat profile per route (needs the SPX
                          extension, auto-detected from build/spx/spx.so or
                          the SPX_EXTENSION environment variable).
  --spx-full              Store full SPX reports for the SPX web UI instead of
                          flat profiles (implies --spx).
  --web                   Profile real HTTP requests with SPX and collect the
                          reports from the FPM data directory.
  --web-url=URL           Base URL for --web (default: app.url from config.php).
  --web-timeout=SECONDS   HTTP timeout for --web (default: 30).
  --spx-key=KEY           SPX_KEY cookie for --web (default: \$SPX_KEY or "dev").
  --spx-data-dir=DIR      SPX data directory written by FPM for --web
                          (default: the spx.data_dir ini value or /tmp/spx).
  --json                  Print the full JSON report to stdout.
  --markdown              Print the Markdown report to stdout.
  --out=DIR               Output directory (default: build/memory).
  --top=N                 Rows in top lists (default: 20, 0 = all).
  --include-vendor        Include third-party files in top lists.
  --compile-all           Compile every first-party file into OPcache and
                          report its full compiled-code footprint (opt-in).
  --help                  Show this help.

Outputs (in --out):
  memory-latest.json      Full machine-readable report.
  memory-latest.md        Human-readable report.
  route-*.json            Raw per-route measurements.
  traces-*/               Xdebug traces (with --trace).

Examples:
  php bin/memory-profile.php --all-routes
  php bin/memory-profile.php --route=/ --route=/blog --trace
  php bin/memory-profile.php --route=/ --route=/blog --spx
  php bin/memory-profile.php --all-routes --spx-full
  php bin/memory-profile.php --web --all-routes
  php bin/memory-profile.php --all-routes --trace --compile-all

HELP
    );
}

/**
 * Re-executes the script with OPcache enabled for CLI when necessary.
 *
 * @param array<int,string> $argv Raw argv.
 * @return void
 */
function mp_ensure_opcache_cli(array $argv): void
{
    if (getenv('SCRIPTLOG_MEMORY_REEXEC') === '1') {
        return;
    }

    if (!function_exists('opcache_get_status')) {
        return;
    }

    if (filter_var((string) ini_get('opcache.enable_cli'), FILTER_VALIDATE_BOOLEAN)) {
        return;
    }

    $args = array_slice($argv, 1);
    $command = 'SCRIPTLOG_MEMORY_REEXEC=1 ' . escapeshellarg(PHP_BINARY)
        . ' -d opcache.enable_cli=1 ' . escapeshellarg(__FILE__);

    foreach ($args as $arg) {
        $command .= ' ' . escapeshellarg((string) $arg);
    }

    $exitCode = 0;
    passthru($command, $exitCode);
    exit((int) $exitCode);
}

/**
 * Resolves the output directory (absolute or relative to the project root).
 *
 * @param string $root Application root.
 * @param string $out  Requested output directory.
 * @return string Absolute output directory.
 */
function mp_resolve_output_dir(string $root, string $out): string
{
    $out = trim($out, " \n\r\t\v\x00");

    if ($out === '') {
        $out = 'build/memory';
    }

    if ($out[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $out) === 1) {
        return rtrim($out, '/');
    }

    return rtrim($root, '/') . '/' . trim($out, " \n\r\t\v\x00/");
}

/**
 * Returns the path prefixes excluded from static scans and top lists.
 *
 * @param array<string,mixed> $options Parsed options.
 * @return string[] Relative skip paths.
 */
function mp_skip_paths(array $options): array
{
    $skip = array(
        '.git',
        '.github',
        '.githooks',
        '.playwright-installer',
        'node_modules',
        'build',
        'vendor-bin',
        'experiment',
        'legacy',
        'codecity',
        'socrates-blade',
        'ui-enhancement',
        'valdur-valgus',
        'public/files',
        'public/cache',
        'public/log',
        'tmp',
        'screenshots',
        'playwright-report',
        'test-results',
        'prompts',
        'research',
        'specs',
        'docs',
        'plan',
        'e2e',
        'assets',
        'patches',
        '.vscode',
        '.idea',
        '.agents',
    );

    if (!$options['include_vendor']) {
        $skip[] = 'lib/vendor';
    }

    return $skip;
}

/**
 * Returns the routes selected by the options.
 *
 * @param array<string,mixed> $options Parsed options.
 * @return string[] Route list.
 */
function mp_resolve_routes(array $options): array
{
    if (!empty($options['routes'])) {
        return array_values(array_unique($options['routes']));
    }

    if ($options['all_routes']) {
        return array(
            '/',
            '/blog',
            '/search?q=test',
            '/?p=1',
            '/?cat=1',
            '/?tag=php',
            '/?a=202607',
            '/?privacy',
            '/this-route-does-not-exist',
        );
    }

    return array('/');
}

/**
 * Builds the child-process command for one route.
 *
 * @param string              $route       Route path.
 * @param string              $resultFile  Result JSON path.
 * @param string              $traceDir    Trace directory (empty when not tracing).
 * @param string              $traceName   Xdebug trace base name.
 * @param array<string,mixed> $options     Parsed options.
 * @return string Shell command.
 */
function mp_child_command(
    string $route,
    string $resultFile,
    string $traceDir,
    string $traceName,
    array $options,
    string $spxDir = '',
    string $spxExtension = ''
): string {
    $command = escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=1 -d error_reporting=E_ALL';

    if ($spxDir !== '') {
        $spxMetrics = getenv('SPX_METRICS');
        $spxMetrics = is_string($spxMetrics) && $spxMetrics !== '' ? $spxMetrics : 'wt,zm,mor';
        $spxLimit = getenv('SPX_FP_LIMIT');
        $spxLimit = is_string($spxLimit) && ctype_digit($spxLimit) ? $spxLimit : '25';

        $command = 'SPX_ENABLED=1'
            . ' SPX_REPORT=' . ($options['spx_full'] ? 'full' : 'fp')
            . ' SPX_METRICS=' . escapeshellarg($spxMetrics)
            . ' SPX_FP_LIMIT=' . $spxLimit
            . ' SPX_FP_COLOR=0'
            . ' ' . $command;

        $command .= ' -d spx.data_dir=' . escapeshellarg($spxDir);

        if ($spxExtension !== '') {
            $command .= ' -d extension=' . escapeshellarg($spxExtension);
        }
    }

    if ($options['trace'] && $traceDir !== '') {
        $command = 'XDEBUG_MODE=trace XDEBUG_TRIGGER=1 ' . $command
            . ' -d xdebug.mode=trace'
            . ' -d xdebug.start_with_request=yes'
            . ' -d xdebug.trace_format=1'
            . ' -d xdebug.collect_params=0'
            . ' -d xdebug.collect_return=1'
            . ' -d xdebug.use_compression=1'
            . ' -d xdebug.output_dir=' . escapeshellarg($traceDir)
            . ' -d xdebug.trace_output_name=' . escapeshellarg($traceName);
    }

    $command .= ' ' . escapeshellarg(__FILE__)
        . ' --child'
        . ' --child-route=' . escapeshellarg($route)
        . ' --child-result=' . escapeshellarg($resultFile);

    if ($traceDir !== '') {
        $command .= ' --child-trace-dir=' . escapeshellarg($traceDir)
            . ' --child-trace-name=' . escapeshellarg($traceName);
    }

    return $command;
}

/**
 * Creates a filesystem-safe slug for a route.
 *
 * @param string $route Route value.
 * @param int    $index Route index used to disambiguate empty slugs.
 * @return string Slug.
 */
function mp_slug(string $route, int $index): string
{
    $slug = strtolower($route);
    $slug = preg_replace('/[^a-z0-9]+/', '_', $slug);
    $slug = is_string($slug) ? trim($slug, '_') : '';

    if ($slug === '') {
        $slug = 'route_' . $index;
    }

    return substr($slug, 0, 80);
}

/**
 * Returns a human label for a route.
 *
 * @param string $route Route value.
 * @return string Label.
 */
function mp_route_label(string $route): string
{
    $labels = array(
        '/' => 'home',
        '/blog' => 'blog',
        '/search?q=test' => 'search',
        '/?p=1' => 'single-post',
        '/?cat=1' => 'category',
        '/?tag=php' => 'tag',
        '/?a=202607' => 'archive',
        '/?privacy' => 'privacy',
        '/?p=99999' => '404',
        '/this-route-does-not-exist' => '404',
    );

    return isset($labels[$route]) ? $labels[$route] : $route;
}

/**
 * Returns the SPX extension path to load in child processes.
 *
 * @param string $root Application root.
 * @return string Extension path, or '' when unavailable.
 */
function mp_spx_extension_path(string $root): string
{
    if (extension_loaded('spx')) {
        return '';
    }

    $env = getenv('SPX_EXTENSION');

    if (is_string($env) && $env !== '' && is_file($env)) {
        return $env;
    }

    $local = rtrim($root, '/') . '/build/spx/spx.so';

    return is_file($local) ? $local : '';
}

/**
 * Tells whether SPX can be used for the next measurement.
 *
 * @param string $root Application root.
 * @return bool True when SPX is loaded or a module path is available.
 */
function mp_spx_available(string $root): bool
{
    return extension_loaded('spx') || mp_spx_extension_path($root) !== '';
}

/**
 * Parses the SPX flat profile printed on STDERR by a profiled child.
 *
 * @param array<int,string> $outputLines Captured child output (STDERR merged).
 * @return array<string,mixed>|null Parsed profile, or null when absent.
 */
function mp_parse_spx_flat(array $outputLines): ?array
{
    $stats = array();
    $flat = array();
    $columns = array();
    $metricNames = array();
    $valueNames = array();
    $inFlat = false;

    foreach ($outputLines as $line) {
        if (!is_string($line)) {
            continue;
        }

        $trimmed = trim($line, " \n\r\t\v\x00");

        if ($trimmed === '') {
            continue;
        }

        if (strpos($trimmed, '*** SPX Report ***') !== false) {
            continue;
        }

        if (!$inFlat && preg_match('/^([A-Za-z][A-Za-z ]*?)\s*:\s*(.+)$/', $trimmed, $matches) === 1) {
            $stats[trim($matches[1], " \n\r\t\v\x00")] = trim($matches[2], " \n\r\t\v\x00");
            continue;
        }

        if (strpos($trimmed, 'Flat profile:') === 0) {
            $inFlat = true;
            continue;
        }

        if (!$inFlat || strpos($line, '|') === false) {
            continue;
        }

        $cells = array_map('trim', explode('|', $line));
        $cells = array_values(array_filter($cells, static function (string $cell): bool {
            return $cell !== '';
        }));

        if ($cells === array()) {
            continue;
        }

        if (stripos($cells[0], 'Inc.') === 0) {
            $valueNames = $cells;
            continue;
        }

        if (preg_match('/^[A-Za-z]/', $cells[0]) === 1 && preg_match('/\d/', $cells[0]) !== 1) {
            $metricNames = $cells;
            continue;
        }

        if (count($cells) < 3) {
            continue;
        }

        $function = array_pop($cells);
        $called = array_pop($cells);
        $flat[] = array(
            'metrics' => array_values($cells),
            'called' => ctype_digit((string) $called) ? (int) $called : 0,
            'function' => (string) $function,
        );
    }

    if ($flat === array() && $stats === array()) {
        return null;
    }

    if ($metricNames !== array()) {
        foreach ($metricNames as $metricName) {
            $columns[] = $metricName . ' Inc.';
            $columns[] = $metricName . ' Exc.';
        }

        $columns[] = 'Called';
        $columns[] = 'Function';
    } elseif ($valueNames !== array()) {
        $columns = $valueNames;
    }

    return array(
        'report' => 'fp',
        'stats' => $stats,
        'columns' => $columns,
        'flat' => $flat,
    );
}

/**
 * Lists the SPX full report keys stored in a data directory.
 *
 * @param string $dir SPX data directory.
 * @return array<string,bool> Report key set.
 */
function mp_spx_report_keys(string $dir): array
{
    $keys = array();
    $files = glob(rtrim($dir, '/') . '/*.json');

    if (!is_array($files)) {
        return $keys;
    }

    foreach ($files as $file) {
        $keys[basename($file, '.json')] = true;
    }

    return $keys;
}

/**
 * Collects full SPX reports created after a snapshot.
 *
 * @param string            $dir    SPX data directory.
 * @param array<string,bool> $before Keys present before the request.
 * @return array<string,mixed> Report keys with their metadata.
 */
function mp_spx_collect_reports(string $dir, array $before): array
{
    $reports = array();

    foreach (array_keys(mp_spx_report_keys($dir)) as $key) {
        if (isset($before[$key])) {
            continue;
        }

        $metadata = array();
        $json = @file_get_contents(rtrim($dir, '/') . '/' . $key . '.json');

        if (is_string($json) && $json !== '') {
            $decoded = json_decode($json, true);

            if (is_array($decoded)) {
                $metadata = $decoded;
            }
        }

        $reports[] = array('key' => (string) $key, 'metadata' => $metadata);
    }

    return array('report' => 'full', 'reports' => $reports);
}

/**
 * Returns the routes used by web mode.
 *
 * @param array<string,mixed> $options Parsed options.
 * @return string[] Route list.
 */
function mp_resolve_web_routes(array $options): array
{
    if (!empty($options['routes'])) {
        return array_values(array_unique($options['routes']));
    }

    if ($options['all_routes']) {
        return array(
            '/',
            '/blog',
            '/search?q=test',
            '/?p=1',
            '/?cat=1',
            '/?tag=php',
            '/?a=202607',
            '/?privacy',
            '/?p=99999',
        );
    }

    return array('/');
}

/**
 * Resolves the base URL for web mode.
 *
 * @param string              $root    Application root.
 * @param array<string,mixed> $options Parsed options.
 * @return string Base URL without a trailing slash, or '' when unknown.
 */
function mp_web_base_url(string $root, array $options): string
{
    if (is_string($options['web_url']) && $options['web_url'] !== '') {
        return rtrim($options['web_url'], '/');
    }

    $configFile = rtrim($root, '/') . '/config.php';

    if (is_file($configFile)) {
        $config = require $configFile;

        if (is_array($config) && isset($config['app']['url']) && is_string($config['app']['url'])) {
            return rtrim($config['app']['url'], '/');
        }
    }

    return '';
}

/**
 * Resolves the SPX data directory used by FPM.
 *
 * @param array<string,mixed> $options Parsed options.
 * @return string Data directory.
 */
function mp_spx_data_dir(array $options): string
{
    if (is_string($options['spx_data_dir']) && $options['spx_data_dir'] !== '') {
        return rtrim($options['spx_data_dir'], '/');
    }

    $ini = (string) ini_get('spx.data_dir');

    return $ini !== '' ? rtrim($ini, '/') : '/tmp/spx';
}

/**
 * Resolves the SPX web key.
 *
 * @param array<string,mixed> $options Parsed options.
 * @return string SPX key.
 */
function mp_spx_key(array $options): string
{
    if (is_string($options['spx_key']) && $options['spx_key'] !== '') {
        return $options['spx_key'];
    }

    $env = getenv('SPX_KEY');

    return is_string($env) && $env !== '' ? $env : 'dev';
}

/**
 * Sends one HTTP GET with SPX profiling cookies.
 *
 * @param string   $url      Absolute URL.
 * @param string   $key      SPX key.
 * @param int      $timeout  Timeout in seconds.
 * @param int|null $httpCode Receives the HTTP status code.
 * @return string|null Response body, or null on failure.
 */
function mp_http_get(string $url, string $key, int $timeout, ?int &$httpCode): ?string
{
    $httpCode = 0;
    $context = stream_context_create(array(
        'http' => array(
            'method' => 'GET',
            'header' => 'Cookie: SPX_ENABLED=1; SPX_KEY=' . $key . "\r\n",
            'timeout' => $timeout,
            'ignore_errors' => true,
        ),
        'ssl' => array(
            'verify_peer' => false,
            'verify_peer_name' => false,
        ),
    ));

    $handle = @fopen($url, 'rb', false, $context);

    if (!is_resource($handle)) {
        return null;
    }

    $body = stream_get_contents($handle);
    $meta = stream_get_meta_data($handle);
    fclose($handle);

    if (isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) {
        foreach ($meta['wrapper_data'] as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $header, $matches) === 1) {
                $httpCode = (int) $matches[1];
            }
        }
    }

    return is_string($body) ? $body : null;
}

/**
 * Profiles real HTTP requests with SPX and collects the resulting reports.
 *
 * @param string              $root    Application root.
 * @param array<string,mixed> $options Parsed options.
 * @param string              $outDir  Output directory.
 * @return int Exit code.
 */
function mp_run_web(string $root, array $options, string $outDir): int
{
    $routes = mp_resolve_web_routes($options);
    $baseUrl = mp_web_base_url($root, $options);
    $dataDir = mp_spx_data_dir($options);
    $key = mp_spx_key($options);
    $timeout = (int) $options['web_timeout'];

    if ($baseUrl === '') {
        fwrite(STDERR, 'Error: no base URL. Use --web-url=URL.' . PHP_EOL);
        return 2;
    }

    $dataDirReadable = is_dir($dataDir) && is_readable($dataDir);

    if (!$dataDirReadable) {
        fwrite(
            STDERR,
            'Warning: SPX data dir is not readable: ' . $dataDir . ' (reports will not be collected).' . PHP_EOL
        );
    }

    $results = array();
    $failures = 0;

    foreach ($routes as $route) {
        $url = rtrim($baseUrl, '/') . $route;
        $before = $dataDirReadable ? mp_spx_report_keys($dataDir) : array();
        $started = microtime(true);
        $httpCode = 0;
        $body = mp_http_get($url, $key, $timeout, $httpCode);
        $elapsed = microtime(true) - $started;
        $reports = array();

        if ($dataDirReadable) {
            $collected = mp_spx_collect_reports($dataDir, $before);
            $reports = $collected['reports'];
        }

        if ($body === null || $httpCode === 0) {
            $failures++;
        }

        $results[] = array(
            'route' => $route,
            'url' => $url,
            'http_code' => $httpCode,
            'bytes' => is_string($body) ? strlen($body) : 0,
            'seconds' => round($elapsed, 4),
            'reports' => $reports,
        );
    }

    $lines = array();
    $lines[] = 'Scriptlog SPX web profile';
    $lines[] = str_repeat('=', 26);
    $lines[] = 'Base URL : ' . $baseUrl;
    $lines[] = 'Data dir : ' . $dataDir;
    $lines[] = 'SPX key  : ' . $key;
    $lines[] = '';
    $lines[] = sprintf('%-20s %5s %10s %10s  %s', 'Route', 'HTTP', 'Time', 'Size', 'Report key');

    foreach ($results as $result) {
        $reportKey = '-';

        if (!empty($result['reports'])) {
            $reportKey = (string) $result['reports'][0]['key'];
        }

        $lines[] = sprintf(
            '%-20s %5d %8.1fms %10s  %s',
            mp_route_label($result['route']),
            (int) $result['http_code'],
            ((float) $result['seconds']) * 1000,
            MemoryProfiler::formatBytes((int) $result['bytes']),
            $reportKey
        );
    }

    $lines[] = '';
    $lines[] = 'Web UI: ' . $baseUrl . '/?SPX_KEY=' . rawurlencode($key) . '&SPX_UI_URI=/';

    fwrite(STDOUT, implode(PHP_EOL, $lines) . PHP_EOL);

    $report = array(
        'generated_at' => date('c'),
        'base_url' => $baseUrl,
        'spx_key' => $key,
        'spx_data_dir' => $dataDir,
        'routes' => $results,
    );

    $timestamp = date('Ymd-His');
    $jsonPath = $outDir . '/web-spx-' . $timestamp . '.json';
    $latestJson = $outDir . '/web-spx-latest.json';
    $latestMarkdown = $outDir . '/web-spx-latest.md';

    @file_put_contents($jsonPath, mp_render_json($report));
    @file_put_contents($latestJson, mp_render_json($report));
    @file_put_contents($latestMarkdown, mp_render_web_markdown($report));

    fwrite(STDERR, PHP_EOL . 'Artifacts: ' . $jsonPath . PHP_EOL);
    fwrite(STDERR, '            ' . $latestMarkdown . PHP_EOL);

    return $failures > 0 ? 1 : 0;
}

/**
 * Renders the web-mode report as Markdown.
 *
 * @param array<string,mixed> $report Web report.
 * @return string Markdown.
 */
function mp_render_web_markdown(array $report): string
{
    $lines = array();
    $lines[] = '# Scriptlog SPX Web Profile';
    $lines[] = '';
    $lines[] = '- Generated: ' . $report['generated_at'];
    $lines[] = '- Base URL: ' . $report['base_url'];
    $lines[] = '- SPX data dir: ' . $report['spx_data_dir'];
    $lines[] = '';
    $lines[] = '| Route | HTTP | Time | Size | Report key | Wall time | Peak ZE memory |';
    $lines[] = '|-------|------|------|------|------------|-----------|----------------|';

    foreach ($report['routes'] as $result) {
        if (empty($result['reports'])) {
            $lines[] = sprintf(
                '| %s | %d | %.1f ms | %s | - | - | - |',
                mp_route_label($result['route']),
                (int) $result['http_code'],
                ((float) $result['seconds']) * 1000,
                MemoryProfiler::formatBytes((int) $result['bytes'])
            );
            continue;
        }

        foreach ($result['reports'] as $spxReport) {
            $meta = isset($spxReport['metadata']) && is_array($spxReport['metadata']) ? $spxReport['metadata'] : array();
            $lines[] = sprintf(
                '| %s | %d | %.1f ms | %s | `%s` | %s | %s |',
                mp_route_label($result['route']),
                (int) $result['http_code'],
                ((float) $result['seconds']) * 1000,
                MemoryProfiler::formatBytes((int) $result['bytes']),
                $spxReport['key'],
                isset($meta['wall_time_ms']) ? round(((int) $meta['wall_time_ms']) / 1000, 1) . ' ms' : '-',
                MemoryProfiler::formatBytes(isset($meta['peak_memory_usage']) ? (int) $meta['peak_memory_usage'] : 0)
            );
        }
    }

    $lines[] = '';
    $lines[] = 'Web UI: `' . $report['base_url'] . '/?SPX_KEY=' . $report['spx_key'] . '&SPX_UI_URI=/`';

    return implode(PHP_EOL, $lines) . PHP_EOL;
}

/**
 * Builds the symbol map used to resolve traced functions to source files.
 *
 * @param string        $root          Application root.
 * @param array<int,mixed> $relativeFiles Relative PHP files actually loaded.
 * @return array<string,string> Symbol => relative file.
 */
function mp_build_symbol_map(string $root, array $relativeFiles): array
{
    $absolute = array();

    foreach ($relativeFiles as $relative) {
        if (!is_string($relative) || $relative === '') {
            continue;
        }

        if (strpos($relative, 'lib/vendor/') === 0 || strpos($relative, 'lib/core/HTMLPurifier') === 0) {
            continue;
        }

        $absolute[] = rtrim($root, '/') . '/' . $relative;
    }

    return XdebugMemoryTrace::buildSymbolMap($absolute, $root);
}

/**
 * Runs one route in a fresh process and records measurements.
 *
 * @param string              $root    Application root.
 * @param array<string,mixed> $options Parsed options.
 * @return void
 */
function mp_run_child(string $root, array $options): void
{
    $route = (string) $options['child_route'];
    $resultFile = (string) $options['child_result'];
    $started = microtime(true);

    // Idle snapshot: this runs before any application file is loaded.
    $idle = array(
        'php' => array(
            'used' => memory_get_usage(false),
            'allocated' => memory_get_usage(true),
            'peak' => memory_get_peak_usage(false),
            'peak_allocated' => memory_get_peak_usage(true),
            'limit' => (string) ini_get('memory_limit'),
        ),
        'status_raw' => is_readable('/proc/self/status') ? (string) @file_get_contents('/proc/self/status') : '',
        'rusage_max_rss' => mp_ru_max_rss_bytes(),
    );

    $state = array(
        'route' => $route,
        'label' => mp_route_label($route),
        'started' => $started,
        'idle' => $idle,
        'php_version' => PHP_VERSION,
        'sapi' => PHP_SAPI,
        'opcache_enable_cli' => (string) ini_get('opcache.enable_cli'),
    );

    $GLOBALS['__scriptlog_memory_state'] = &$state;

    register_shutdown_function(static function () use ($resultFile): void {
        $state = isset($GLOBALS['__scriptlog_memory_state']) ? $GLOBALS['__scriptlog_memory_state'] : null;

        if (!is_array($state)) {
            return;
        }

        if (!isset($state['dispatch'])) {
            // Early exit (404 short-circuit, redirect, fatal) before the
            // profiler class could be autoloaded: record the essential metrics
            // inline so the parent can still report the real process peak.
            $state['dispatch'] = array(
                'timestamp' => microtime(true),
                'php' => array(
                    'used' => memory_get_usage(false),
                    'allocated' => memory_get_usage(true),
                    'peak' => memory_get_peak_usage(false),
                    'peak_allocated' => memory_get_peak_usage(true),
                    'limit' => (string) ini_get('memory_limit'),
                ),
                'os' => array(
                    'rss' => null,
                    'peak_rss' => mp_ru_max_rss_bytes(),
                ),
            );
        }

        if (!isset($state['output_bytes']) && ob_get_level() > 0) {
            $buffered = ob_get_contents();

            if (is_string($buffered) && $buffered !== '') {
                $state['output_bytes'] = strlen($buffered);
                $state['output_head'] = substr(trim($buffered, " \n\r\t\v\x00"), 0, 120);
            }
        }

        $state['finished'] = microtime(true);

        if ($resultFile !== '') {
            @file_put_contents(
                $resultFile,
                (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)
            );
        }
    });

    $parsed = parse_url($route);
    $path = is_array($parsed) && isset($parsed['path']) ? $parsed['path'] : '/';
    $query = is_array($parsed) && isset($parsed['query']) ? $parsed['query'] : '';

    $_GET = array();
    $_REQUEST = array();

    if (is_string($query) && $query !== '') {
        parse_str($query, $_GET);
        $_REQUEST = $_GET;
    }

    $_SERVER['REQUEST_URI'] = $route;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['SERVER_NAME'] = 'localhost';
    $_SERVER['SERVER_PORT'] = '80';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'ScriptlogMemoryProfiler/1.0';
    $_SERVER['DOCUMENT_ROOT'] = $root;
    $_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';

    if (!isset($_SERVER['QUERY_STRING'])) {
        $_SERVER['QUERY_STRING'] = is_string($query) ? $query : '';
    }

    ini_set('display_errors', '0');
    ini_set('log_errors', '0');

    ob_start();

    try {
        require $root . '/lib/main.php';
    } catch (\Throwable $exception) {
        $state['bootstrap_error'] = $exception->getMessage();
    }

    $state['bootstrap'] = \Scriptlog\Core\MemoryProfiler::snapshot();
    $state['loaded_bootstrap'] = get_included_files();
    $state['opcache_bootstrap'] = \Scriptlog\Core\MemoryProfiler::opcacheScripts();

    if (isset($app)) {
        try {
            $app->dispatcher->dispatch();
            $state['http_code'] = function_exists('http_response_code') ? (int) http_response_code() : 0;
        } catch (\Throwable $exception) {
            $state['dispatch_error'] = $exception->getMessage();
        }
    } else {
        $state['error'] = 'Application context was not created (config.php missing or bootstrap aborted).';
    }

    $output = ob_get_clean();

    $state['output_bytes'] = is_string($output) ? strlen($output) : 0;
    $state['dispatch'] = \Scriptlog\Core\MemoryProfiler::snapshot();
    $state['loaded'] = get_included_files();
    $state['opcache'] = \Scriptlog\Core\MemoryProfiler::opcacheScripts();
    $state['duration'] = microtime(true) - $started;
    $state['done'] = true;
}

/**
 * Returns peak RSS from getrusage() in bytes (Linux KiB, macOS bytes).
 *
 * @return int|null Peak RSS bytes, or null when unavailable.
 */
function mp_ru_max_rss_bytes(): ?int
{
    if (!function_exists('getrusage')) {
        return null;
    }

    $usage = @getrusage();

    if (!is_array($usage) || !isset($usage['ru_maxrss'])) {
        return null;
    }

    $value = (int) $usage['ru_maxrss'];

    if (stripos(PHP_OS, 'DAR') === 0) {
        return $value;
    }

    return $value * 1024;
}

/**
 * Normalises one child result into a report row.
 *
 * @param string                   $root      Application root.
 * @param string                   $route     Route value.
 * @param array<string,mixed>      $raw       Raw child state.
 * @param array<string,mixed>|null $traceData Parsed trace data.
 * @return array<string,mixed> Normalised route row.
 */
function mp_normalize_route_result(string $root, string $route, array $raw, ?array $traceData, ?array $spxData = null): array
{
    $idle = mp_normalize_idle(isset($raw['idle']) && is_array($raw['idle']) ? $raw['idle'] : array());
    $bootstrap = isset($raw['bootstrap']) && is_array($raw['bootstrap']) ? $raw['bootstrap'] : null;
    $dispatch = isset($raw['dispatch']) && is_array($raw['dispatch']) ? $raw['dispatch'] : null;

    $opcache = isset($raw['opcache']) && is_array($raw['opcache']) ? $raw['opcache'] : array();
    $compiled = array();
    $compiledByArea = array();
    $harnessCompiled = 0;
    $harnessFiles = array(
        'lib/core/MemoryProfiler.php',
        'lib/core/XdebugMemoryTrace.php',
        'bin/memory-profile.php',
    );

    foreach ($opcache as $absolute => $info) {
        $relative = MemoryProfiler::relativize((string) $absolute, $root);

        if (!MemoryProfiler::isCodePath($relative)) {
            continue;
        }

        $bytes = isset($info['memory']) ? (int) $info['memory'] : 0;

        if (in_array($relative, $harnessFiles, true)) {
            $harnessCompiled += $bytes;
            continue;
        }

        $compiled[$relative] = $bytes;
    }

    $compiledByArea = MemoryProfiler::summarizeAreas($compiled, $root);

    $loaded = isset($raw['loaded']) && is_array($raw['loaded']) ? $raw['loaded'] : array();
    $loadedRelative = array();

    foreach ($loaded as $absolute) {
        if (!is_string($absolute)) {
            continue;
        }

        $loadedRelative[] = MemoryProfiler::relativize($absolute, $root);
    }

    $row = array(
        'route' => $route,
        'label' => isset($raw['label']) ? (string) $raw['label'] : mp_route_label($route),
        'idle' => $idle,
        'bootstrap' => $bootstrap,
        'dispatch' => $dispatch,
        'compiled' => $compiled,
        'compiled_by_area' => $compiledByArea,
        'compiled_total' => array_sum($compiled),
        'loaded_files' => $loadedRelative,
        'loaded_count' => count($loadedRelative),
        'http_code' => isset($raw['http_code']) ? (int) $raw['http_code'] : 0,
        'output_bytes' => isset($raw['output_bytes']) ? (int) $raw['output_bytes'] : 0,
        'duration' => isset($raw['duration']) ? (float) $raw['duration'] : 0.0,
        'harness_compiled' => $harnessCompiled,
        'errors' => mp_collect_errors($raw),
    );

    if ($bootstrap === null) {
        $earlyOutput = isset($raw['output_head']) && is_string($raw['output_head']) ? $raw['output_head'] : '';
        $row['errors'][] = $earlyOutput !== ''
            ? 'Early exit before bootstrap: "' . $earlyOutput . '"'
            : 'Process exited before application bootstrap (redirect or fatal error).';
    }

    if ($traceData !== null) {
        $row['trace'] = $traceData;
    }

    if ($spxData !== null) {
        $row['spx'] = $spxData;
    }

    return $row;
}

/**
 * Normalises the idle payload captured before application bootstrap.
 *
 * @param array<string,mixed> $idle Raw idle payload.
 * @return array<string,mixed> Snapshot-shaped payload.
 */
function mp_normalize_idle(array $idle): array
{
    $php = isset($idle['php']) && is_array($idle['php']) ? $idle['php'] : array();
    $status = isset($idle['status_raw']) && is_string($idle['status_raw']) ? $idle['status_raw'] : '';
    $os = MemoryProfiler::parseStatusText($status);
    $os['rusage_max_rss'] = isset($idle['rusage_max_rss']) ? $idle['rusage_max_rss'] : null;

    return array(
        'php' => array(
            'used' => isset($php['used']) ? (int) $php['used'] : 0,
            'allocated' => isset($php['allocated']) ? (int) $php['allocated'] : 0,
            'peak' => isset($php['peak']) ? (int) $php['peak'] : 0,
            'peak_allocated' => isset($php['peak_allocated']) ? (int) $php['peak_allocated'] : 0,
            'limit' => MemoryProfiler::memoryLimitBytes(isset($php['limit']) ? (string) $php['limit'] : ''),
        ),
        'os' => $os,
    );
}

/**
 * Collects child-process errors into a list.
 *
 * @param array<string,mixed> $raw Raw child state.
 * @return string[] Error messages.
 */
function mp_collect_errors(array $raw): array
{
    $errors = array();

    foreach (array('bootstrap_error', 'dispatch_error', 'error') as $key) {
        if (isset($raw[$key]) && is_string($raw[$key]) && $raw[$key] !== '') {
            $errors[] = $raw[$key];
        }
    }

    return $errors;
}

/**
 * Builds the aggregated report structure.
 *
 * @param string                   $root         Application root.
 * @param array<string,mixed>      $options      Parsed options.
 * @param array<string,mixed>      $inventory    Static inventory.
 * @param array<int,array<string,mixed>> $routes Route rows.
 * @param array<string,mixed>|null $compileAll   Full compile result.
 * @param float                    $startedAt    Parent start time.
 * @return array<string,mixed> Report.
 */
function mp_build_report(string $root, array $options, array $inventory, array $routes, ?array $compileAll, float $startedAt): array
{
    $compiledUnion = array();
    $firstRoute = null;
    $harnessCompiledTotal = 0;

    foreach ($routes as $route) {
        if (isset($route['harness_compiled'])) {
            $harnessCompiledTotal = max($harnessCompiledTotal, (int) $route['harness_compiled']);
        }

        if (isset($route['compiled']) && is_array($route['compiled'])) {
            foreach ($route['compiled'] as $file => $bytes) {
                if (!isset($compiledUnion[$file]) || $bytes > $compiledUnion[$file]) {
                    $compiledUnion[$file] = (int) $bytes;
                }
            }
        }

        if ($firstRoute === null && !isset($route['error'])) {
            $firstRoute = $route;
        }
    }

    $compiledByArea = MemoryProfiler::summarizeAreas($compiledUnion, $root);
    $compiledFirstParty = 0;

    foreach ($compiledUnion as $compiledFile => $compiledBytes) {
        if (strpos($compiledFile, 'lib/vendor/') !== 0) {
            $compiledFirstParty += $compiledBytes;
        }
    }

    $inventoryFirstParty = 0;

    foreach ($inventory['by_area'] as $inventoryArea => $inventoryBytes) {
        if (strpos($inventoryArea, 'lib/vendor') !== 0) {
            $inventoryFirstParty += $inventoryBytes;
        }
    }

    $inventoryAreaSummary = array();

    foreach ($inventory['by_area'] as $area => $bytes) {
        $inventoryAreaSummary[$area] = array(
            'bytes' => $bytes,
            'files' => isset($inventory['file_counts'][$area]) ? $inventory['file_counts'][$area] : 0,
        );
    }

    uksort($inventoryAreaSummary, static function (string $a, string $b): int {
        $order = MemoryProfiler::areaOrder($a) - MemoryProfiler::areaOrder($b);

        return $order !== 0 ? $order : strcmp($a, $b);
    });

    $compileAllSummary = null;

    if ($compileAll !== null && isset($compileAll['scripts']) && is_array($compileAll['scripts'])) {
        $compileAllRelative = array();

        foreach ($compileAll['scripts'] as $absolute => $bytes) {
            $relative = MemoryProfiler::relativize((string) $absolute, $root);

            // The parent process also loads vendor code; the full-codebase map
            // covers first-party code only.
            if (!MemoryProfiler::isCodePath($relative) || strpos($relative, 'lib/vendor/') === 0) {
                continue;
            }

            $compileAllRelative[$relative] = (int) $bytes;
        }

        $compileAllSummary = array(
            'available' => !empty($compileAll['available']),
            'errors' => isset($compileAll['errors']) ? (int) $compileAll['errors'] : 0,
            'by_area' => MemoryProfiler::summarizeAreas($compileAllRelative, $root),
            'files' => $compileAllRelative,
            'total' => array_sum($compileAllRelative),
        );
    }

    return array(
        'generated_at' => date('c'),
        'elapsed' => microtime(true) - $startedAt,
        'root' => $root,
        'environment' => array(
            'php_version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'os' => PHP_OS,
            'memory_limit' => MemoryProfiler::memoryLimitBytes((string) ini_get('memory_limit')) === MemoryProfiler::UNLIMITED
                ? 'unlimited'
                : MemoryProfiler::formatBytes(max(0, MemoryProfiler::memoryLimitBytes((string) ini_get('memory_limit')))),
            'memory_limit_bytes' => MemoryProfiler::memoryLimitBytes((string) ini_get('memory_limit')),
            'opcache_available' => MemoryProfiler::opcacheAvailable(),
            'opcache_enable_cli' => (string) ini_get('opcache.enable_cli'),
            'opcache_reused_memory' => mp_opcache_usage(),
            'xdebug_loaded' => extension_loaded('xdebug'),
            'spx_loaded' => extension_loaded('spx'),
            'spx_version' => extension_loaded('spx') ? (string) phpversion('spx') : '',
            'spx_extension' => mp_spx_extension_path($root),
            'pecl_apcu' => extension_loaded('apcu'),
            'options' => array(
                'trace' => (bool) $options['trace'],
                'spx' => (bool) $options['spx'],
                'spx_full' => (bool) $options['spx_full'],
                'include_vendor' => (bool) $options['include_vendor'],
                'compile_all' => (bool) $options['compile_all'],
                'top' => (int) $options['top'],
            ),
        ),
        'inventory' => array(
            'by_area' => $inventoryAreaSummary,
            'total_bytes' => $inventory['total_bytes'],
            'total_files' => $inventory['total_files'],
            'total_bytes_first_party' => $inventoryFirstParty,
            'top_files' => MemoryProfiler::topByBytes($inventory['files'], (int) $options['top']),
        ),
        'routes' => $routes,
        'compiled_by_area' => $compiledByArea,
        'compiled_total' => array_sum($compiledUnion),
        'compiled_total_first_party' => $compiledFirstParty,
        'harness' => array(
            'compiled_bytes' => $harnessCompiledTotal,
            'note' => 'OPcache memory of the measurement harness (excluded from app totals).',
        ),
        'compiled_top_files' => MemoryProfiler::topByBytes($compiledUnion, (int) $options['top']),
        'compile_all' => $compileAllSummary,
        'first_route' => $firstRoute === null ? null : $firstRoute['route'],
    );
}

/**
 * Returns OPcache shared-memory usage counters.
 *
 * @return array<string,int> Usage counters in bytes/percent.
 */
function mp_opcache_usage(): array
{
    if (!MemoryProfiler::opcacheAvailable()) {
        return array();
    }

    $status = @opcache_get_status(false);

    if (!is_array($status) || empty($status['memory_usage'])) {
        return array();
    }

    $usage = $status['memory_usage'];

    return array(
        'used_memory' => isset($usage['used_memory']) ? (int) $usage['used_memory'] : 0,
        'free_memory' => isset($usage['free_memory']) ? (int) $usage['free_memory'] : 0,
        'wasted_memory' => isset($usage['wasted_memory']) ? (int) $usage['wasted_memory'] : 0,
        'current_wasted_percentage' => isset($usage['current_wasted_percentage'])
            ? (int) round((float) $usage['current_wasted_percentage'])
            : 0,
    );
}

/**
 * Encodes the report as JSON.
 *
 * @param array<string,mixed> $report Report.
 * @return string JSON.
 */
function mp_render_json(array $report): string
{
    return (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * Renders the console summary.
 *
 * @param array<string,mixed> $report  Report.
 * @param array<string,mixed> $options Parsed options.
 * @return string Console text.
 */
function mp_render_console(array $report, array $options): string
{
    $lines = array();
    $lines[] = 'Scriptlog memory profile';
    $lines[] = str_repeat('=', 24);
    $lines[] = 'Generated : ' . $report['generated_at'];
    $lines[] = 'PHP       : ' . $report['environment']['php_version'] . ' (' . $report['environment']['sapi'] . ')';
    $lines[] = 'Limit     : ' . $report['environment']['memory_limit'];
    $lines[] = 'OPcache   : ' . ($report['environment']['opcache_available'] ? 'available' : 'unavailable')
        . ' (enable_cli=' . $report['environment']['opcache_enable_cli'] . ')';
    $lines[] = 'Xdebug    : ' . ($report['environment']['xdebug_loaded'] ? 'loaded' : 'not loaded');
    $lines[] = '';

    $lines[] = 'IDLE PROCESS';
    $lines[] = str_repeat('-', 12);
    $idle = mp_find_idle($report);

    if ($idle !== null) {
        $lines[] = sprintf(
            'PHP heap %s allocated / %s used | peak %s | RSS %s | VmHWM %s',
            MemoryProfiler::formatBytes($idle['php']['allocated']),
            MemoryProfiler::formatBytes($idle['php']['used']),
            MemoryProfiler::formatBytes($idle['php']['peak_allocated']),
            mp_os_value($idle, 'rss'),
            mp_os_value($idle, 'peak_rss')
        );
    }

    $lines[] = '';
    $lines[] = 'REQUEST FOOTPRINT (per route, isolated process)';
    $lines[] = str_repeat('-', 46);
    $lines[] = sprintf(
        '%-26s %9s %9s %9s %9s %9s',
        'Route',
        'Boot Δ',
        'Req Δ',
        'Peak heap',
        'Peak RSS',
        'Output'
    );

    foreach ($report['routes'] as $route) {
        if (isset($route['error'])) {
            $lines[] = sprintf('%-26s ERROR: %s', $route['label'], $route['error']);
            continue;
        }

        if ($route['bootstrap'] === null || $route['dispatch'] === null) {
            $lines[] = sprintf(
                '%-26s %9s %9s %9s %9s %9s',
                $route['label'],
                '-',
                '-',
                '-',
                mp_os_value($route['dispatch'], 'peak_rss'),
                MemoryProfiler::formatBytes($route['output_bytes'])
            );

            if (!empty($route['errors'])) {
                $lines[] = '  note: ' . implode('; ', $route['errors']);
            }

            continue;
        }

        $lines[] = sprintf(
            '%-26s %9s %9s %9s %9s %9s',
            $route['label'],
            mp_delta($route['idle'], $route['bootstrap'], 'allocated'),
            mp_delta($route['bootstrap'], $route['dispatch'], 'used'),
            MemoryProfiler::formatBytes(mp_php($route['dispatch'], 'peak_allocated')),
            MemoryProfiler::formatBytes(mp_os($route['dispatch'], 'peak_rss')),
            MemoryProfiler::formatBytes($route['output_bytes'])
        );
    }

    $lines[] = '';
    $lines[] = 'COMPILED PHP CODE IN RAM (OPcache, union across routes)';
    $lines[] = str_repeat('-', 54);
    $lines[] = sprintf('%-30s %8s %14s', 'Area', 'Files', 'Compiled RAM');

    foreach ($report['compiled_by_area'] as $area => $summary) {
        if (isset($options['include_vendor']) || strpos($area, 'lib/vendor') !== 0) {
            $lines[] = sprintf(
                '%-30s %8d %14s',
                $area,
                $summary['files'],
                MemoryProfiler::formatBytes($summary['bytes'])
            );
        }
    }

    $compiledTotal = $options['include_vendor']
        ? $report['compiled_total']
        : $report['compiled_total_first_party'];

    $lines[] = sprintf('%-30s %8s %14s', 'TOTAL', '', MemoryProfiler::formatBytes($compiledTotal));
    $lines[] = '';

    if ($report['compile_all'] !== null) {
        $lines[] = 'FULL COMPILED-CLI CODEBASE (--compile-all)';
        $lines[] = str_repeat('-', 42);
        $lines[] = sprintf(
            'Total %s across %d files (%d compile errors)',
            MemoryProfiler::formatBytes($report['compile_all']['total']),
            count($report['compile_all']['files']),
            $report['compile_all']['errors']
        );
        $lines[] = '';
    }

    $lines[] = 'TOP COMPILED FILES';
    $lines[] = str_repeat('-', 18);
    $shown = 0;

    foreach ($report['compiled_top_files'] as $file => $bytes) {
        if (!$options['include_vendor'] && strpos($file, 'lib/vendor/') === 0) {
            continue;
        }

        $lines[] = sprintf('%12s  %s', MemoryProfiler::formatBytes($bytes), $file);
        $shown++;

        if ($options['top'] > 0 && $shown >= $options['top']) {
            break;
        }
    }

    if ($shown === 0) {
        $lines[] = '(no OPcache data; install/enable OPcache or run with --compile-all)';
    }

    $lines[] = '';
    $lines[] = 'STATIC SOURCE FOOTPRINT (bytes on disk)';
    $lines[] = str_repeat('-', 38);

    foreach ($report['inventory']['by_area'] as $area => $summary) {
        if (!$options['include_vendor'] && strpos($area, 'lib/vendor') === 0) {
            continue;
        }

        $lines[] = sprintf(
            '%-30s %6d files %12s',
            $area,
            $summary['files'],
            MemoryProfiler::formatBytes($summary['bytes'])
        );
    }

    $lines[] = sprintf(
        '%-30s %6d files %12s',
        'TOTAL',
        $report['inventory']['total_files'],
        MemoryProfiler::formatBytes($options['include_vendor']
            ? $report['inventory']['total_bytes']
            : $report['inventory']['total_bytes_first_party'])
    );

    if ($options['trace']) {
        $lines[] = '';
        $lines[] = 'RUNTIME PER-FILE PEAK (Xdebug trace)';
        $lines[] = str_repeat('-', 34);

        foreach ($report['routes'] as $route) {
            if (!isset($route['trace']) || !is_array($route['trace']) || empty($route['trace']['files'])) {
                continue;
            }

            $files = $route['trace']['files'];
            uasort($files, static function (array $a, array $b): int {
                return $b['peak'] <=> $a['peak'];
            });

            $lines[] = $route['label'] . ':';

            $count = 0;

            foreach ($files as $file => $stats) {
                if (!$options['include_vendor'] && strpos($file, 'lib/vendor/') === 0) {
                    continue;
                }

                $lines[] = sprintf('%12s  %s', MemoryProfiler::formatBytes((int) $stats['peak']), $file);
                $count++;

                if ($options['top'] > 0 && $count >= $options['top']) {
                    break;
                }
            }

            if ($count === 0) {
                $lines[] = '  (no first-party include samples)';
            }
        }
    }

    if ($options['spx'] || $options['spx_full']) {
        $lines[] = '';
        $lines[] = 'SPX PROFILES';
        $lines[] = str_repeat('-', 12);
        $lines[] = 'Metrics shown: wall time inclusive / exclusive, calls, function.';

        foreach ($report['routes'] as $route) {
            if (!isset($route['spx']) || !is_array($route['spx'])) {
                continue;
            }

            if ($route['spx']['report'] === 'full') {
                foreach ($route['spx']['reports'] as $spxReport) {
                    $meta = isset($spxReport['metadata']) && is_array($spxReport['metadata']) ? $spxReport['metadata'] : array();
                    $lines[] = sprintf(
                        '%-20s %8s wall %10s peak  key: %s',
                        $route['label'],
                        isset($meta['wall_time_ms']) ? round(((int) $meta['wall_time_ms']) / 1000, 1) . 'ms' : '-',
                        MemoryProfiler::formatBytes(isset($meta['peak_memory_usage']) ? (int) $meta['peak_memory_usage'] : 0),
                        $spxReport['key']
                    );
                }

                continue;
            }

            $lines[] = $route['label'] . ':';

            foreach (array_slice($route['spx']['flat'], 0, max(1, (int) $options['top'])) as $spxRow) {
                $metrics = isset($spxRow['metrics']) && is_array($spxRow['metrics']) ? $spxRow['metrics'] : array();
                $lines[] = sprintf(
                    '%10s %10s %6d  %s',
                    isset($metrics[0]) ? $metrics[0] : '-',
                    isset($metrics[1]) ? $metrics[1] : '-',
                    isset($spxRow['called']) ? (int) $spxRow['called'] : 0,
                    isset($spxRow['function']) ? $spxRow['function'] : ''
                );
            }
        }
    }

    $lines[] = '';
    $lines[] = 'Hints';
    $lines[] = '- Peak RSS (VmHWM) is the real process high-water mark; PHP heap peak excludes OPcache and shared libraries.';
    $lines[] = '- "Compiled RAM" is shared-memory OPcache cost per file; it persists across FPM workers that share one OPcache segment.';
    $lines[] = '- Run with --trace to attribute runtime heap growth to includes and functions.';
    $lines[] = '- Run with --spx for an SPX flat profile, or --spx-full to store reports for the SPX web UI.';

    return implode(PHP_EOL, $lines) . PHP_EOL;
}

/**
 * Renders the Markdown report.
 *
 * @param array<string,mixed> $report  Report.
 * @param array<string,mixed> $options Parsed options.
 * @return string Markdown.
 */
function mp_render_markdown(array $report, array $options): string
{
    $lines = array();
    $lines[] = '# Scriptlog Memory Profile';
    $lines[] = '';
    $lines[] = '- Generated: ' . $report['generated_at'];
    $lines[] = '- PHP: ' . $report['environment']['php_version'] . ' (' . $report['environment']['sapi'] . ')';
    $lines[] = '- Memory limit: ' . $report['environment']['memory_limit'];
    $lines[] = '- OPcache: ' . ($report['environment']['opcache_available'] ? 'available' : 'unavailable')
        . ' (enable_cli=' . $report['environment']['opcache_enable_cli'] . ')';
    $lines[] = '- Xdebug: ' . ($report['environment']['xdebug_loaded'] ? 'loaded' : 'not loaded');
    $lines[] = '';

    $lines[] = '## Idle process';
    $lines[] = '';

    $idle = mp_find_idle($report);

    if ($idle !== null) {
        $lines[] = '| Metric | Value |';
        $lines[] = '|--------|-------|';
        $lines[] = '| PHP heap allocated | ' . MemoryProfiler::formatBytes($idle['php']['allocated']) . ' |';
        $lines[] = '| PHP heap used | ' . MemoryProfiler::formatBytes($idle['php']['used']) . ' |';
        $lines[] = '| PHP peak | ' . MemoryProfiler::formatBytes($idle['php']['peak_allocated']) . ' |';
        $lines[] = '| Process RSS | ' . mp_os_value($idle, 'rss') . ' |';
        $lines[] = '| Process peak RSS | ' . mp_os_value($idle, 'peak_rss') . ' |';
        $lines[] = '';
    }

    $lines[] = '## Request footprint';
    $lines[] = '';
    $lines[] = '| Route | HTTP | Bootstrap Δ | Request Δ | Peak heap | Peak RSS | Output |';
    $lines[] = '|-------|------|-------------|-----------|-----------|----------|--------|';

    foreach ($report['routes'] as $route) {
        if (isset($route['error'])) {
            $lines[] = '| ' . $route['label'] . ' | - | - | - | - | - | ERROR: '
                . str_replace('|', '\\|', $route['error']) . ' |';
            continue;
        }

        if ($route['bootstrap'] === null || $route['dispatch'] === null) {
            $lines[] = sprintf(
                '| %s | - | - | - | - | %s | %s |',
                $route['label'],
                mp_os_value($route['dispatch'], 'peak_rss'),
                empty($route['errors']) ? 'early exit' : str_replace('|', '\\|', implode('; ', $route['errors']))
            );
            continue;
        }

        $lines[] = sprintf(
            '| %s | %d | %s | %s | %s | %s | %s |',
            $route['label'],
            $route['http_code'],
            mp_delta($route['idle'], $route['bootstrap'], 'allocated'),
            mp_delta($route['bootstrap'], $route['dispatch'], 'used'),
            MemoryProfiler::formatBytes(mp_php($route['dispatch'], 'peak_allocated')),
            MemoryProfiler::formatBytes(mp_os($route['dispatch'], 'peak_rss')),
            MemoryProfiler::formatBytes($route['output_bytes'])
        );
    }

    $lines[] = '';
    $lines[] = '## Compiled PHP code in RAM';
    $lines[] = '';
    $lines[] = '| Area | Files | Compiled RAM |';
    $lines[] = '|------|-------|--------------|';

    foreach ($report['compiled_by_area'] as $area => $summary) {
        if (!$options['include_vendor'] && strpos($area, 'lib/vendor') === 0) {
            continue;
        }

        $lines[] = sprintf('| %s | %d | %s |', $area, $summary['files'], MemoryProfiler::formatBytes($summary['bytes']));
    }

    $compiledTotal = $options['include_vendor']
        ? $report['compiled_total']
        : $report['compiled_total_first_party'];

    $lines[] = sprintf('| **TOTAL** | | **%s** |', MemoryProfiler::formatBytes($compiledTotal));
    $lines[] = '';

    $lines[] = '## Top compiled files';
    $lines[] = '';
    $lines[] = '| Compiled RAM | File |';
    $lines[] = '|--------------|------|';
    $shown = 0;

    foreach ($report['compiled_top_files'] as $file => $bytes) {
        if (!$options['include_vendor'] && strpos($file, 'lib/vendor/') === 0) {
            continue;
        }

        $lines[] = sprintf('| %s | `%s` |', MemoryProfiler::formatBytes($bytes), $file);
        $shown++;

        if ($options['top'] > 0 && $shown >= $options['top']) {
            break;
        }
    }

    if ($shown === 0) {
        $lines[] = '| - | (no OPcache data) |';
    }

    $lines[] = '';
    $lines[] = '## Static source footprint';
    $lines[] = '';
    $lines[] = '| Area | Files | On disk |';
    $lines[] = '|------|-------|---------|';

    foreach ($report['inventory']['by_area'] as $area => $summary) {
        if (!$options['include_vendor'] && strpos($area, 'lib/vendor') === 0) {
            continue;
        }

        $lines[] = sprintf('| %s | %d | %s |', $area, $summary['files'], MemoryProfiler::formatBytes($summary['bytes']));
    }

    $lines[] = sprintf(
        '| **TOTAL** | **%d** | **%s** |',
        $report['inventory']['total_files'],
        MemoryProfiler::formatBytes($options['include_vendor']
            ? $report['inventory']['total_bytes']
            : $report['inventory']['total_bytes_first_party'])
    );
    $lines[] = '';

    if ($report['compile_all'] !== null) {
        $lines[] = '## Full compiled codebase (`--compile-all`)';
        $lines[] = '';
        $lines[] = sprintf(
            'Total **%s** across **%d** files; %d compile errors.',
            MemoryProfiler::formatBytes($report['compile_all']['total']),
            count($report['compile_all']['files']),
            $report['compile_all']['errors']
        );
        $lines[] = '';
        $lines[] = '| Area | Files | Compiled RAM |';
        $lines[] = '|------|-------|--------------|';

        foreach ($report['compile_all']['by_area'] as $area => $summary) {
            $lines[] = sprintf('| %s | %d | %s |', $area, $summary['files'], MemoryProfiler::formatBytes($summary['bytes']));
        }

        $lines[] = '';
    }

    if ($options['trace']) {
        $lines[] = '## Runtime per-file peak (Xdebug trace)';
        $lines[] = '';

        foreach ($report['routes'] as $route) {
            if (!isset($route['trace']) || !is_array($route['trace']) || empty($route['trace']['files'])) {
                continue;
            }

            $files = $route['trace']['files'];
            uasort($files, static function (array $a, array $b): int {
                return $b['peak'] <=> $a['peak'];
            });

            $lines[] = '### ' . $route['label'] . ' (`' . $route['route'] . '`)';
            $lines[] = '';
            $lines[] = '| Peak heap growth (incl.) | Calls | Include |';
            $lines[] = '|--------------------------|-------|---------|';
            $count = 0;

            foreach ($files as $file => $stats) {
                if (!$options['include_vendor'] && strpos($file, 'lib/vendor/') === 0) {
                    continue;
                }

                $lines[] = sprintf(
                    '| %s | %d | `%s` |',
                    MemoryProfiler::formatBytes((int) $stats['peak']),
                    (int) $stats['calls'],
                    $file
                );
                $count++;

                if ($options['top'] > 0 && $count >= $options['top']) {
                    break;
                }
            }

            $lines[] = '';

            if (isset($route['trace']['functions']) && is_array($route['trace']['functions'])) {
                $functions = $route['trace']['functions'];
                uasort($functions, static function (array $a, array $b): int {
                    return $b['peak'] <=> $a['peak'];
                });

                $lines[] = '| Peak heap growth | Calls | Function | Declaring file |';
                $lines[] = '|------------------|-------|----------|----------------|';
                $functionCount = 0;
                $toolFiles = array(
                    'bin/memory-profile.php',
                    'lib/core/MemoryProfiler.php',
                    'lib/core/XdebugMemoryTrace.php',
                );

                foreach ($functions as $function => $stats) {
                    $declaringFile = isset($stats['file']) && is_string($stats['file']) ? $stats['file'] : '';

                    // Skip the measuring harness itself: its wrapper frames span
                    // the whole request and would masquerade as application cost.
                    if ($function === '{main}'
                        || $function === 'opcache_get_status'
                        || in_array($declaringFile, $toolFiles, true)
                    ) {
                        continue;
                    }

                    if (!$options['include_vendor'] && strpos($declaringFile, 'lib/vendor/') === 0) {
                        continue;
                    }

                    $lines[] = sprintf(
                        '| %s | %d | `%s` | %s |',
                        MemoryProfiler::formatBytes((int) $stats['peak']),
                        (int) $stats['calls'],
                        $function,
                        $declaringFile !== '' ? '`' . $declaringFile . '`' : '-'
                    );
                    $functionCount++;

                    if ($options['top'] > 0 && $functionCount >= $options['top']) {
                        break;
                    }
                }

                $lines[] = '';
            }
        }
    }

    if ($options['spx'] || $options['spx_full']) {
        $lines[] = '## SPX profiles';
        $lines[] = '';

        foreach ($report['routes'] as $route) {
            if (!isset($route['spx']) || !is_array($route['spx'])) {
                continue;
            }

            if ($route['spx']['report'] === 'full') {
                $lines[] = '### ' . $route['label'] . ' (full reports)';
                $lines[] = '';
                $lines[] = '| Report key | Wall time | Peak ZE memory | Calls |';
                $lines[] = '|------------|-----------|----------------|-------|';

                foreach ($route['spx']['reports'] as $spxReport) {
                    $meta = isset($spxReport['metadata']) && is_array($spxReport['metadata']) ? $spxReport['metadata'] : array();
                    $lines[] = sprintf(
                        '| `%s` | %s | %s | %d |',
                        $spxReport['key'],
                        isset($meta['wall_time_ms']) ? round(((int) $meta['wall_time_ms']) / 1000, 1) . ' ms' : '-',
                        MemoryProfiler::formatBytes(isset($meta['peak_memory_usage']) ? (int) $meta['peak_memory_usage'] : 0),
                        isset($meta['called_function_count']) ? (int) $meta['called_function_count'] : 0
                    );
                }

                $lines[] = '';
                $lines[] = 'Open the SPX web UI: `/?SPX_KEY=<spx.http_key>&SPX_UI_URI=/report.html&key=<report key>`';
                $lines[] = '';
                continue;
            }

            $lines[] = '### ' . $route['label'] . ' (`' . $route['route'] . '`)';
            $lines[] = '';

            if (!empty($route['spx']['stats'])) {
                $statParts = array();

                foreach ($route['spx']['stats'] as $statName => $statValue) {
                    $statParts[] = $statName . ': ' . $statValue;
                }

                $lines[] = implode(' | ', $statParts);
                $lines[] = '';
            }

            $columns = isset($route['spx']['columns']) && is_array($route['spx']['columns']) ? $route['spx']['columns'] : array();

            if ($columns !== array()) {
                $lines[] = '| ' . implode(' | ', $columns) . ' |';
                $lines[] = '|' . str_repeat('---|', count($columns));
            } else {
                $lines[] = '| Metrics | Called | Function |';
                $lines[] = '|---------|--------|----------|';
            }

            foreach (array_slice($route['spx']['flat'], 0, max(1, (int) $options['top'])) as $spxRow) {
                $cells = isset($spxRow['metrics']) && is_array($spxRow['metrics']) ? $spxRow['metrics'] : array();
                $cells[] = (string) (isset($spxRow['called']) ? (int) $spxRow['called'] : 0);
                $cells[] = '`' . (isset($spxRow['function']) ? $spxRow['function'] : '') . '`';
                $lines[] = '| ' . implode(' | ', $cells) . ' |';
            }

            $lines[] = '';
        }
    }

    $lines[] = '## Notes';
    $lines[] = '';
    $lines[] = '- Peak RSS (`VmHWM`) is the real process high-water mark; the PHP heap peak excludes OPcache mappings and shared libraries.';
    $lines[] = '- Compiled RAM comes from `opcache_get_status(true)[scripts][*][memory_consumption]` and is the OPcache shared-memory cost of each file.';
    $lines[] = '- Bootstrap Δ is PHP allocated heap growth from idle to the end of `lib/main.php`; Request Δ is used-heap growth during dispatch.';
    $lines[] = '- Runtime per-file peaks are Xdebug `Memory` deltas and include only heap, not OPcache.';

    if ($options['spx'] || $options['spx_full']) {
        $lines[] = '- SPX was active during these runs; time and memory figures include SPX instrumentation overhead.';
    }

    $lines[] = '- The measurement harness itself ('
        . MemoryProfiler::formatBytes((int) $report['harness']['compiled_bytes'])
        . ' of OPcache) is excluded from application totals.';

    return implode(PHP_EOL, $lines) . PHP_EOL;
}

/**
 * Finds the idle snapshot used for the summary.
 *
 * @param array<string,mixed> $report Report.
 * @return array<string,mixed>|null Idle snapshot.
 */
function mp_find_idle(array $report): ?array
{
    foreach ($report['routes'] as $route) {
        if (isset($route['idle']) && is_array($route['idle'])) {
            return $route['idle'];
        }
    }

    return null;
}

/**
 * Formats a PHP heap delta between two snapshots.
 *
 * @param array<string,mixed>|null $from   Starting snapshot.
 * @param array<string,mixed>|null $to     Ending snapshot.
 * @param string                   $metric `used` or `allocated`.
 * @return string Formatted delta.
 */
function mp_delta(?array $from, ?array $to, string $metric): string
{
    if ($from === null || $to === null) {
        return '-';
    }

    $fromValue = mp_php($from, $metric);
    $toValue = mp_php($to, $metric);
    $difference = $toValue - $fromValue;
    $prefix = $difference >= 0 ? '+' : '-';

    return $prefix . MemoryProfiler::formatBytes(abs($difference));
}

/**
 * Reads a PHP metric from a snapshot.
 *
 * @param array<string,mixed>|null $snapshot Snapshot.
 * @param string                   $key      Metric key.
 * @return int Value or 0.
 */
function mp_php(?array $snapshot, string $key): int
{
    if (!is_array($snapshot) || !isset($snapshot['php']) || !is_array($snapshot['php'])) {
        return 0;
    }

    return isset($snapshot['php'][$key]) ? (int) $snapshot['php'][$key] : 0;
}

/**
 * Reads an OS metric from a snapshot.
 *
 * @param array<string,mixed>|null $snapshot Snapshot.
 * @param string                   $key      Metric key.
 * @return int Value or 0.
 */
function mp_os(?array $snapshot, string $key): int
{
    if (!is_array($snapshot) || !isset($snapshot['os']) || !is_array($snapshot['os'])) {
        return 0;
    }

    return isset($snapshot['os'][$key]) ? (int) $snapshot['os'][$key] : 0;
}

/**
 * Formats an OS metric from a snapshot.
 *
 * @param array<string,mixed>|null $snapshot Snapshot.
 * @param string                   $key      Metric key.
 * @return string Formatted value.
 */
function mp_os_value(?array $snapshot, string $key): string
{
    return MemoryProfiler::formatBytes(mp_os($snapshot, $key));
}
