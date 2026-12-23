<?php
/**
 * PluginManifestTest
 *
 * Unit tests for lib/utility/plugin-manifest.php: file collection,
 * deterministic hashing, hash validation and verification against a
 * temporary plugin directory.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class PluginManifestTest extends TestCase
{
    /**
     * Temporary plugin directory.
     *
     * @var string
     */
    private $pluginDir;

    /**
     * Create a plugin fixture directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->pluginDir = sys_get_temp_dir() . '/plugin_manifest_' . uniqid('', true);
        mkdir($this->pluginDir . '/sub', 0777, true);

        file_put_contents($this->pluginDir . '/plugin.ini', "[INFO]\nplugin_name = \"Fixture\"\n");
        file_put_contents($this->pluginDir . '/main.php', "<?php\n// main\n");
        file_put_contents($this->pluginDir . '/sub/helper.php', "<?php\n// helper\n");
        file_put_contents($this->pluginDir . '/readme.txt', "ignored\n");
    }

    /**
     * Remove the fixture directory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach (array('', '/sub') as $sub) {
            foreach (glob($this->pluginDir . $sub . '/*') ?: array() as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
        foreach (array('/sub', '') as $sub) {
            if (is_dir($this->pluginDir . $sub)) {
                rmdir($this->pluginDir . $sub);
            }
        }
    }

    /**
     * Only plugin.ini and PHP files are collected, sorted, with forward
     * slashes.
     *
     * @return void
     */
    public function testRelativeFiles(): void
    {
        $this->assertSame(
            array('main.php', 'plugin.ini', 'sub/helper.php'),
            plugin_manifest_relative_files($this->pluginDir)
        );
    }

    /**
     * Invalid directories are rejected.
     *
     * @return void
     */
    public function testRelativeFilesRejectsInvalidDirectories(): void
    {
        $this->assertFalse(plugin_manifest_relative_files(''));
        $this->assertFalse(plugin_manifest_relative_files($this->pluginDir . '/missing'));

        $withoutIni = sys_get_temp_dir() . '/plugin_manifest_no_ini_' . uniqid('', true);
        mkdir($withoutIni);
        file_put_contents($withoutIni . '/main.php', '<?php');
        $this->assertFalse(plugin_manifest_relative_files($withoutIni));
        unlink($withoutIni . '/main.php');
        rmdir($withoutIni);
    }

    /**
     * The hash is deterministic and changes when a covered file changes.
     *
     * @return void
     */
    public function testHashIsDeterministicAndSensitive(): void
    {
        $first = plugin_manifest_hash($this->pluginDir);

        $this->assertTrue(plugin_manifest_is_hash($first));
        $this->assertSame($first, plugin_manifest_hash($this->pluginDir));

        file_put_contents($this->pluginDir . '/main.php', "<?php\n// changed\n");

        $this->assertNotSame($first, plugin_manifest_hash($this->pluginDir));

        // An ignored file does not affect the hash.
        $unchanged = plugin_manifest_hash($this->pluginDir);
        file_put_contents($this->pluginDir . '/readme.txt', "still ignored\n");
        $this->assertSame($unchanged, plugin_manifest_hash($this->pluginDir));
    }

    /**
     * A hash cannot be computed for an invalid directory.
     *
     * @return void
     */
    public function testHashRejectsInvalidDirectory(): void
    {
        $this->assertFalse(plugin_manifest_hash($this->pluginDir . '/missing'));
    }

    /**
     * Hash validation accepts only 64 lowercase hex characters.
     *
     * @return void
     */
    public function testIsHash(): void
    {
        $this->assertTrue(plugin_manifest_is_hash(str_repeat('a', 64)));
        $this->assertFalse(plugin_manifest_is_hash(str_repeat('A', 64)));
        $this->assertFalse(plugin_manifest_is_hash(str_repeat('a', 63)));
        $this->assertFalse(plugin_manifest_is_hash(null));
        $this->assertFalse(plugin_manifest_is_hash(123));
    }

    /**
     * Verify succeeds only for the recorded digest.
     *
     * @return void
     */
    public function testVerify(): void
    {
        $hash = plugin_manifest_hash($this->pluginDir);

        $this->assertTrue(plugin_manifest_verify($this->pluginDir, $hash));
        $this->assertTrue(plugin_manifest_verify($this->pluginDir, strtoupper($hash)));
        $this->assertFalse(plugin_manifest_verify($this->pluginDir, str_repeat('b', 64)));
        $this->assertFalse(plugin_manifest_verify($this->pluginDir, 'not-a-hash'));
        $this->assertFalse(plugin_manifest_verify($this->pluginDir . '/missing', $hash));
    }
}
