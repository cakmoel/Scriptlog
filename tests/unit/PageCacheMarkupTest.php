<?php
/**
 * PageCacheMarkupTest
 *
 * Unit tests for the dynamic-markup refresh and visitor classification in
 * lib/utility/page-cache.php, complementing PageCacheTest (key, path, exists
 * exclusions and clear).
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class PageCacheMarkupTest extends TestCase
{
    /**
     * Previous Registry connection.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Snapshot of superglobals.
     *
     * @var array
     */
    private $serverSnapshot;

    /**
     * @var array
     */
    private $cookieSnapshot;

    /**
     * @var array
     */
    private $getSnapshot;

    /**
     * Cache files created by the tests.
     *
     * @var array
     */
    private $cacheFiles = array();

    /**
     * Install fixture settings.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $this->serverSnapshot = $_SERVER;
        $this->cookieSnapshot = $_COOKIE;
        $this->getSnapshot = $_GET;

        $settings = array(
            'cache_enabled' => '1',
            'cache_lifetime' => '120',
            'cache_generation' => '7',
        );

        $db = $this->createMock(Db::class);
        $db->method('dbSelect')->willReturnCallback(function ($sql) use ($settings) {
            if (strpos($sql, 'tbl_settings') === false) {
                return array();
            }

            $rows = array();
            foreach ($settings as $name => $value) {
                $rows[] = array('setting_name' => $name, 'setting_value' => $value);
            }

            return $rows;
        });

        Registry::set('dbc', $db);
        reset_app_settings_cache();
        reset_app_info_cache();
    }

    /**
     * Restore superglobals, settings cache and created cache files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        $_SERVER = $this->serverSnapshot;
        $_COOKIE = $this->cookieSnapshot;
        $_GET = $this->getSnapshot;
        reset_app_settings_cache();
        reset_app_info_cache();

        foreach ($this->cacheFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * The cache key includes protocol, host, URI and generation; the path is
     * inside the cache directory.
     *
     * @return void
     */
    public function testKeyAndPath(): void
    {
        $_SERVER['REQUEST_URI'] = '/post/1/hello?x=1';
        $_SERVER['HTTP_HOST'] = 'example.org';
        $_SERVER['HTTPS'] = 'on';

        $this->assertSame('7', page_cache_generation());

        $key = page_cache_key();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);
        $this->assertSame(APP_CACHE_DIR . $key . '.html', page_cache_path($key));

        $_SERVER['HTTPS'] = 'off';
        $this->assertNotSame($key, page_cache_key());
    }

    /**
     * Settings drive the enabled flag and the TTL.
     *
     * @return void
     */
    public function testEnabledAndTtlFromSettings(): void
    {
        $this->assertTrue(page_cache_is_enabled());
        $this->assertSame(120, page_cache_ttl());
    }

    /**
     * Cookie state, search parameters and HTMX headers classify the request.
     *
     * @return void
     */
    public function testVisitorClassification(): void
    {
        $_COOKIE = array();
        $_GET = array();
        unset($_SERVER['HTTP_HX_REQUEST']);
        $_SERVER['REQUEST_URI'] = '/';

        $this->assertTrue(page_cache_is_anonymous());
        $this->assertFalse(page_cache_is_search_request());
        $this->assertFalse(page_cache_is_htmx_request());

        foreach (array('scriptlog_auth', 'scriptlog_validator', 'scriptlog_selector', 'scriptlog_locale') as $cookie) {
            $_COOKIE = array($cookie => 'value');
            $this->assertFalse(page_cache_is_anonymous(), $cookie);
        }

        $_COOKIE = array();
        foreach (array('search', 's', 'q') as $parameter) {
            $_GET = array($parameter => 'term');
            $this->assertTrue(page_cache_is_search_request(), $parameter);
        }

        $_GET = array();
        $_SERVER['REQUEST_URI'] = '/search/';
        $this->assertTrue(page_cache_is_search_request());

        $_SERVER['HTTP_HX_REQUEST'] = 'true';
        $this->assertTrue(page_cache_is_htmx_request());
    }

    /**
     * A fresh cache file for the current request exists; an expired one does
     * not.
     *
     * @return void
     */
    public function testExistsRespectsTtl(): void
    {
        $_COOKIE = array();
        $_GET = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/cached-page';
        unset($_SERVER['HTTP_HX_REQUEST']);

        $path = page_cache_path(page_cache_key());
        $this->cacheFiles[] = $path;
        file_put_contents($path, '<html>cached</html>');

        $this->assertTrue(page_cache_exists());

        touch($path, time() - 121);
        clearstatcache(true, $path);

        $this->assertFalse(page_cache_exists());
    }

    /**
     * Dynamic markup is refreshed: nonces when defined, and the comment-form
     * CSRF token through the injected provider.
     *
     * @return void
     */
    public function testRefreshDynamicMarkup(): void
    {
        $html = '<script nonce="old-nonce">x</script>'
            . '<input type="hidden" name="csrf" value="old-token">'
            . '<input type="text" name="other" value="keep">';

        $refreshed = page_cache_refresh_dynamic_markup($html, static function ($formKey) {
            return 'fresh-token';
        });

        $this->assertStringContainsString('name="csrf" value="fresh-token"', $refreshed);
        $this->assertStringContainsString('name="other" value="keep"', $refreshed);

        if (defined('CSP_NONCE') && CSP_NONCE !== '') {
            $this->assertStringContainsString('nonce="' . CSP_NONCE . '"', $refreshed);
            $this->assertStringNotContainsString('old-nonce', $refreshed);
        }

        // An empty token leaves the tag untouched.
        $unchanged = page_cache_refresh_dynamic_markup(
            '<input name="csrf" value="old-token">',
            static function ($formKey) {
                return '';
            }
        );
        $this->assertStringContainsString('value="old-token"', $unchanged);

        // Non-string and empty input are handled without notices.
        $this->assertSame('', page_cache_refresh_dynamic_markup(''));
        $this->assertSame('', page_cache_refresh_dynamic_markup(array('not a string')));
        $this->assertSame('<p>no dynamic markup</p>', page_cache_refresh_dynamic_markup('<p>no dynamic markup</p>'));
    }
}
