<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the preload guard in Bootstrap::initialize() (Phase 1).
 */
class BootstrapPreloadGuardTest extends TestCase
{
    /**
     * Absolute path to the application root.
     */
    private function appRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Absolute path to the preload entry script.
     */
    private function preloadPath(): string
    {
        return $this->appRoot() . '/bin/preload.php';
    }

    /**
     * Run an isolated PHP process and return [exitCode, output].
     *
     * @param string $code PHP code passed to -r.
     * @param bool $withPreload Whether to enable opcache.preload.
     * @return array{0:int,1:string}
     */
    private function runPhp(string $code, bool $withPreload): array
    {
        $command = 'XDEBUG_MODE=off ' . escapeshellarg(PHP_BINARY);

        if ($withPreload) {
            $command .= ' -d opcache.enable_cli=1 -d opcache.preload=' . escapeshellarg($this->preloadPath());
        }

        $command .= ' -r ' . escapeshellarg($code) . ' 2>/dev/null';

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [$exitCode, trim(implode("\n", $output))];
    }

    /**
     * Build probe code that bootstraps the app and reports utility includes.
     */
    private function probeCode(): string
    {
        $root = var_export($this->appRoot(), true);

        return <<<PHP
\$root = {$root};
\$before = get_included_files();
require \$root . '/lib/vendor/autoload.php';
require \$root . '/lib/common.php';
\$app = \\Scriptlog\\Core\\Bootstrap::initialize(sys_get_temp_dir() . '/scriptlog_preload_probe_' . uniqid() . '/');
\$after = get_included_files();
\$added = array_values(array_diff(\$after, \$before));
\$addedUtilities = array_values(array_filter(\$added, static function (\$file) {
    \$normalized = str_replace('\\\\', '/', \$file);
    return strpos(\$normalized, '/lib/utility/') !== false || substr(\$normalized, -19) === '/utility-loader.php';
}));
echo json_encode([
    'context' => \$app instanceof \\Scriptlog\\Core\\AppContext,
    'added_utilities' => \$addedUtilities,
    'plugin_constant_defined' => defined('PLUGIN_REQUIRED_FIELDS'),
    'plugin_constant_has_name' => defined('PLUGIN_REQUIRED_FIELDS') && is_array(PLUGIN_REQUIRED_FIELDS) && in_array('plugin_name', PLUGIN_REQUIRED_FIELDS, true),
]);
PHP;
    }

    public function testPreloadedRequestSkipsUtilityLoaderIncludes(): void
    {
        list($exitCode, $raw) = $this->runPhp($this->probeCode(), true);

        $this->assertSame(0, $exitCode, $raw);
        $result = json_decode($raw, true);
        $this->assertIsArray($result, 'Unexpected probe output: ' . $raw);
        $this->assertTrue($result['context'], 'Bootstrap should still return AppContext under preload');
        $this->assertSame(
            [],
            $result['added_utilities'],
            'Bootstrap::initialize() must not include utility files when the loader is preloaded'
        );
    }

    public function testPreloadedRequestRestoresUtilityConstants(): void
    {
        list($exitCode, $raw) = $this->runPhp($this->probeCode(), true);

        $this->assertSame(0, $exitCode, $raw);
        $result = json_decode($raw, true);
        $this->assertIsArray($result, 'Unexpected probe output: ' . $raw);
        $this->assertTrue($result['plugin_constant_defined'], 'PLUGIN_REQUIRED_FIELDS must be defined on preloaded requests');
        $this->assertTrue($result['plugin_constant_has_name'], 'PLUGIN_REQUIRED_FIELDS must carry the plugin validator fields');
    }

    public function testNonPreloadedRequestStillLoadsUtilities(): void
    {
        list($exitCode, $raw) = $this->runPhp($this->probeCode(), false);

        $this->assertSame(0, $exitCode, $raw);
        $result = json_decode($raw, true);
        $this->assertIsArray($result, 'Unexpected probe output: ' . $raw);
        $this->assertTrue($result['context'], 'Bootstrap should still return AppContext without preload');
        $this->assertNotEmpty($result['added_utilities'], 'Without preload the loader must still load utilities');
        $this->assertContains('utility-loader.php', array_map('basename', $result['added_utilities']));
    }
}
