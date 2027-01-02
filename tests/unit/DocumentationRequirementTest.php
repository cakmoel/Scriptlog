<?php

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the documentation truth pass (plan item B1).
 *
 * The README PHP requirement must match composer.json, the developer
 * guide prerequisites table must match, and the volatile test count
 * claims must not come back.
 *
 * @coversDefaultClass none
 */
class DocumentationRequirementTest extends TestCase
{
    /**
     * Repository root (tests/unit -> project root).
     *
     * @var string
     */
    private $root;

    /**
     * Set up and resolve the repository root.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->root = dirname(__DIR__, 2);
    }

    /**
     * The README PHP requirement must equal composer.json's require.php.
     *
     * @return void
     */
    public function testReadmePhpRequirementMatchesComposerJson(): void
    {
        $composer = json_decode(file_get_contents($this->root . '/composer.json'), true);
        $this->assertIsArray($composer);
        $required = $composer['require']['php'];
        $this->assertSame('>=7.4', $required);

        $readme = file_get_contents($this->root . '/README.md');
        $phpLine = null;
        foreach (explode("\n", $readme) as $line) {
            if (preg_match('/^- \*\*PHP:\*\*/', $line)) {
                $phpLine = $line;
                break;
            }
        }
        $this->assertNotNull($phpLine, 'README must contain a "- **PHP:** ..." requirements line');
        $this->assertStringContainsString($required, $phpLine);
    }

    /**
     * The developer guide prerequisites table must match composer.json.
     *
     * @return void
     */
    public function testDeveloperGuidePhpRequirementMatchesComposerJson(): void
    {
        $composer = json_decode(file_get_contents($this->root . '/composer.json'), true);
        $required = $composer['require']['php'];

        $guide = file_get_contents($this->root . '/docs/dev-docs/DEVELOPER_GUIDE.md');
        $found = false;
        foreach (explode("\n", $guide) as $line) {
            if (preg_match('/^\| \*\*PHP\*\*/', $line)) {
                $this->assertStringContainsString($required, $line);
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Developer guide must contain a PHP prerequisites row');
    }

    /**
     * The README must not advertise the old PHP 8.3+ requirement badge.
     *
     * @return void
     */
    public function testReadmeDoesNotAdvertisePhp8Dot3Plus(): void
    {
        $readme = file_get_contents($this->root . '/README.md');

        $this->assertStringNotContainsString('PHP-8.3%2B', $readme);
    }

    /**
     * Volatile test count claims must not return to the prose.
     *
     * @return void
     */
    public function testVolatileTestCountsAreRemovedFromDocs(): void
    {
        $files = array(
            $this->root . '/AGENTS.md',
            $this->root . '/docs/dev-docs/DEVELOPER_GUIDE.md',
            $this->root . '/docs/dev-docs/TESTING_GUIDE.md',
        );

        foreach ($files as $file) {
            $content = file_get_contents($file);
            $this->assertStringNotContainsString('3,088 tests', $content, $file . ' still claims 3,088 tests');
            $this->assertStringNotContainsString('3,250 tests', $content, $file . ' still claims 3,250 tests');
            $this->assertStringNotContainsString('| **Test Files** | 285', $content, $file . ' still claims 285 test files');
        }
    }
}
