<?php
/**
 * ThemeMetaTest
 *
 * Unit tests for lib/utility/theme-meta.php: metatag_by_path() for every
 * RequestPath branch, metatag_by_query() for the query-string branches and
 * theme_meta() memoization. Settings are served by a mocked Db so no real
 * database is touched.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\HandleRequest;

class ThemeMetaTest extends TestCase
{
    /**
     * Previous Registry connection.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Snapshot of $_SERVER.
     *
     * @var array
     */
    private $serverSnapshot;

    /**
     * Install fixture settings and an empty front-service database.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $this->serverSnapshot = $_SERVER;

        $this->installEnvironment();
    }

    /**
     * Restore the connection and superglobals, and drop all memoized state.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        $_SERVER = $this->serverSnapshot;

        reset_app_settings_cache();
        reset_app_info_cache();
        reset_theme_meta_cache();
        $this->resetQueryStringCache();
    }

    /**
     * Serve fixture settings through Db::dbSelect and empty result sets for
     * every front-service query.
     *
     * @param string $permalinkSetting JSON stored in permalink_setting
     * @return void
     */
    private function installEnvironment($permalinkSetting = '{"rewrite":"yes"}')
    {
        $settings = array(
            'site_name' => 'Test Site',
            'site_tagline' => 'Tagline',
            'site_description' => 'A test site',
            'site_keywords' => 'test, php',
            'site_email' => 'site@example.com',
            'app_url' => 'https://example.com',
            'permalink_setting' => $permalinkSetting,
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
        $db->method('dbQuery')->willReturn($this->emptyStatement());

        Registry::set('dbc', $db);

        reset_app_settings_cache();
        reset_app_info_cache();
        reset_theme_meta_cache();
        $this->resetQueryStringCache();
    }

    /**
     * A statement that returns no rows.
     *
     * @return PDOStatement
     */
    private function emptyStatement()
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn(array());

        return $statement;
    }

    /**
     * Reset HandleRequest's private query-string memo.
     *
     * @return void
     */
    private function resetQueryStringCache()
    {
        $reflection = new ReflectionClass(HandleRequest::class);
        $reflection->setStaticPropertyValue('queryStringParsed', null);
    }

    /**
     * Build a RequestPath for a URI.
     *
     * @param string $uri Request URI
     * @return RequestPath
     */
    private function requestPath($uri)
    {
        $_SERVER['REQUEST_URI'] = $uri;

        return new RequestPath();
    }

    /**
     * Run a callable with warnings suppressed so the CLI-only
     * http_response_code() warning does not mask the real exception.
     *
     * @param callable $fn Callable
     * @return mixed
     */
    private function withoutWarnings(callable $fn)
    {
        set_error_handler(static function () {
            return true;
        });

        try {
            return $fn();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * A non-RequestPath argument yields empty metadata.
     *
     * @return void
     */
    public function testMetatagByPathRejectsNonRequestPath(): void
    {
        $result = metatag_by_path('img.jpg', 'thumb.jpg', 'not-an-object');

        $this->assertSame(array('site_schema' => '', 'site_meta_tags' => ''), $result);
    }

    /**
     * Blog, tag, archive and unknown paths all produce schema and meta tags.
     *
     * @return void
     */
    public function testMetatagByPathBranches(): void
    {
        foreach (array('/blog', '/tag/php', '/archive/03/2026', '/unknown-section') as $uri) {
            $result = metatag_by_path('img.jpg', 'thumb.jpg', $this->requestPath($uri));

            $this->assertArrayHasKey('site_schema', $result);
            $this->assertArrayHasKey('site_meta_tags', $result);
            $this->assertNotSame('', $result['site_schema'], $uri);
            $this->assertNotSame('', $result['site_meta_tags'], $uri);
        }
    }

    /**
     * Missing post, page and category rows take the not-found branches.
     *
     * @return void
     */
    public function testMetatagByPathNotFoundBranches(): void
    {
        foreach (array('/post/99/missing', '/page/missing', '/category/missing') as $uri) {
            $result = metatag_by_path('img.jpg', 'thumb.jpg', $this->requestPath($uri));

            $this->assertNotSame('', $result['site_schema'], $uri);
            $this->assertNotSame('', $result['site_meta_tags'], $uri);
        }
    }

    /**
     * Query-string branches with a value render metadata; the blog and default
     * keys do not need a value.
     *
     * @return void
     */
    public function testMetatagByQueryBranches(): void
    {
        $cases = array(
            'p' => array('99', 'p=99'),
            'pg' => array('99', 'pg=99'),
            'cat' => array('99', 'cat=99'),
            'a' => array('032026', 'a=032026'),
            'tag' => array('php', 'tag=php'),
            'blog' => array('', ''),
            'unknown' => array('x', ''),
        );

        foreach ($cases as $key => $pair) {
            $_SERVER['QUERY_STRING'] = $pair[1];
            $this->resetQueryStringCache();

            $result = metatag_by_query($key, $pair[0], 'img.jpg', 'thumb.jpg');

            $this->assertArrayHasKey('site_schema', $result, $key);
            $this->assertArrayHasKey('site_meta_tags', $result, $key);
        }
    }

    /**
     * Value-requiring query branches throw when the value is missing.
     *
     * @return void
     */
    public function testMetatagByQueryRequiresValue(): void
    {
        foreach (array('p', 'pg', 'cat', 'a', 'tag') as $key) {
            try {
                $this->withoutWarnings(function () use ($key) {
                    metatag_by_query($key, '', 'img.jpg', 'thumb.jpg');
                });
                $this->fail('Expected InvalidArgumentException for key ' . $key);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('Argument passed must be', $e->getMessage());
            }
        }
    }

    /**
     * theme_meta() computes once per request and supports a reset.
     *
     * @return void
     */
    public function testThemeMetaMemoization(): void
    {
        $_SERVER['REQUEST_URI'] = '/blog';

        reset_theme_meta_cache();
        $holder = &theme_meta_cache_holder();
        $this->assertNull($holder, 'The cache holder is empty before the first computation');

        $first = theme_meta();
        $second = theme_meta();

        $this->assertSame($first, $second);

        $holder = &theme_meta_cache_holder();
        $this->assertNotNull($holder);

        reset_theme_meta_cache();
        $holder = &theme_meta_cache_holder();
        $this->assertNull($holder);
    }

    /**
     * theme_meta() falls back to the query-string path when permalinks are
     * disabled.
     *
     * @return void
     */
    public function testThemeMetaQueryStringBranch(): void
    {
        $this->installEnvironment('{"rewrite":"no"}');
        $_SERVER['QUERY_STRING'] = 'p=99';
        $this->resetQueryStringCache();

        $result = theme_meta();

        $this->assertArrayHasKey('site_schema', $result);
        $this->assertArrayHasKey('site_meta_tags', $result);
    }
}
