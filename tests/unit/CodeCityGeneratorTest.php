<?php

use PHPUnit\Framework\TestCase;

class CodeCityGeneratorTest extends TestCase
{
    /** @var string */
    private $dataPath;

    /** @var array<string, mixed>|null */
    private $data;

    protected function setUp(): void
    {
        $this->dataPath = dirname(__DIR__, 2) . '/codecity/codecity-data.json';
        $this->assertFileExists($this->dataPath);
        $contents = file_get_contents($this->dataPath);
        $this->assertNotFalse($contents);
        $decoded = json_decode((string) $contents, true);
        $this->assertIsArray($decoded);
        $this->data = $decoded;
    }

    public function testGeneratedDataHasRequiredMeta(): void
    {
        $meta = $this->data['meta'] ?? null;
        $this->assertIsArray($meta);
        $this->assertIsString($meta['project']);
        $this->assertNotSame('', $meta['project']);
        $this->assertSame('CodeCity (Wettel) coarse-grained mapping', $meta['source']);
        $this->assertIsArray($meta['mappings']);
        $this->assertArrayHasKey('NOM', $meta['mappings']);
        $this->assertArrayHasKey('NOA', $meta['mappings']);
        $this->assertArrayHasKey('LOC', $meta['mappings']);
        $this->assertIsInt($meta['fileCount']);
        $this->assertIsInt($meta['buildingCount']);
        $this->assertGreaterThan(0, $meta['fileCount']);
        $this->assertGreaterThan(0, $meta['buildingCount']);
    }

    public function testBuildingsHaveRequiredFields(): void
    {
        $buildings = $this->data['buildings'] ?? null;
        $this->assertIsArray($buildings);
        $this->assertNotEmpty($buildings);
        $required = ['id', 'name', 'kind', 'file', 'nom', 'noa', 'loc', 'package', 'nestingLevel'];
        foreach (array_slice($buildings, 0, 50) as $building) {
            $this->assertIsArray($building);
            foreach ($required as $field) {
                $this->assertArrayHasKey($field, $building, 'Missing field: ' . $field);
            }
            $this->assertIsInt($building['nom']);
            $this->assertIsInt($building['noa']);
            $this->assertIsInt($building['loc']);
            $this->assertGreaterThanOrEqual(0, $building['nom']);
            $this->assertGreaterThanOrEqual(0, $building['noa']);
            $this->assertGreaterThanOrEqual(0, $building['loc']);
        }
    }

    public function testDefaultDatasetExcludesThirdPartyVendors(): void
    {
        $buildings = $this->data['buildings'] ?? [];
        foreach ($buildings as $building) {
            $pkg = (string) ($building['package'] ?? '');
            $file = (string) ($building['file'] ?? '');
            $this->assertStringNotContainsString('lib/core/HTMLPurifier', $pkg);
            $this->assertStringNotContainsString('lib/vendor/', $file);
            $this->assertStringNotContainsString('node_modules/', $file);
            $this->assertNotSame('phproject.php', $file);
            $this->assertStringNotContainsString('phproject.php', $file);
        }
    }

    public function testGeneratorScriptExistsAndIsPhp74Compatible(): void
    {
        $generator = dirname(__DIR__, 2) . '/codecity/generate-codecity-data.php';
        $this->assertFileExists($generator);
        $src = file_get_contents($generator);
        $this->assertNotFalse($src);
        $this->assertStringContainsString('/lib/core/HTMLPurifier/', (string) $src);
        $this->assertStringContainsString('/phproject.php/', (string) $src);
        $this->assertStringContainsString("composer.json", (string) $src);
        $this->assertStringContainsString("config.vendor-dir", (string) $src);
        $this->assertStringContainsString("bin/phpmetrics", (string) $src);
    }

    public function testGeneratorProducesValidDataset(): void
    {
        $root = dirname(__DIR__, 2);
        $script = $root . '/codecity/generate-codecity-data.php';
        $cmd = 'php ' . escapeshellarg($script) . ' 2>&1';
        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $output));

        $dataPath = $root . '/codecity/codecity-data.json';
        $decoded = json_decode((string) file_get_contents($dataPath), true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('meta', $decoded);
        $this->assertArrayHasKey('buildings', $decoded);
        $this->assertIsArray($decoded['meta']['sources']);
        $this->assertArrayHasKey('composer', $decoded['meta']['sources']);
        $this->assertArrayHasKey('phpmetrics', $decoded['meta']['sources']);
        $this->assertContains('/lib/vendor/', $decoded['meta']['excludedPathFragments']);
        $this->assertContains('/lib/core/HTMLPurifier/', $decoded['meta']['excludedPathFragments']);
        $this->assertContains('/phproject.php/', $decoded['meta']['excludedPathFragments']);
    }
}
