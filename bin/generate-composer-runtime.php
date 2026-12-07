<?php
/**
 * Generate the production Composer manifest and lock file.
 *
 * composer.json is the single source of truth. This script derives
 * composer-runtime.json by removing development-only settings and enabling
 * the platform check, then derives composer-runtime.lock from the current
 * composer.lock so a production install reproduces the tested package set.
 *
 * Usage:
 *   php bin/generate-composer-runtime.php          Write both generated files.
 *   php bin/generate-composer-runtime.php --check  Verify without writing.
 *
 * @package Scriptlog
 */

declare(strict_types=1);

/**
 * Manifest keys contributing to Composer's lock content-hash.
 *
 * Mirrors Composer\Package\Locker::getContentHash() (Composer 2.x).
 *
 * @var string[]
 */
const COMPOSER_RUNTIME_HASH_KEYS = [
    'name',
    'version',
    'require',
    'require-dev',
    'conflict',
    'replace',
    'provide',
    'minimum-stability',
    'prefer-stable',
    'repositories',
    'extra',
];

/**
 * Read and decode a JSON file from disk.
 *
 * @param string $path Absolute path to the JSON file.
 * @return array<string,mixed> Decoded JSON object.
 * @throws RuntimeException When the file is missing or unreadable.
 * @throws JsonException When the file does not contain valid JSON.
 */
function composer_runtime_read_json(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException('Missing required file: ' . $path);
    }

    $contents = file_get_contents($path);

    if ($contents === false) {
        throw new RuntimeException('Unable to read file: ' . $path);
    }

    return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Encode data as deterministic, human-readable JSON.
 *
 * Flags are passed explicitly so the output cannot change with PHP defaults.
 *
 * @param array<string,mixed> $data Data to encode.
 * @return string JSON document terminated by a newline.
 * @throws JsonException When the data cannot be encoded.
 */
function composer_runtime_encode_json(array $data): string
{
    $options = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    return json_encode($data, $options) . PHP_EOL;
}

/**
 * Derive the dev-free production manifest from composer.json.
 *
 * Intentional differences from composer.json:
 * - no require-dev, scripts or autoload-dev;
 * - platform-check enabled for production;
 * - allow-plugins limited to plugins present in require;
 * - no bamarni-bin configuration (dev-only plugin).
 *
 * @param array<string,mixed> $source Decoded composer.json.
 * @return array<string,mixed> Decoded composer-runtime.json content.
 */
function composer_runtime_build_manifest(array $source): array
{
    $runtime = $source;

    unset($runtime['require-dev'], $runtime['scripts'], $runtime['autoload-dev']);

    $runtime['config']['platform-check'] = true;

    $allowedPlugins = [];

    foreach ($source['config']['allow-plugins'] ?? [] as $plugin => $allowed) {
        if (isset($source['require'][$plugin])) {
            $allowedPlugins[$plugin] = $allowed;
        }
    }

    $runtime['config']['allow-plugins'] = $allowedPlugins;

    unset($runtime['extra']['bamarni-bin']);

    return $runtime;
}

/**
 * Compute the Composer content-hash for a manifest.
 *
 * @param array<string,mixed> $manifest Decoded manifest.
 * @return string 32-character MD5 content-hash.
 */
function composer_runtime_content_hash(array $manifest): string
{
    $relevant = [];

    foreach (COMPOSER_RUNTIME_HASH_KEYS as $key) {
        if (isset($manifest[$key])) {
            $relevant[$key] = $manifest[$key];
        }
    }

    if (isset($manifest['config']['platform'])) {
        $relevant['config']['platform'] = $manifest['config']['platform'];
    }

    ksort($relevant);

    return md5(json_encode($relevant));
}

/**
 * Derive the dev-free production lock from composer.lock.
 *
 * The production package set is copied verbatim; dev packages and dev-only
 * stability flags are removed, and the content-hash is recalculated against
 * the generated runtime manifest.
 *
 * @param array<string,mixed> $runtimeManifest Decoded composer-runtime.json.
 * @param array<string,mixed> $sourceLock Decoded composer.lock.
 * @return array<string,mixed> Decoded composer-runtime.lock content.
 */
function composer_runtime_build_lock(array $runtimeManifest, array $sourceLock): array
{
    $lock = $sourceLock;
    $lock['content-hash'] = composer_runtime_content_hash($runtimeManifest);
    $lock['packages-dev'] = [];
    $lock['platform-dev'] = [];

    $productionPackages = [];

    foreach ($lock['packages'] ?? [] as $package) {
        if (isset($package['name'])) {
            $productionPackages[$package['name']] = true;
        }
    }

    $stabilityFlags = [];

    foreach ($lock['stability-flags'] ?? [] as $package => $flag) {
        if (isset($productionPackages[$package])) {
            $stabilityFlags[$package] = $flag;
        }
    }

    $lock['stability-flags'] = $stabilityFlags;

    return $lock;
}

/**
 * Write or verify the generated runtime files.
 *
 * @param array<int,string> $arguments Command-line arguments.
 * @return int Exit status: 0 for success, 1 when --check detects drift.
 * @throws RuntimeException When a generated file cannot be written.
 */
function composer_runtime_main(array $arguments): int
{
    $root = dirname(__DIR__);
    $check = in_array('--check', $arguments, true);

    $sourceManifest = composer_runtime_read_json($root . '/composer.json');
    $sourceLock = composer_runtime_read_json($root . '/composer.lock');

    $manifest = composer_runtime_build_manifest($sourceManifest);
    $lock = composer_runtime_build_lock($manifest, $sourceLock);

    $files = [
        $root . '/composer-runtime.json' => composer_runtime_encode_json($manifest),
        $root . '/composer-runtime.lock' => composer_runtime_encode_json($lock),
    ];

    $driftDetected = false;

    foreach ($files as $path => $expected) {
        $current = is_file($path) ? file_get_contents($path) : null;

        if ($current === $expected) {
            echo ($check ? 'OK    ' : '      ') . basename($path) . ' is in sync' . PHP_EOL;
            continue;
        }

        $driftDetected = true;

        if ($check) {
            echo 'DRIFT ' . basename($path) . PHP_EOL;
            continue;
        }

        if (file_put_contents($path, $expected, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write file: ' . $path);
        }

        echo 'WROTE ' . basename($path) . PHP_EOL;
    }

    return $driftDetected && $check ? 1 : 0;
}

if (PHP_SAPI === 'cli'
    && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__
) {
    exit(composer_runtime_main($_SERVER['argv'] ?? []));
}
