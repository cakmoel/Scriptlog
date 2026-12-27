<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * InstallerPermissionsTest
 *
 * Covers install/include/permissions.php: canonical runtime directory
 * manifest parity with build-release.sh, directory creation, safe mode repair
 * and failure reporting.
 *
 * @category Tests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 */
final class InstallerPermissionsTest extends TestCase
{
    /**
     * Temporary directory root for each test.
     *
     * @var string
     */
    private $tempDir;

    /**
     * Load the installer permission helper.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../install/include/permissions.php';
    }

    /**
     * Create an isolated temp directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/installer_permissions_test_' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    /**
     * Remove the temp directory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->removeTree($this->tempDir);
    }

    /**
     * The PHP manifest must stay in sync with build-release.sh.
     *
     * @return void
     */
    public function testRuntimeManifestMatchesBuildScript(): void
    {
        $script = file_get_contents(__DIR__ . '/../../build-release.sh');
        $this->assertIsString($script);
        $this->assertSame(
            1,
            preg_match('/^RUNTIME_DIRS=\((.*?)^\)/ms', $script, $matches),
            'RUNTIME_DIRS block must exist in build-release.sh'
        );
        preg_match_all('/"([^"]+)"/', $matches[1], $paths);

        $this->assertSame($paths[1], installer_runtime_directories());
    }

    /**
     * Missing runtime directories are created with mode 0775.
     *
     * @return void
     */
    public function testPrepareRuntimeDirectoriesCreatesMissingDirectoriesWith0755ModeGroupWritable(): void
    {
        $base = $this->tempDir . '/app';
        mkdir($base, 0755, true);

        $result = installer_prepare_runtime_directories($base);

        $this->assertSame([], $result['failed']);
        $this->assertCount(count(installer_runtime_directories()), $result['created']);

        foreach (installer_runtime_directories() as $relative) {
            $path = $base . '/' . $relative;
            $this->assertDirectoryExists($path);
            $this->assertSame(0775, fileperms($path) & 0777, $relative);
            $this->assertSame(0, fileperms($path) & 0002, $relative . ' must not be world-writable');
        }
    }

    /**
     * Existing runtime directories are repaired to mode 0775.
     *
     * @return void
     */
    public function testPrepareRuntimeDirectoriesRepairsExistingDirectoryTo0775(): void
    {
        $base = $this->tempDir . '/app';
        $dir = $base . '/public/cache';
        mkdir($dir, 0755, true);

        $result = installer_prepare_runtime_directories($base);

        $this->assertSame([], $result['failed']);
        $this->assertContains('public/cache', $result['repaired']);
        $this->assertSame(0775, fileperms($dir) & 0777);
    }

    /**
     * Existing world-writable directories are tightened to 0775.
     *
     * @return void
     */
    public function testPrepareDirectoriesTightensWorldWritableDirectory(): void
    {
        $base = $this->tempDir . '/app';
        $dir = $base . '/public/cache';
        mkdir($dir, 0777, true);
        chmod($dir, 0777);

        $result = installer_prepare_directories($base, ['public/cache']);

        $this->assertSame([], $result['failed']);
        $this->assertContains('public/cache', $result['repaired']);
        $this->assertSame(0775, fileperms($dir) & 0777);
        $this->assertSame(0, fileperms($dir) & 0002);
    }

    /**
     * Existing read-only directories are repaired when possible.
     *
     * @return void
     */
    public function testPrepareDirectoriesRepairsReadOnlyDirectory(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('Root ignores directory write bits; mode repair path is not exercised.');
        }

        $base = $this->tempDir . '/app';
        $dir = $base . '/public/log';
        mkdir($dir, 0755, true);
        chmod($dir, 0555);

        $result = installer_prepare_directories($base, ['public/log']);

        $this->assertSame([], $result['failed']);
        $this->assertContains('public/log', $result['repaired']);
        $this->assertSame(0775, fileperms($dir) & 0777);
    }

    /**
     * Application preparation includes the root and installer directories.
     *
     * @return void
     */
    public function testPrepareApplicationPermissionsIncludesRootAndInstaller(): void
    {
        $base = $this->tempDir . '/app';
        mkdir($base, 0755, true);

        $result = installer_prepare_application_permissions($base);

        $this->assertSame([], $result['failed']);
        $this->assertContains('install', $result['created']);
        $okAndRepaired = array_merge($result['created'], $result['ok'], $result['repaired']);
        $this->assertContains('.', $okAndRepaired);
        $this->assertContains('install', $okAndRepaired);
        $this->assertDirectoryExists($base . '/install');
        $this->assertSame(0775, fileperms($base) & 0777, 'application root must be group-writable (0775)');
        $this->assertSame(0775, fileperms($base . '/install') & 0777, 'installer folder must be group-writable (0775)');
    }

    /**
     * Non-runtime directories are normalized to mode 0755, never 0777.
     *
     * @return void
     */
    public function testPrepareDirectoriesNormalizesNonRuntimeDirectoryTo0755(): void
    {
        $base = $this->tempDir . '/app';
        $dir = $base . '/public';
        mkdir($dir, 0777, true);
        // mkdir applies the process umask (0777 becomes 0755 under umask 022,
        // which would leave nothing to repair), so set the mode explicitly.
        chmod($dir, 0777);
        clearstatcache(true, $dir);

        $result = installer_prepare_directories($base, ['public']);

        $this->assertSame([], $result['failed']);
        $this->assertContains('public', $result['repaired']);
        $this->assertSame(0755, fileperms($dir) & 0777);
    }

    /**
     * A path through a regular file fails instead of throwing.
     *
     * @return void
     */
    public function testPrepareDirectoriesReportsFailureThroughRegularFile(): void
    {
        $base = $this->tempDir . '/app';
        mkdir($base, 0755, true);
        file_put_contents($base . '/blocker', 'x');

        $result = installer_prepare_directories($base, ['blocker/child']);

        $this->assertContains('blocker/child', $result['failed']);
    }

    /**
     * A missing base directory reports every requested path as failed.
     *
     * @return void
     */
    public function testPrepareDirectoriesReportsFailureForMissingBase(): void
    {
        $result = installer_prepare_directories($this->tempDir . '/missing', ['public/log']);

        $this->assertSame(['public/log'], $result['failed']);
        $this->assertSame([], $result['created']);
    }

    /**
     * Recursively delete a directory tree, making entries writable first.
     *
     * @param string $path Directory path.
     * @return void
     */
    private function removeTree($path): void
    {
        if (!is_dir($path)) {
            if (is_file($path) || is_link($path)) {
                @unlink($path);
            }
            return;
        }

        @chmod($path, 0775);
        $items = scandir($path);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $child = $path . DIRECTORY_SEPARATOR . $item;
                if (is_dir($child) && !is_link($child)) {
                    $this->removeTree($child);
                } else {
                    @unlink($child);
                }
            }
        }
        @rmdir($path);
    }
}
