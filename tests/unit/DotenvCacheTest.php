<?php
/**
 * DotenvCacheTest
 *
 * S1: the `.env` cache serves values without re-running the loader, and a
 * touched `.env` (newer file date) forces a reload. Stale settings are the
 * risk, so the mtime reload contract is asserted directly.
 */

use PHPUnit\Framework\TestCase;

class DotenvCacheTest extends TestCase
{
    /** @var string */
    private $tmpDir;

    /** @var array */
    private $savedEnv;

    /** @var array */
    private $savedServer;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dotenv_cache_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);

        $this->savedEnv = $_ENV;
        $this->savedServer = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->savedEnv;
        $_SERVER = $this->savedServer;

        foreach (glob($this->tmpDir . DIRECTORY_SEPARATOR . '*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        @rmdir($this->tmpDir);
    }

    public function testColdLoadRunsLoaderAndWritesCache()
    {
        $envFile = $this->tmpDir . DIRECTORY_SEPARATOR . '.env';
        $cacheFile = $this->tmpDir . DIRECTORY_SEPARATOR . 'env.cache.php';
        file_put_contents($envFile, "DOTENV_CACHE_TEST_KEY=first\n");

        unset($_ENV['DOTENV_CACHE_TEST_KEY'], $_SERVER['DOTENV_CACHE_TEST_KEY']);

        dotenv_cache_load($envFile, $cacheFile, function () {
            $_ENV['DOTENV_CACHE_TEST_KEY'] = 'first';
        });

        $this->assertSame('first', $_ENV['DOTENV_CACHE_TEST_KEY']);
        $this->assertFileExists($cacheFile);
    }

    public function testWarmLoadSkipsLoader()
    {
        $envFile = $this->tmpDir . DIRECTORY_SEPARATOR . '.env';
        $cacheFile = $this->tmpDir . DIRECTORY_SEPARATOR . 'env.cache.php';
        file_put_contents($envFile, "DOTENV_CACHE_TEST_KEY=first\n");

        unset($_ENV['DOTENV_CACHE_TEST_KEY'], $_SERVER['DOTENV_CACHE_TEST_KEY']);
        dotenv_cache_load($envFile, $cacheFile, function () {
            $_ENV['DOTENV_CACHE_TEST_KEY'] = 'first';
        });

        unset($_ENV['DOTENV_CACHE_TEST_KEY'], $_SERVER['DOTENV_CACHE_TEST_KEY']);
        $loaderRan = false;
        dotenv_cache_load($envFile, $cacheFile, function () use (&$loaderRan) {
            $loaderRan = true;
        });

        $this->assertFalse($loaderRan);
        $this->assertSame('first', $_ENV['DOTENV_CACHE_TEST_KEY']);
    }

    public function testTouchedEnvForcesReload()
    {
        $envFile = $this->tmpDir . DIRECTORY_SEPARATOR . '.env';
        $cacheFile = $this->tmpDir . DIRECTORY_SEPARATOR . 'env.cache.php';
        file_put_contents($envFile, "DOTENV_CACHE_TEST_KEY=first\n");

        unset($_ENV['DOTENV_CACHE_TEST_KEY'], $_SERVER['DOTENV_CACHE_TEST_KEY']);
        dotenv_cache_load($envFile, $cacheFile, function () {
            $_ENV['DOTENV_CACHE_TEST_KEY'] = 'first';
        });

        // Simulate editing .env after the cache was written.
        sleep(1);
        touch($envFile, time() + 5);
        clearstatcache();

        unset($_ENV['DOTENV_CACHE_TEST_KEY'], $_SERVER['DOTENV_CACHE_TEST_KEY']);
        dotenv_cache_load($envFile, $cacheFile, function () {
            $_ENV['DOTENV_CACHE_TEST_KEY'] = 'second';
        });

        $this->assertSame('second', $_ENV['DOTENV_CACHE_TEST_KEY']);
    }

    public function testWarmLoadNeverOverridesExistingEnv()
    {
        $envFile = $this->tmpDir . DIRECTORY_SEPARATOR . '.env';
        $cacheFile = $this->tmpDir . DIRECTORY_SEPARATOR . 'env.cache.php';
        file_put_contents($envFile, "DOTENV_CACHE_TEST_KEY=first\n");

        unset($_ENV['DOTENV_CACHE_TEST_KEY'], $_SERVER['DOTENV_CACHE_TEST_KEY']);
        dotenv_cache_load($envFile, $cacheFile, function () {
            $_ENV['DOTENV_CACHE_TEST_KEY'] = 'first';
        });

        // A real server environment variable wins (immutable semantics).
        $_ENV['DOTENV_CACHE_TEST_KEY'] = 'server-wins';
        dotenv_cache_load($envFile, $cacheFile, function () {
            $this->fail('Loader must not run on a warm cache.');
        });

        $this->assertSame('server-wins', $_ENV['DOTENV_CACHE_TEST_KEY']);
    }
}
