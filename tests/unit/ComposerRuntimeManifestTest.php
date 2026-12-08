<?php
/**
 * Drift guard for the generated production Composer manifest and lock.
 *
 * composer.json/composer.lock are the sources of truth. These tests fail
 * whenever composer-runtime.json or composer-runtime.lock stop being the
 * deterministic dev-free derivation of those files.
 *
 * @package Scriptlog
 */

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/bin/generate-composer-runtime.php';

/**
 * Verify the production Composer files stay synchronized with development.
 */
final class ComposerRuntimeManifestTest extends TestCase
{
    /**
     * Absolute path to the project root.
     *
     * @var string
     */
    private string $root;

    /**
     * Decoded composer.json.
     *
     * @var array<string,mixed>
     */
    private array $sourceManifest;

    /**
     * Decoded composer.lock.
     *
     * @var array<string,mixed>
     */
    private array $sourceLock;

    /**
     * Decoded composer-runtime.json.
     *
     * @var array<string,mixed>
     */
    private array $runtimeManifest;

    /**
     * Decoded composer-runtime.lock.
     *
     * @var array<string,mixed>
     */
    private array $runtimeLock;

    /**
     * Load all four Composer files before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = dirname(__DIR__, 2);
        $this->sourceManifest = composer_runtime_read_json($this->root . '/composer.json');
        $this->sourceLock = composer_runtime_read_json($this->root . '/composer.lock');
        $this->runtimeManifest = composer_runtime_read_json($this->root . '/composer-runtime.json');
        $this->runtimeLock = composer_runtime_read_json($this->root . '/composer-runtime.lock');
    }

    /**
     * The committed runtime manifest must equal the generated derivation.
     *
     * @return void
     */
    public function testRuntimeManifestMatchesGeneratedOutput(): void
    {
        $this->assertSame(
            composer_runtime_build_manifest($this->sourceManifest),
            $this->runtimeManifest,
            'Run php bin/generate-composer-runtime.php after changing composer.json.'
        );
    }

    /**
     * Production and development must resolve the same package constraints.
     *
     * @return void
     */
    public function testRuntimeRequirementsMatchSource(): void
    {
        $this->assertSame($this->sourceManifest['require'], $this->runtimeManifest['require']);
        $this->assertSame($this->sourceManifest['autoload'], $this->runtimeManifest['autoload']);
        $this->assertSame($this->sourceManifest['extra']['patches'], $this->runtimeManifest['extra']['patches']);
    }

    /**
     * The runtime manifest must contain no development-only configuration.
     *
     * @return void
     */
    public function testRuntimeManifestIsDevFree(): void
    {
        $this->assertArrayNotHasKey('require-dev', $this->runtimeManifest);
        $this->assertArrayNotHasKey('scripts', $this->runtimeManifest);
        $this->assertArrayNotHasKey('autoload-dev', $this->runtimeManifest);
        $this->assertArrayNotHasKey('bamarni-bin', $this->runtimeManifest['extra']);
        $this->assertTrue($this->runtimeManifest['config']['platform-check']);

        foreach (array_keys($this->runtimeManifest['config']['allow-plugins']) as $plugin) {
            $this->assertArrayHasKey($plugin, $this->runtimeManifest['require']);
        }
    }

    /**
     * The committed runtime lock must equal the generated derivation.
     *
     * @return void
     */
    public function testRuntimeLockMatchesGeneratedOutput(): void
    {
        $expected = composer_runtime_build_lock($this->runtimeManifest, $this->sourceLock);

        $this->assertSame(
            $expected,
            $this->runtimeLock,
            'Run php bin/generate-composer-runtime.php after changing composer.lock.'
        );
    }

    /**
     * Production installs must use the exact versions from composer.lock.
     *
     * @return void
     */
    public function testRuntimeLockKeepsProductionPackageVersions(): void
    {
        $this->assertSame($this->sourceLock['packages'], $this->runtimeLock['packages']);
        $this->assertSame([], $this->runtimeLock['packages-dev']);
        $this->assertSame([], $this->runtimeLock['platform-dev']);
    }

    /**
     * Both locks must carry the content-hash of their own manifest.
     *
     * @return void
     */
    public function testLockContentHashesMatchTheirManifests(): void
    {
        $this->assertSame(
            composer_runtime_content_hash($this->sourceManifest),
            $this->sourceLock['content-hash'],
            'composer.lock is out of date with composer.json.'
        );
        $this->assertSame(
            composer_runtime_content_hash($this->runtimeManifest),
            $this->runtimeLock['content-hash'],
            'composer-runtime.lock is out of date with composer-runtime.json.'
        );
    }
}
