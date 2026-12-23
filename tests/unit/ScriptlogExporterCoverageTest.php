<?php
/**
 * ScriptlogExporterCoverageTest
 *
 * Unit tests for the native Scriptlog export utility
 * (lib/utility/export-scriptlog.php). The exporter reads through
 * Registry::get('dbc')->dbQuery(), so each test injects a mocked Db with
 * fixture rows and asserts on the JSON document it produces.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class ScriptlogExporterCoverageTest extends TestCase
{
    /**
     * Previous Registry connection, restored after each test.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Snapshot of $_SERVER, restored after each test.
     *
     * @var array
     */
    private $serverSnapshot;

    /**
     * Install the mocked database connection.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->serverSnapshot = $_SERVER;
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        Registry::set('dbc', $this->makeDb());
    }

    /**
     * Restore the Registry connection and superglobals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        $_SERVER = $this->serverSnapshot;
    }

    /**
     * Build a Db mock returning fixture statements.
     *
     * @return Db
     */
    private function makeDb()
    {
        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturnCallback(function ($sql, $params = array()) {
            return $this->makeStatement($sql, $params);
        });

        return $db;
    }

    /**
     * Fixture rows per queried table.
     *
     * @param string $sql    SQL text
     * @param array  $params Bound parameters
     * @return PDOStatement
     */
    private function makeStatement($sql, array $params)
    {
        if (strpos($sql, 'tbl_users') !== false) {
            $rows = array(array(
                'ID' => 7,
                'user_login' => 'editor',
                'user_email' => 'editor@example.com',
                'user_level' => 'editor',
                'user_fullname' => 'Ed Editor',
                'user_url' => 'https://example.com',
                'user_registered' => '2026-01-02 03:04:05',
                'user_signin_count' => 3,
                'user_pass' => 'secret-hash',
                'user_activation_key' => 'activation',
                'user_session' => 'session',
                'user_banned' => '0',
                'user_locked_until' => null,
            ));
        } elseif (strpos($sql, 'tbl_posts') !== false) {
            $isPage = in_array('page', $params, true);
            $rows = array(array(
                'ID' => $isPage ? 20 : 10,
                'post_title' => $isPage ? 'About' : 'Hello',
                'post_status' => 'publish',
            ));
        } elseif (strpos($sql, 'tbl_topics') !== false) {
            $rows = array(array('ID' => 3, 'topic_title' => 'News',
                'topic_slug' => 'news', 'topic_status' => 'Y'));
        } elseif (strpos($sql, 'tbl_comments') !== false) {
            $rows = array(array('ID' => 5, 'comment_post_id' => 10,
                'comment_status' => 'approved', 'post_title' => 'Hello'));
        } elseif (strpos($sql, 'tbl_menu') !== false) {
            $rows = array(array('ID' => 2, 'menu_label' => 'Home', 'menu_sort' => 1));
        } elseif (strpos($sql, 'tbl_post_topic') !== false) {
            $rows = array(array('post_id' => 10, 'topic_id' => 3));
        } elseif (strpos($sql, 'tbl_settings') !== false) {
            $rows = array(
                array('setting_name' => 'app_title', 'setting_value' => 'Scriptlog'),
                array('setting_name' => 'permalinks', 'setting_value' => 'yes'),
            );
        } else {
            $rows = array();
        }

        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);

        return $statement;
    }

    /**
     * The native document contains every section and the stats counters.
     *
     * @return void
     */
    public function testExportBuildsNativeDocument(): void
    {
        $exporter = new ScriptlogExporter();
        $stats = array('posts_exported' => 0, 'pages_exported' => 0,
            'categories_exported' => 0, 'comments_exported' => 0);

        $json = $exporter->export($stats);
        $doc = json_decode($json, true);

        $this->assertIsArray($doc);
        $this->assertSame('scriptlog-native', $doc['_meta']['format']);
        $this->assertSame('1.0', $doc['_meta']['version']);
        $this->assertArrayHasKey('exported_at', $doc['_meta']);
        $this->assertArrayHasKey('site', $doc);

        // Password material must never be exported.
        $this->assertSame('', $doc['users'][0]['user_pass']);
        $this->assertArrayNotHasKey('user_banned', $doc['users'][0]);
        $this->assertArrayNotHasKey('user_activation_key', $doc['users'][0]);
        $this->assertArrayNotHasKey('user_session', $doc['users'][0]);

        $this->assertCount(1, $doc['topics']);
        $this->assertCount(1, $doc['posts']);
        $this->assertCount(1, $doc['pages']);
        $this->assertCount(1, $doc['comments']);
        $this->assertCount(1, $doc['menus']);
        $this->assertSame(array('post_id' => 10, 'topic_id' => 3), $doc['_post_topic'][0]);

        // Settings become a name => value map.
        $this->assertSame('Scriptlog', $doc['settings']['app_title']);
        $this->assertSame('yes', $doc['settings']['permalinks']);

        $this->assertSame(1, $stats['posts_exported']);
        $this->assertSame(1, $stats['pages_exported']);
        $this->assertSame(1, $stats['categories_exported']);
        $this->assertSame(1, $stats['comments_exported']);
    }

    /**
     * The author filter is bound for users, posts and pages.
     *
     * @return void
     */
    public function testAuthorFilterIsBoundToUserPostAndPageQueries(): void
    {
        $seen = array();
        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturnCallback(function ($sql, $params = array()) use (&$seen) {
            $seen[] = array($sql, $params);

            return $this->makeStatement($sql, $params);
        });
        Registry::set('dbc', $db);

        $stats = array('posts_exported' => 0, 'pages_exported' => 0,
            'categories_exported' => 0, 'comments_exported' => 0);
        (new ScriptlogExporter())->export($stats, 7);

        $usersCall = null;
        $postsCall = null;
        $pagesCall = null;
        foreach ($seen as $call) {
            // The comments query also joins tbl_posts; only the exporter's own
            // content queries start with "FROM tbl_posts p".
            if (strpos($call[0], 'FROM tbl_posts p') !== false) {
                if (in_array('blog', $call[1], true)) {
                    $postsCall = $call;
                } elseif (in_array('page', $call[1], true)) {
                    $pagesCall = $call;
                }
            } elseif (strpos($call[0], 'tbl_users') !== false) {
                $usersCall = $call;
            }
        }

        $this->assertNotNull($usersCall);
        $this->assertNotNull($postsCall);
        $this->assertNotNull($pagesCall);

        $this->assertStringContainsString('WHERE ID = ?', $usersCall[0]);
        $this->assertSame(array(7), $usersCall[1]);

        $this->assertStringContainsString('post_author = ?', $postsCall[0]);
        $this->assertSame(7, $postsCall[1][0]);
        $this->assertStringContainsString('post_author = ?', $pagesCall[0]);
        $this->assertSame(7, $pagesCall[1][0]);
    }

    /**
     * The constructor derives the site URL from the request host.
     *
     * @return void
     */
    public function testConstructorDerivesSiteUrl(): void
    {
        $_SERVER['HTTP_HOST'] = 'blog.example.org';
        $_SERVER['HTTPS'] = 'on';

        $property = new ReflectionProperty(ScriptlogExporter::class, 'siteUrl');
        $property->setAccessible(true);
        $exporter = new ScriptlogExporter();

        $this->assertSame('https://blog.example.org', $property->getValue($exporter));
    }

    /**
     * Without a host the constructor falls back to the example URL.
     *
     * @return void
     */
    public function testConstructorFallsBackWithoutHost(): void
    {
        unset($_SERVER['HTTP_HOST']);

        $property = new ReflectionProperty(ScriptlogExporter::class, 'siteUrl');
        $property->setAccessible(true);
        $exporter = new ScriptlogExporter();

        $this->assertSame('http://example.com', $property->getValue($exporter));
    }
}
