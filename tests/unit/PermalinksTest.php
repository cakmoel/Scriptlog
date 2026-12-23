<?php
/**
 * PermalinksTest
 *
 * Unit tests for lib/utility/permalinks.php: rewrite detection, query-string
 * URL building for every request key, and request-path URL building for post,
 * page, category, archive and fallback paths. Settings and content queries are
 * served by a mocked Db.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\HandleRequest;

class PermalinksTest extends TestCase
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
     * Install fixture settings.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $this->serverSnapshot = $_SERVER;

        $this->installEnvironment('{"rewrite":"yes"}');
    }

    /**
     * Restore state and caches.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        $_SERVER = $this->serverSnapshot;

        unset($_SESSION['month_archive'], $_SESSION['year_archive']);
        reset_app_settings_cache();
        reset_app_info_cache();
        $this->resetQueryStringCache();
    }

    /**
     * Serve settings through dbSelect and empty content through dbQuery.
     *
     * @param string $permalinkSetting JSON value
     * @return void
     */
    private function installEnvironment($permalinkSetting)
    {
        $settings = array(
            'site_name' => 'Test Site',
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
        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn(array());
        $db->method('dbQuery')->willReturn($statement);

        Registry::set('dbc', $db);

        reset_app_settings_cache();
        reset_app_info_cache();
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
     * Rewrite detection reads the JSON permalink setting and tolerates
     * malformed or missing values.
     *
     * @return void
     */
    public function testIsPermalinkEnabled(): void
    {
        $this->assertSame('yes', is_permalink_enabled());

        $this->installEnvironment('{"rewrite":"no"}');
        $this->assertSame('no', is_permalink_enabled());

        $this->installEnvironment('not-json');
        $this->assertSame('no', is_permalink_enabled());
    }

    /**
     * permalinks() dispatches on the rewrite setting.
     *
     * @return void
     */
    public function testPermalinksDispatchesOnSetting(): void
    {
        // Mirror permalinks(): when config.php is absent (as in CI) the
        // commented-out sample config returns a non-array, so the URL is "".
        $config = read_config(invoke_config());
        $appUrl = is_array($config) && isset($config['app']['url']) ? $config['app']['url'] : '';

        $_SERVER['REQUEST_URI'] = '/post/5/hello';
        $path = permalinks(5);
        $this->assertArrayHasKey('post', $path);
        $this->assertStringContainsString($appUrl . '/post/', $path['post']);

        $this->installEnvironment('{"rewrite":"no"}');
        $_SERVER['QUERY_STRING'] = 'unknown=1';
        $this->resetQueryStringCache();

        $query = permalinks(5);
        $this->assertSame($appUrl . '/?p=5', $query['post']);
        $this->assertSame($appUrl . '/?pg=5', $query['page']);
        $this->assertSame($appUrl . '/?cat=5', $query['cat']);
        $this->assertSame($appUrl . '/?a=5', $query['archive']);
    }

    /**
     * Query-string keys build the matching canonical URL; the value must
     * equal the id for the resolved branch to run.
     *
     * @return void
     */
    public function testListenQueryStringBranches(): void
    {
        $appUrl = 'https://example.com';

        foreach (array('p', 'pg', 'cat', 'a', 'blog', 'other') as $key) {
            $_SERVER['QUERY_STRING'] = $key . '=032026';
            $this->resetQueryStringCache();

            $result = listen_query_string('032026', $appUrl);

            $this->assertArrayHasKey('post', $result, $key);
            $this->assertArrayHasKey('page', $result, $key);
            $this->assertArrayHasKey('cat', $result, $key);
            $this->assertArrayHasKey('archive', $result, $key);
        }

        // A mismatched id leaves the plain query-string URLs untouched.
        $_SERVER['QUERY_STRING'] = 'p=99';
        $this->resetQueryStringCache();
        $mismatch = listen_query_string(5, $appUrl);
        $this->assertSame($appUrl . '/?p=5', $mismatch['post']);
    }

    /**
     * Request-path keys build slug-based URLs; unknown paths fall back to
     * the id-based URLs.
     *
     * @return void
     */
    public function testListenRequestPathBranches(): void
    {
        $appUrl = 'https://example.com';
        $cases = array(
            array('/post/5/hello', '5', 'post'),
            array('/page/about', 'about', 'page'),
            array('/category/news', 'news', 'cat'),
            array('/archive/03/2026', '032026', 'archive'),
            array('/unmatched', '7', 'post'),
        );

        foreach ($cases as $case) {
            $_SERVER['REQUEST_URI'] = $case[0];

            $result = listen_request_path($case[1], $appUrl);

            $this->assertArrayHasKey($case[2], $result, $case[0]);
            $this->assertStringContainsString($appUrl, $result[$case[2]], $case[0]);
        }

        $_SERVER['REQUEST_URI'] = '/archive/03/2026';
        $archive = listen_request_path('032026', $appUrl);
        $this->assertSame($appUrl . '/archive/03/2026', $archive['archive']);
    }
}
