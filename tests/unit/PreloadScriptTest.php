<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the opcache preload entry point (Phase 1).
 */
class PreloadScriptTest extends TestCase
{
    /**
     * Absolute path to the preload entry script.
     */
    private function preloadPath(): string
    {
        return dirname(__DIR__, 2) . '/bin/preload.php';
    }

    public function testPreloadScriptExistsWithPhpDoc(): void
    {
        $path = $this->preloadPath();

        $this->assertFileExists($path);
        $source = file_get_contents($path);

        $this->assertIsString($source);
        $this->assertStringContainsString('/**', $source, 'bin/preload.php must include a PHPDoc block');
        $this->assertStringContainsString("define('SCRIPTLOG', true)", $source);
        $this->assertStringContainsString("lib/vendor/autoload.php", $source);
        $this->assertStringContainsString("lib/utility-loader.php", $source);
        $executableSource = php_strip_whitespace($path);
        $this->assertStringNotContainsString('php_sapi_name', $executableSource, 'Preload script must not guard on SAPI');
    }

    public function testPreloadScriptPassesPhpLint(): void
    {
        $output = [];
        $exitCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($this->preloadPath()) . ' 2>&1', $output, $exitCode);

        $this->assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testPreloadBindsUtilityFunctionsAndAliasesIntoRequests(): void
    {
        $preload = $this->preloadPath();
        $probe = <<<'PHP'
$result = [
    'function_exists' => function_exists('absolute_url'),
    'loader_function_exists' => function_exists('load_core_utilities'),
    'download_utility_class' => class_exists('DownloadUtility', false),
    'rate_limiter_alias' => class_exists('RateLimiter', false),
    'scriptlog_constant_persisted' => defined('SCRIPTLOG'),
];
echo json_encode($result);
PHP;

        $command = 'XDEBUG_MODE=off ' . escapeshellarg(PHP_BINARY)
            . ' -d opcache.enable_cli=1'
            . ' -d opcache.preload=' . escapeshellarg($preload)
            . ' -r ' . escapeshellarg($probe)
            . ' 2>&1';

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        $raw = trim(implode("\n", $output));

        $this->assertSame(0, $exitCode, $raw);
        $decoded = json_decode($raw, true);

        $this->assertIsArray($decoded, 'Unexpected preload probe output: ' . $raw);
        $this->assertTrue($decoded['function_exists'], 'Preloaded utility functions must persist into requests');
        $this->assertTrue($decoded['loader_function_exists'], 'Preloaded loader function must persist into requests');
        $this->assertTrue($decoded['download_utility_class'], 'Preloaded utility classes must persist into requests');
        $this->assertTrue($decoded['rate_limiter_alias'], 'Preloaded class_alias shim must persist into requests');
        $this->assertFalse($decoded['scriptlog_constant_persisted'], 'User constants do not persist across preload');
    }
}
