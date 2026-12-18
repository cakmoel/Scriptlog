<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the tiered utility manifest generator and generated loader.
 */
class UtilityTierManifestTest extends TestCase
{
    /**
     * Absolute application root.
     *
     * @return string
     */
    private function appRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Run a fresh PHP process with the loader and report loaded utility files.
     *
     * @param string|null $tier Optional SCRIPTLOG_ENTRY_TIER constant value.
     * @param bool $invokeExplicitly Whether to call load_utility_tier() explicitly.
     * @return array<string, mixed>
     */
    private function probeLoader($tier, bool $invokeExplicitly = false): array
    {
        $root = var_export($this->appRoot(), true);
        $tierCode = $tier === null
            ? ''
            : 'define("SCRIPTLOG_ENTRY_TIER", ' . var_export($tier, true) . ");\n";
        $callCode = $invokeExplicitly
            ? 'load_utility_tier(' . var_export((string) $tier, true) . ");\n"
            : '';
        $code = <<<PHP
define('SCRIPTLOG', true);
{$tierCode}require {$root} . '/lib/vendor/autoload.php';
require {$root} . '/lib/utility-loader.php';
{$callCode}\$utilityFiles = [];
foreach (get_included_files() as \$file) {
    \$normalized = str_replace('\\\\', '/', \$file);
    if (strpos(\$normalized, '/lib/utility/') !== false) {
        \$utilityFiles[] = basename(\$file);
    }
}
sort(\$utilityFiles);
echo json_encode([
    'tier_defined' => defined('SCRIPTLOG_ENTRY_TIER'),
    'tier_value' => defined('SCRIPTLOG_ENTRY_TIER') ? SCRIPTLOG_ENTRY_TIER : null,
    'count' => count(\$utilityFiles),
    'files' => \$utilityFiles,
]);
PHP;

        $command = 'XDEBUG_MODE=off ' . escapeshellarg(PHP_BINARY)
            . ' -r ' . escapeshellarg($code) . ' 2>/dev/null';
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        $raw = trim(implode("\n", $output));

        $this->assertSame(0, $exitCode, 'Loader probe failed: ' . $raw);
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded, 'Unexpected loader probe output: ' . $raw);

        return $decoded;
    }

    /**
     * The committed loader must be reproducible from the generator.
     *
     * @return void
     */
    public function testCommittedLoaderMatchesGeneratorOutput(): void
    {
        $tmpOutput = sys_get_temp_dir() . '/scriptlog-utility-loader-' . uniqid() . '.php';
        $tmpReport = sys_get_temp_dir() . '/scriptlog-utility-report-' . uniqid() . '.md';

        $command = 'XDEBUG_MODE=off ' . escapeshellarg(PHP_BINARY)
            . ' ' . escapeshellarg($this->appRoot() . '/generate-utility-list.php')
            . ' --output=' . escapeshellarg($tmpOutput)
            . ' --report=' . escapeshellarg($tmpReport)
            . ' 2>&1';
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        $raw = implode("\n", $output);

        try {
            $this->assertSame(0, $exitCode, $raw);
            $this->assertFileExists($tmpOutput);
            $this->assertFileExists($tmpReport);
            $this->assertSame(
                file_get_contents($this->appRoot() . '/lib/utility-loader.php'),
                file_get_contents($tmpOutput),
                'lib/utility-loader.php must be regenerated with php generate-utility-list.php'
            );

            $report = (string) file_get_contents($tmpReport);
            $this->assertStringContainsString('# Utility Tier Audit Report', $report);
            $this->assertStringContainsString('## Dead candidates', $report);
            $this->assertStringContainsString('## Call-site index', $report);
        } finally {
            if (file_exists($tmpOutput)) {
                unlink($tmpOutput);
            }
            if (file_exists($tmpReport)) {
                unlink($tmpReport);
            }
        }
    }

    /**
     * The generated loader must expose all tier names and the full fallback.
     *
     * @return void
     */
    public function testGeneratedLoaderExposesNamedTiersAndFullFallback(): void
    {
        $source = (string) file_get_contents($this->appRoot() . '/lib/utility-loader.php');

        $this->assertStringContainsString("function load_core_utilities()", $source);
        $this->assertStringContainsString('static $loaded = false;', $source);
        $this->assertStringContainsString("function load_utility_tier(\$tier = 'front')", $source);
        foreach (['shared', 'front', 'admin', 'api', 'cli'] as $tier) {
            $this->assertStringContainsString("'" . $tier . "' => [", $source);
        }
        $this->assertStringContainsString("defined('SCRIPTLOG_ENTRY_TIER')", $source);
    }

    /**
     * Each named tier must load shared utilities plus its own area set.
     *
     * @return void
     */
    public function testTierLoadingSelectsSharedPlusAreaSets(): void
    {
        $shared = $this->probeLoader('shared');
        $front = $this->probeLoader('front');
        $admin = $this->probeLoader('admin');
        $api = $this->probeLoader('api');
        $cli = $this->probeLoader('cli');
        $full = $this->probeLoader(null);

        $this->assertSame(232, $full['count'], 'Direct loader include must keep the full-set fallback');
        $this->assertContains('export-wordpress.php', $full['files']);

        $sharedSet = array_flip($shared['files']);
        foreach (['front' => $front, 'admin' => $admin, 'api' => $api, 'cli' => $cli] as $name => $probe) {
            $this->assertSame($name, $probe['tier_value']);
            $this->assertGreaterThan(0, $probe['count']);
            $this->assertLessThan($full['count'], $probe['count']);
            foreach ($shared['files'] as $file) {
                $this->assertArrayHasKey($file, array_flip($probe['files']), $name . ' tier missing shared file ' . $file);
            }
            $this->assertNotEmpty($sharedSet);
        }

        $frontSet = array_flip($front['files']);
        $adminSet = array_flip($admin['files']);
        $apiSet = array_flip($api['files']);
        $cliSet = array_flip($cli['files']);

        $this->assertArrayHasKey('theme-meta.php', $frontSet);
        $this->assertArrayHasKey('write-htaccess.php', $adminSet);
        $this->assertArrayNotHasKey('write-htaccess.php', $frontSet);
        $this->assertArrayHasKey('rate-limiter.php', $apiSet);
        $this->assertArrayNotHasKey('rate-limiter.php', $frontSet);
        $this->assertArrayHasKey('get-browser-name.php', $cliSet);
        $this->assertArrayNotHasKey('get-browser-name.php', $frontSet);

        // Export/import utility classes are only loaded by admin and CLI tiers,
        // which are the only callers of ExportService and MigrationService.
        $sharedSet = array_flip($shared['files']);
        foreach (['export-wordpress.php', 'import-wordpress.php'] as $file) {
            $this->assertArrayNotHasKey($file, $sharedSet);
            $this->assertArrayNotHasKey($file, $frontSet);
            $this->assertArrayNotHasKey($file, $apiSet);
            $this->assertArrayHasKey($file, $adminSet);
            $this->assertArrayHasKey($file, $cliSet);
        }
        $this->assertArrayHasKey('generate-filename.php', $adminSet);
    }

    /**
     * Unknown tier names must fall back to the full utility set.
     *
     * @return void
     */
    public function testUnknownTierInvocationFallsBackToFullSet(): void
    {
        $result = $this->probeLoader('bogus', true);

        $this->assertSame(232, $result['count']);
        $this->assertContains('export-wordpress.php', $result['files']);
    }
}
