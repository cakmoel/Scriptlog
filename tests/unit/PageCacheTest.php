<?php
/**
 * PageCacheTest
 * 
 * Unit tests for Page Cache utility functions.
 */

use PHPUnit\Framework\TestCase;

class PageCacheTest extends TestCase
{
    private $originalServer;
    private $originalCookie;
    private $originalGet;
    private $originalSession;
    private $hadSession;

    protected function setUp(): void
    {
        // Backup globals
        $this->originalServer = $_SERVER;
        $this->originalCookie = $_COOKIE;
        $this->originalGet = $_GET;
        $this->hadSession = isset($_SESSION);
        $this->originalSession = $_SESSION ?? [];

        // Set default server variables for CLI
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTPS']);
    }

    protected function tearDown(): void
    {
        // Restore globals
        $_SERVER = $this->originalServer;
        $_COOKIE = $this->originalCookie;
        $_GET = $this->originalGet;

        if ($this->hadSession) {
            $_SESSION = $this->originalSession;
        } else {
            unset($_SESSION);
        }

        if (function_exists('reset_app_settings_cache')) {
            reset_app_settings_cache();
        }

        // Cleanup any generated test cache files
        if (defined('APP_CACHE_DIR') && is_dir(APP_CACHE_DIR)) {
            $files = glob(APP_CACHE_DIR . '*.html');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function testPageCacheKeyGeneration()
    {
        $_SERVER['REQUEST_URI'] = '/test-page';
        $_SERVER['HTTP_HOST'] = 'localhost';
        
        $key1 = page_cache_key();
        $this->assertNotEmpty($key1);
        $this->assertEquals(32, strlen($key1));

        $_SERVER['HTTPS'] = 'on';
        $key2 = page_cache_key();
        $this->assertNotEquals($key1, $key2, 'HTTPS should generate a different key');
    }

    public function testPageCacheKeyIncludesCacheGeneration()
    {
        $_SERVER['REQUEST_URI'] = '/localized-page';
        $_SERVER['HTTP_HOST'] = 'localhost';
        unset($_SERVER['HTTPS'], $_SESSION['scriptlog_locale'], $_COOKIE['scriptlog_locale']);

        $settings = &app_settings_cache();
        $settings = [];

        $firstGenerationKey = page_cache_key();

        $settings['cache_generation'] = '2';
        $secondGenerationKey = page_cache_key();
        $this->assertNotEquals($firstGenerationKey, $secondGenerationKey, 'Cache generation should generate a different key');

        // Locale-specific responses bypass the full-page cache entirely
        // (page_cache_is_anonymous()), so the locale must not fork the key.
        $_COOKIE['scriptlog_locale'] = 'ar';
        $this->assertSame($secondGenerationKey, page_cache_key(), 'Locale must not fork the page cache key');
        $this->assertFalse(page_cache_is_anonymous(), 'Locale visitors must bypass the page cache');
    }

    public function testPageCachePath()
    {
        $key = 'testkey';
        $path = page_cache_path($key);
        
        $this->assertStringContainsString($key, $path);
        $this->assertStringEndsWith('.html', $path);
        $this->assertStringStartsWith(APP_CACHE_DIR, $path);
    }

    public function testPageCacheExistsExclusions()
    {
        // Mock APP_CACHE constant behavior via a helper if possible, 
        // but here it's defined in common.php as false by default.
        // For testing purposes, we assume we need to check the logic.
        
        if (!defined('APP_CACHE') || APP_CACHE !== true) {
            // Seed the settings memo so app_settings() does not hit the
            // database (the unit suite must run without a database).
            $settings = &app_settings_cache();
            $settings = ($settings !== null) ? $settings : [];

            $this->assertFalse(page_cache_exists(), 'Should return false if APP_CACHE is disabled');
            return;
        }

        // Test POST request
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->assertFalse(page_cache_exists(), 'POST requests should not be cached');
        $_SERVER['REQUEST_METHOD'] = 'GET';

        // Test search request
        $_GET['s'] = 'query';
        $this->assertFalse(page_cache_exists(), 'Search requests (s=) should not be cached');
        unset($_GET['s']);

        $_GET['search'] = 'query';
        $this->assertFalse(page_cache_exists(), 'Search requests (search=) should not be cached');
        unset($_GET['search']);

        // Test logged-in user
        $_COOKIE['scriptlog_auth'] = 'some-token';
        $this->assertFalse(page_cache_exists(), 'Logged-in users should not be served from cache');
        unset($_COOKIE['scriptlog_auth']);
    }

    public function testPageCacheClear()
    {
        if (!is_dir(APP_CACHE_DIR)) {
            mkdir(APP_CACHE_DIR, 0755, true);
        }

        $testFile = APP_CACHE_DIR . 'test_cache_file.html';
        file_put_contents($testFile, 'test content');
        
        $this->assertFileExists($testFile);
        
        page_cache_clear();
        
        $this->assertFileDoesNotExist($testFile);
    }
}
