<?php defined('SCRIPTLOG') || define('SCRIPTLOG', true);
/**
 * PluginService Test
 * 
 * Tests for plugin business logic.
 * 
 * @category Tests
 * @version 1.0
 */

use PHPUnit\Framework\TestCase;

class PluginServiceTest extends TestCase
{
    private $pluginService;
    private $pluginDaoMock;
    private $validatorMock;
    private $sanitizeMock;

    protected function setUp(): void
    {
        $this->pluginDaoMock = $this->createMock(\PluginDao::class);
        $this->validatorMock = $this->createMock(\FormValidator::class);
        $this->sanitizeMock = $this->createMock(\Sanitize::class);
        
        $this->pluginService = new \PluginService(
            $this->pluginDaoMock,
            $this->validatorMock,
            $this->sanitizeMock
        );
    }

    public function testSetPluginId(): void
    {
        $this->pluginService->setPluginId(1);
        $this->assertTrue(true);
    }

    public function testSetPluginName(): void
    {
        $this->pluginService->setPluginName('Test Plugin');
        $this->assertTrue(true);
    }

    public function testSetPluginLink(): void
    {
        $this->pluginService->setPluginLink('http://example.com');
        $this->assertTrue(true);
    }

    public function testSetPluginDirectory(): void
    {
        $this->pluginService->setPluginDirectory('test-plugin');
        $this->assertTrue(true);
    }

    public function testSetPluginDescription(): void
    {
        $this->pluginService->setPluginDescription('Test plugin description');
        $this->assertTrue(true);
    }

    public function testSetPluginStatus(): void
    {
        $this->pluginService->setPluginStatus('Y');
        $this->assertTrue(true);
    }

    public function testSetPluginLevel(): void
    {
        $this->pluginService->setPluginLevel('administrator');
        $this->assertTrue(true);
    }

    public function testSetPluginSort(): void
    {
        $this->pluginService->setPluginSort(1);
        $this->assertTrue(true);
    }

    public function testGrabPlugins(): void
    {
        $this->pluginDaoMock->method('getPlugins')->willReturn([]);
        $plugins = $this->pluginService->grabPlugins();
        $this->assertIsArray($plugins);
    }

    public function testGrabPlugin(): void
    {
        $this->pluginDaoMock->method('getPlugin')->willReturn(['ID' => 1, 'plugin_name' => 'Test Plugin']);
        $plugin = $this->pluginService->grabPlugin(1);
        $this->assertIsArray($plugin);
    }

    public function testTotalPlugins(): void
    {
        $this->pluginDaoMock->method('totalPluginRecords')->willReturn(5);
        $total = $this->pluginService->totalPlugins();
        $this->assertEquals(5, $total);
    }

    public function testIsPluginExists(): void
    {
        $this->pluginDaoMock->method('pluginExists')->willReturn(true);
        $exists = $this->pluginService->isPluginExists('Test Plugin');
        $this->assertTrue($exists);
    }

    public function testPluginLevelDropDown(): void
    {
        $this->pluginDaoMock->method('dropDownPluginLevel')->willReturn('<select><option>administrator</option></select>');
        $dropdown = $this->pluginService->pluginLevelDropDown();
        $this->assertIsString($dropdown);
    }

    public function testHeadlessActivationRejectsInvalidManifest(): void
    {
        $this->pluginDaoMock->method('getPlugin')->willReturn(array(
            'ID' => 5,
            'plugin_name' => 'Tampered',
            'plugin_directory' => 'missing-plugin-dir',
            'plugin_manifest' => str_repeat('a', 64),
        ));
        $this->pluginDaoMock->expects($this->never())->method('activatePlugin');

        $this->pluginService->setPluginId(5);
        $result = $this->pluginService->activateInstalledPluginHeadless();

        $this->assertFalse($result['success']);
        $this->assertSame('plugin_manifest_invalid', $result['error']);
    }

    public function testHeadlessActivationRejectsMissingPlugin(): void
    {
        $this->pluginDaoMock->method('getPlugin')->willReturn(false);
        $this->pluginDaoMock->expects($this->never())->method('activatePlugin');

        $this->pluginService->setPluginId(99);
        $result = $this->pluginService->activateInstalledPluginHeadless();

        $this->assertFalse($result['success']);
        $this->assertSame('plugin_not_found', $result['error']);
    }

    public function testHeadlessActivationRunsManifestSchemaAndBoot(): void
    {
        $directory = 'sltest' . bin2hex(random_bytes(4));
        $path = __DIR__ . '/../../admin/plugins/' . $directory;
        mkdir($path, 0777, true);
        file_put_contents($path . '/plugin.ini', "[INFO]\nplugin_name = \"Test\"\nplugin_loader = \"TestPlugin\"\n");
        file_put_contents($path . '/TestPlugin.php', "<?php\nclass TestPlugin_" . $directory . " {}\n");
        file_put_contents($path . '/schema.sql', "CREATE TABLE IF NOT EXISTS tbl_{$directory}_items (ID INT);\n");
        require_once __DIR__ . '/../../lib/utility/plugin-manifest.php';
        $hash = plugin_manifest_hash($path);

        $this->pluginDaoMock->method('getPlugin')->willReturn(array(
            'ID' => 8,
            'plugin_name' => 'Test',
            'plugin_directory' => $directory,
            'plugin_manifest' => $hash,
        ));
        $this->pluginDaoMock->expects($this->once())
            ->method('executeValidatedSchemaStatement')
            ->with($this->stringContains('CREATE TABLE'))
            ->willReturn(true);
        $this->pluginDaoMock->expects($this->once())
            ->method('activatePlugin')
            ->with(8, $this->sanitizeMock);

        try {
            $this->pluginService->setPluginId(8);
            $result = $this->pluginService->activateInstalledPluginHeadless();
            $this->assertTrue($result['success']);
        } finally {
            @unlink($path . '/plugin.ini');
            @unlink($path . '/TestPlugin.php');
            @unlink($path . '/schema.sql');
            @rmdir($path);
        }
    }

    public function testHeadlessDeactivationUpdatesStatus(): void
    {
        $this->pluginDaoMock->method('getPlugin')->willReturn(array(
            'ID' => 6,
            'plugin_name' => 'Plugin',
            'plugin_directory' => 'plugin',
        ));
        $this->pluginDaoMock->expects($this->once())
            ->method('deactivatePlugin')
            ->with(6, $this->sanitizeMock);

        $this->pluginService->setPluginId(6);
        $this->assertTrue($this->pluginService->deactivateInstalledPluginHeadless());
    }
}
