<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for entry-point tier selection in Bootstrap::initialize().
 */
class BootstrapTierLoadingTest extends TestCase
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
     * Bootstrap the application in an isolated process and report utility includes.
     *
     * @param string|null $tier Optional SCRIPTLOG_ENTRY_TIER constant.
     * @return array<string, mixed>
     */
    private function runBootstrapProbe($tier): array
    {
        $root = var_export($this->appRoot(), true);
        $tierCode = $tier === null
            ? ''
            : 'define("SCRIPTLOG_ENTRY_TIER", ' . var_export($tier, true) . ");\n";
        $code = <<<PHP
{$tierCode}\$root = {$root};
\$before = get_included_files();
require \$root . '/lib/vendor/autoload.php';
require \$root . '/lib/common.php';
\$app = \\Scriptlog\\Core\\Bootstrap::initialize(sys_get_temp_dir() . '/scriptlog_tier_probe_' . uniqid() . '/');
\$after = get_included_files();
\$added = array_values(array_diff(\$after, \$before));
\$utilities = [];
foreach (\$added as \$file) {
    \$normalized = str_replace('\\\\', '/', \$file);
    if (strpos(\$normalized, '/lib/utility/') !== false) {
        \$utilities[] = basename(\$file);
    }
}
sort(\$utilities);
echo json_encode([
    'context' => \$app instanceof \\Scriptlog\\Core\\AppContext,
    'tier' => defined('SCRIPTLOG_ENTRY_TIER') ? SCRIPTLOG_ENTRY_TIER : null,
    'count' => count(\$utilities),
    'files' => \$utilities,
    'plugin_constant_defined' => defined('PLUGIN_REQUIRED_FIELDS'),
]);
PHP;

        $command = 'XDEBUG_MODE=off ' . escapeshellarg(PHP_BINARY)
            . ' -r ' . escapeshellarg($code) . ' 2>/dev/null';
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        $raw = trim(implode("\n", $output));

        $this->assertSame(0, $exitCode, 'Bootstrap probe failed: ' . $raw);
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded, 'Unexpected bootstrap probe output: ' . $raw);

        return $decoded;
    }

    /**
     * Bootstrap without an entry tier must default to the front tier.
     *
     * @return void
     */
    public function testDefaultBootstrapSelectsFrontTier(): void
    {
        $result = $this->runBootstrapProbe(null);

        $this->assertTrue($result['context']);
        $this->assertSame('front', $result['tier']);
        $this->assertTrue($result['plugin_constant_defined']);
        $this->assertLessThan(232, $result['count']);
        $this->assertContains('theme-meta.php', $result['files']);
        $this->assertNotContains('write-htaccess.php', $result['files']);
        $this->assertNotContains('export-wordpress.php', $result['files']);
    }

    /**
     * Admin entry points must load the admin utility tier.
     *
     * @return void
     */
    public function testAdminBootstrapSelectsAdminTier(): void
    {
        $result = $this->runBootstrapProbe('admin');

        $this->assertTrue($result['context']);
        $this->assertSame('admin', $result['tier']);
        $this->assertContains('write-htaccess.php', $result['files']);
        $this->assertContains('admin-translations.php', $result['files']);
        $this->assertContains('export-wordpress.php', $result['files']);
        $this->assertTrue($result['plugin_constant_defined']);
    }

    /**
     * API entry points must load the API utility tier.
     *
     * @return void
     */
    public function testApiBootstrapSelectsApiTier(): void
    {
        $result = $this->runBootstrapProbe('api');

        $this->assertTrue($result['context']);
        $this->assertSame('api', $result['tier']);
        $this->assertContains('rate-limiter.php', $result['files']);
        $this->assertContains('generate-openapi-spec.php', $result['files']);
    }

    /**
     * CLI entry points must load the CLI utility tier.
     *
     * @return void
     */
    public function testCliBootstrapSelectsCliTier(): void
    {
        $result = $this->runBootstrapProbe('cli');

        $this->assertTrue($result['context']);
        $this->assertSame('cli', $result['tier']);
        $this->assertContains('get-browser-name.php', $result['files']);
    }
}
