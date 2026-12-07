<?php

declare(strict_types=1);

namespace Scriptlog\Core;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Records PHP and operating-system memory facts for the Scriptlog codebase.
 *
 * The class is deliberately stateless and side-effect free: every method either
 * reads a process metric (`memory_get_usage()`, `/proc/self/status`, OPcache) or
 * classifies/scans files. It is used by `bin/memory-profile.php` but can also be
 * called from tests and ad-hoc scripts.
 *
 * @category Core Class
 * @package  Scriptlog\Core
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.15.0
 * @psalm-api
 */
final class MemoryProfiler
{
    /**
     * PHP memory limit considered "unlimited".
     *
     * @var int
     */
    const UNLIMITED = -1;

    /**
     * Known first-party source areas, in report order.
     *
     * @var string[]
     */
    const AREAS = array(
        'lib/core',
        'lib/service',
        'lib/dao',
        'lib/model',
        'lib/controller',
        'lib/handler',
        'lib/dto',
        'lib/validator',
        'lib/utility',
        'lib (root)',
        'lib/vendor',
        'lib/core/HTMLPurifier',
        'public/themes',
        'admin',
        'api',
        'install',
        'tests',
        'root',
    );

    /**
     * Captures a complete memory snapshot of the current process.
     *
     * @return array<string,mixed> Snapshot with `timestamp`, `php` and `os` keys.
     */
    public static function snapshot(): array
    {
        return array(
            'timestamp' => microtime(true),
            'php' => array(
                'used' => memory_get_usage(false),
                'allocated' => memory_get_usage(true),
                'peak' => memory_get_peak_usage(false),
                'peak_allocated' => memory_get_peak_usage(true),
                'limit' => self::memoryLimitBytes((string) ini_get('memory_limit')),
            ),
            'os' => self::osMetrics(),
        );
    }

    /**
     * Parses the contents of `/proc/self/status` into byte-normalised metrics.
     *
     * The Linux kernel reports these fields in KiB; this method converts them to
     * bytes. Unknown or absent fields are returned as `null` so callers can tell
     * "zero" apart from "not available".
     *
     * @param string $text Raw `/proc/self/status` contents.
     * @return array<string,int|null> Normalised process metrics.
     */
    public static function parseStatusText(string $text): array
    {
        $fieldMap = array(
            'VmSize' => 'vm_size',
            'VmRSS' => 'rss',
            'VmHWM' => 'peak_rss',
            'VmData' => 'data',
            'VmStk' => 'stack',
            'VmExe' => 'text',
            'VmLib' => 'lib',
            'VmSwap' => 'swap',
            'RssAnon' => 'rss_anon',
            'RssFile' => 'rss_file',
            'RssShmem' => 'rss_shmem',
            'Threads' => 'threads',
        );

        $result = array_fill_keys(array_values($fieldMap), null);

        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^([A-Za-z]+):\s+(\d+)/', $line, $matches) !== 1) {
                continue;
            }

            if (!isset($fieldMap[$matches[1]])) {
                continue;
            }

            $value = (int) $matches[2];

            if ($matches[1] !== 'Threads') {
                $value *= 1024;
            }

            $result[$fieldMap[$matches[1]]] = $value;
        }

        return $result;
    }

    /**
     * Reports operating-system memory for the current process.
     *
     * On non-Linux systems the `/proc` fields are unavailable; only the peak RSS
     * reported by `getrusage()` (when present) is returned.
     *
     * @return array<string,int|null> Normalised OS metrics in bytes.
     */
    public static function osMetrics(): array
    {
        $metrics = self::parseStatusText('');

        if (is_readable('/proc/self/status')) {
            $status = @file_get_contents('/proc/self/status');

            if (is_string($status) && $status !== '') {
                $metrics = self::parseStatusText($status);
            }
        }

        $metrics['rusage_max_rss'] = self::ruMaxRssBytes();

        return $metrics;
    }

    /**
     * Returns the process peak RSS reported by `getrusage()` in bytes.
     *
     * Linux reports kilobytes while macOS reports bytes; the difference is
     * normalised here so reports are portable.
     *
     * @return int|null Peak resident bytes, or null when unavailable.
     */
    public static function ruMaxRssBytes(): ?int
    {
        if (!function_exists('getrusage')) {
            return null;
        }

        $usage = @getrusage();
        if (!isset($usage['ru_maxrss'])) {
            return null;
        }

        $value = (int) $usage['ru_maxrss'];

        if (stripos(PHP_OS, 'DAR') === 0) {
            return $value;
        }

        return $value * 1024;
    }

    /**
     * Converts a PHP `memory_limit` value into bytes.
     *
     * @param string|null $limit PHP ini value such as `128M`, `512K`, `-1`.
     * @return int Byte limit, or {@see MemoryProfiler::UNLIMITED} for `-1`.
     */
    public static function memoryLimitBytes($limit): int
    {
        if ($limit === null) {
            return self::UNLIMITED;
        }

        $limit = trim((string) $limit, " \n\r\t\v\x00");

        if ($limit === '' || $limit === '-1') {
            return self::UNLIMITED;
        }

        $unit = strtolower(substr($limit, -1));
        $number = (float) $limit;

        switch ($unit) {
            case 'g':
                $number = $number * 1024.0;
                // no break
            case 'm':
                $number = $number * 1024.0;
                // no break
            case 'k':
                $number = $number * 1024.0;
                // no break
            default:
                break;
        }

        return (int) $number;
    }

    /**
     * Formats a byte count as a human-readable string.
     *
     * @param int $bytes     Number of bytes.
     * @param int $precision Decimal places for KiB and larger units.
     * @return string Example: `12.34 MiB`, `512 KiB`, `0 B`.
     */
    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = array('B', 'KiB', 'MiB', 'GiB', 'TiB');
        $value = (float) $bytes;
        $unitIndex = 0;

        $maxIndex = count($units) - 1;
        while (abs($value) >= 1024.0 && $unitIndex < $maxIndex) {
            $value /= 1024.0;
            $unitIndex++;
        }

        if ($unitIndex <= 0) {
            return sprintf('%d %s', (int) $value, $units[0]);
        }
        if ($unitIndex > $maxIndex) {
            $unitIndex = $maxIndex;
        }

        return sprintf('%.' . $precision . 'f %s', $value, $units[$unitIndex]);
    }

    /**
     * Classifies an absolute or relative path into an architectural area.
     *
     * @param string $path Absolute path, or a path relative to `$root`.
     * @param string $root Optional application root used to relativise `$path`.
     * @return string Area label such as `lib/core` or `public/themes/blog`.
     */
    public static function classifyPath(string $path, string $root = ''): string
    {
        $normalised = str_replace('\\', '/', $path);

        if ($root !== '') {
            $root = rtrim(str_replace('\\', '/', $root), '/');

            if ($root !== '' && strpos($normalised, $root . '/') === 0) {
                $normalised = substr($normalised, strlen($root) + 1);
            }
        }

        $normalised = ltrim($normalised, '/');

        if ($normalised === '') {
            return 'root';
        }

        $parts = explode('/', $normalised);
        $top = $parts[0];

        if ($top === 'lib') {
            $second = isset($parts[1]) ? $parts[1] : '';

            if ($second === 'vendor') {
                return 'lib/vendor';
            }

            if ($second === 'core'
                && isset($parts[2])
                && ($parts[2] === 'HTMLPurifier' || strpos($parts[2], 'HTMLPurifier.') === 0)
            ) {
                return 'lib/core/HTMLPurifier';
            }

            $known = array('core', 'dao', 'service', 'model', 'controller', 'handler', 'dto', 'validator', 'utility');

            if (in_array($second, $known, true)) {
                return 'lib/' . $second;
            }

            return 'lib (root)';
        }

        if ($top === 'public') {
            $second = isset($parts[1]) ? $parts[1] : '';

            if ($second === 'themes' && isset($parts[2]) && isset($parts[3]) && $parts[2] !== '') {
                return 'public/themes/' . $parts[2];
            }

            return 'public/' . $second;
        }

        if ($top === 'admin' || $top === 'api' || $top === 'install' || $top === 'tests') {
            return $top;
        }

        if (count($parts) === 1) {
            return 'root';
        }

        return $top;
    }

    /**
     * Returns the area label with a stable report order.
     *
     * @param string $area Area produced by {@see MemoryProfiler::classifyPath()}.
     * @return int Sort weight; lower values are listed first.
     */
    public static function areaOrder(string $area): int
    {
        $known = self::AREAS;
        $index = array_search($area, $known, true);

        if ($index !== false) {
            return (int) $index;
        }

        if (strpos($area, 'public/themes/') === 0) {
            return (int) array_search('public/themes', $known, true);
        }

        return count($known);
    }

    /**
     * Scans a source tree and reports PHP file sizes per area.
     *
     * @param string   $root   Application root.
     * @param string[] $skip   Relative paths (directories or files) to skip.
     * @param string[] $extensions File extensions to include.
     * @return array<string,mixed> File map, area totals and global totals.
     */
    public static function scanInventory(string $root, array $skip = array(), array $extensions = array('php')): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $skip = array_map(static function (string $entry): string {
            return trim(str_replace('\\', '/', $entry), '/');
        }, $skip);

        $files = array();
        $byArea = array();
        $fileCounts = array();
        $totalBytes = 0;

        if (!is_dir($root)) {
            return array(
                'files' => $files,
                'by_area' => $byArea,
                'file_counts' => $fileCounts,
                'total_bytes' => 0,
                'total_files' => 0,
            );
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }

            $absolute = str_replace('\\', '/', $file->getPathname());

            if (!self::isWithinRoot($absolute, $root)) {
                continue;
            }

            $relative = ltrim(substr($absolute, strlen($root)), '/');

            if (self::isSkipped($relative, $skip)) {
                continue;
            }

            if (!in_array(strtolower($file->getExtension()), $extensions, true)) {
                continue;
            }

            $bytes = (int) $file->getSize();
            $area = self::classifyPath($relative, $root);

            $files[$relative] = $bytes;
            $totalBytes += $bytes;

            if (!isset($byArea[$area])) {
                $byArea[$area] = 0;
                $fileCounts[$area] = 0;
            }

            $byArea[$area] += $bytes;
            $fileCounts[$area]++;
        }

        return array(
            'files' => $files,
            'by_area' => $byArea,
            'file_counts' => $fileCounts,
            'total_bytes' => $totalBytes,
            'total_files' => count($files),
        );
    }

    /**
     * Aggregates a path-to-bytes map into per-area totals.
     *
     * @param array<string,int> $pathBytes Map of path => byte count.
     * @param string            $root      Application root for classification.
     * @return array<string,array<string,int>> Area => `bytes`/`files` counts.
     */
    public static function summarizeAreas(array $pathBytes, string $root = ''): array
    {
        $summary = array();

        foreach ($pathBytes as $path => $bytes) {
            $area = self::classifyPath($path, $root);

            if (!isset($summary[$area])) {
                $summary[$area] = array('bytes' => 0, 'files' => 0);
            }

            $summary[$area]['bytes'] += (int) $bytes;
            $summary[$area]['files']++;
        }

        uksort($summary, static function (string $a, string $b): int {
            $orderDiff = self::areaOrder($a) - self::areaOrder($b);

            return $orderDiff !== 0 ? $orderDiff : strcmp($a, $b);
        });

        return $summary;
    }

    /**
     * Reports the compiled-memory footprint of every OPcache script.
     *
     * @return array<string,array<string,int>> Absolute path => `memory`, `hits`, `last_used`.
     */
    public static function opcacheScripts(): array
    {
        if (!function_exists('opcache_get_status')) {
            return array();
        }

        $status = @opcache_get_status(true);

        if (!is_array($status) || empty($status['opcache_enabled'])) {
            return array();
        }

        if (empty($status['scripts']) || !is_array($status['scripts'])) {
            return array();
        }

        $scripts = array();

        foreach ($status['scripts'] as $path => $info) {
            if (!is_string($path) || $path === '' || !is_array($info)) {
                continue;
            }

            $scripts[$path] = array(
                'memory' => isset($info['memory_consumption']) ? (int) $info['memory_consumption'] : 0,
                'hits' => isset($info['hits']) ? (int) $info['hits'] : 0,
                'last_used' => isset($info['last_used_timestamp']) ? (int) $info['last_used_timestamp'] : 0,
            );
        }

        return $scripts;
    }

    /**
     * Reports whether OPcache compiled-script metrics are available.
     *
     * @return bool True when the extension is loaded and enabled for this SAPI.
     */
    public static function opcacheAvailable(): bool
    {
        if (!function_exists('opcache_get_status')) {
            return false;
        }

        $status = @opcache_get_status(false);

        return is_array($status) && !empty($status['opcache_enabled']);
    }

    /**
     * Compiles every PHP file under the given directories into OPcache.
     *
     * This is opt-in because it fills the OPcache shared-memory segment. Compile
     * errors are counted, not thrown: some files legitimately need a parent class
     * at link time even though they compile fine.
     *
     * @param string   $root        Application root.
     * @param string[] $directories Relative directories to compile.
     * @param string[] $skip        Relative paths to skip.
     * @return array<string,mixed> Compiled-script map plus an error count.
     */
    public static function compileAll(string $root, array $directories, array $skip = array()): array
    {
        $compiled = array();
        $errors = 0;

        if (!function_exists('opcache_compile_file')) {
            return array('scripts' => $compiled, 'errors' => 0, 'available' => false);
        }

        $root = rtrim(str_replace('\\', '/', $root), '/');

        $skip = array_map(static function (string $entry): string {
            return trim(str_replace('\\', '/', $entry), '/');
        }, $skip);

        // Already-loaded files cannot be compiled again: opcache_compile_file()
        // would re-declare their classes and raise a fatal error.
        $loaded = array();

        foreach (get_included_files() as $includedFile) {
            $real = realpath($includedFile);
            $loaded[$real !== false ? $real : $includedFile] = true;
        }

        foreach ($directories as $directory) {
            $absoluteDirectory = $root . '/' . ltrim(str_replace('\\', '/', $directory), '/');

            if (!is_dir($absoluteDirectory)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($absoluteDirectory, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }

                if (strtolower($file->getExtension()) !== 'php') {
                    continue;
                }

                $absolute = str_replace('\\', '/', $file->getPathname());
                $relative = ltrim(substr($absolute, strlen($root)), '/');

                if (self::isSkipped($relative, $skip)) {
                    continue;
                }

                $real = realpath($absolute);

                if (isset($loaded[$real !== false ? $real : $absolute])) {
                    continue;
                }

                $success = @opcache_compile_file($absolute);

                if ($success === false) {
                    $errors++;
                }
            }
        }

        foreach (self::opcacheScripts() as $path => $info) {
            $compiled[$path] = $info['memory'];
        }

        return array('scripts' => $compiled, 'errors' => $errors, 'available' => true);
    }

    /**
     * Returns the files PHP has loaded in the current process.
     *
     * @param string $root Application root used to relativise paths.
     * @return array<string,int> Relative path => file size in bytes.
     */
    public static function loadedFiles(string $root = ''): array
    {
        $files = array();

        foreach (get_included_files() as $path) {
            $relative = $path;

            if ($root !== '') {
                $normalisedRoot = rtrim(str_replace('\\', '/', $root), '/');
                $normalisedPath = str_replace('\\', '/', $relative);

                if ($normalisedRoot !== '' && strpos($normalisedPath, $normalisedRoot . '/') === 0) {
                    $relativePath = substr($normalisedPath, strlen($normalisedRoot) + 1);
                    $relative = $relativePath !== false ? $relativePath : $normalisedPath;
                }
            }

            $size = @filesize($path);
            $files[$relative] = $size !== false ? $size : 0;
        }

        /** @var array<string,int> $files */
        return $files;
    }

    /**
     * Converts a map of path => bytes into a sorted top-N list.
     *
     * @param array<string,int> $items   Path/name => bytes.
     * @param int               $limit   Maximum entries to return (0 means all).
     * @return array<string,int> Sorted descending by bytes.
     */
    public static function topByBytes(array $items, int $limit = 20): array
    {
        arsort($items, SORT_NUMERIC);

        if ($limit > 0 && count($items) > $limit) {
            return array_slice($items, 0, $limit, true);
        }

        return $items;
    }

    /**
     * Tests whether a relative path belongs to executable first-party code.
     *
     * `bin/`, runtime caches and absolute system paths (for example `/var/...`
     * from PHP itself) are not part of the application footprint and must not
     * appear in compiled-memory attributions.
     *
     * @param string $relative Relative path (or an absolute path outside the root).
     * @return bool True for `lib/`, `admin/`, `api/`, `install/`, themes and root PHP files.
     */
    public static function isCodePath(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');

        if ($relative === '') {
            return false;
        }

        if (strpos($relative, '/') === false) {
            return strtolower((string) pathinfo($relative, PATHINFO_EXTENSION)) === 'php';
        }

        $prefixes = array('lib/', 'admin/', 'api/', 'install/', 'public/themes/');

        foreach ($prefixes as $prefix) {
            if (strpos($relative, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the relative path when the absolute path is inside the root.
     *
     * @param string $absolute Absolute path.
     * @param string $root     Application root.
     * @return string Relative path, or the original path when outside the root.
     */
    public static function relativize(string $absolute, string $root): string
    {
        $normalised = str_replace('\\', '/', $absolute);
        $normalisedRoot = rtrim(str_replace('\\', '/', $root), '/');

        if ($normalisedRoot !== '' && strpos($normalised, $normalisedRoot . '/') === 0) {
            $relative = substr($normalised, strlen($normalisedRoot) + 1);
            return $relative !== false ? $relative : $normalised;
        }

        return $normalised;
    }

    /**
     * Tests whether an absolute path is inside the application root.
     *
     * @param string $absolute Absolute path.
     * @param string $root     Application root.
     * @return bool
     */
    private static function isWithinRoot(string $absolute, string $root): bool
    {
        return $absolute === $root || strpos($absolute, $root . '/') === 0;
    }

    /**
     * Tests whether a relative path matches any skip entry.
     *
     * @param string   $relative Relative path.
     * @param string[] $skip     Normalised skip entries.
     * @return bool
     */
    private static function isSkipped(string $relative, array $skip): bool
    {
        foreach ($skip as $entry) {
            if ($entry === '') {
                continue;
            }

            if ($relative === $entry || strpos($relative, $entry . '/') === 0) {
                return true;
            }
        }

        return false;
    }
}
