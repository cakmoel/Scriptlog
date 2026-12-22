<?php
/**
 * GhostExporterCoverageTest
 *
 * Unit tests for the Ghost export utility (lib/utility/export-ghost.php).
 * The exporter reads through Registry::get('dbc')->dbQuery(), so the tests
 * inject a mocked Db whose queries return fixture rows, then assert on the
 * JSON document produced by GhostExporter::export().
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class GhostExporterCoverageTest extends TestCase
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
     * Build a Db mock whose queries return fixture rows per table.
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
     * Build a PDOStatement mock for one SQL statement.
     *
     * @param string $sql    The SQL text issued by the exporter
     * @param array  $params Bound parameters
     * @return PDOStatement
     */
    private function makeStatement($sql, array $params)
    {
        if (strpos($sql, 'tbl_comments') !== false) {
            $rows = array(array('comment_ID' => 1, 'comment_post_id' => $params[0]));
        } elseif (strpos($sql, 'tbl_posts') !== false) {
            $isPage = in_array('page', $params, true);
            $rows = array(array(
                'ID' => $isPage ? 20 : 10,
                'post_title' => $isPage ? 'About' : 'Hello',
                'post_slug' => $isPage ? 'about' : 'hello',
                'post_content' => '<p>Body</p>',
                'post_status' => 'publish',
                'post_author' => 7,
                'post_date' => '2026-02-03 04:05:06',
                'post_modified' => '2026-02-04 05:06:07',
                'post_summary' => 'Summary',
            ));
        } elseif (strpos($sql, 'tbl_topics') !== false) {
            $rows = array(array('ID' => 3, 'topic_title' => 'News', 'topic_slug' => 'news'));
        } elseif (strpos($sql, 'tbl_users') !== false) {
            $rows = array(array(
                'ID' => 7,
                'user_login' => 'editor',
                'user_email' => 'editor@example.com',
                'user_fullname' => 'Ed Editor',
                'user_url' => 'https://example.com',
                'user_registered' => '2026-01-02 03:04:05',
                'user_level' => 'editor',
            ));
        } else {
            $rows = array();
        }

        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);

        return $statement;
    }

    /**
     * The export document has the Ghost meta/data shape with users, tags,
     * posts and pages populated from the database rows.
     *
     * @return void
     */
    public function testExportBuildsGhostDocument(): void
    {
        $exporter = new GhostExporter();
        $stats = array('posts_exported' => 0, 'pages_exported' => 0);

        $json = $exporter->export($stats);
        $doc = json_decode($json, true);

        $this->assertIsArray($doc);
        $this->assertSame('0.3.1', $doc['meta']['version']);
        $this->assertArrayHasKey('exported_on', $doc['meta']);

        $this->assertCount(1, $doc['data']['users']);
        $this->assertSame('editor', $doc['data']['users'][0]['slug']);
        $this->assertSame('Editor', $doc['data']['users'][0]['role']);

        $this->assertCount(1, $doc['data']['tags']);
        $this->assertSame('News', $doc['data']['tags'][0]['name']);

        $this->assertCount(1, $doc['data']['posts']);
        $this->assertSame('Hello', $doc['data']['posts'][0]['title']);
        $this->assertSame('published', $doc['data']['posts'][0]['status']);
        $this->assertNotNull($doc['data']['posts'][0]['published_at']);

        $this->assertCount(1, $doc['data']['pages']);
        $this->assertSame('About', $doc['data']['pages'][0]['title']);
        $this->assertSame(1, $doc['data']['pages'][0]['page']);

        $this->assertSame(1, $stats['posts_exported']);
        $this->assertSame(1, $stats['pages_exported']);
        $this->assertSame(1, $stats['tags_exported']);
    }

    /**
     * Generated UUIDs follow the 8-4-4-4-12 hex layout.
     *
     * @return void
     */
    public function testExportGeneratesUuidForPosts(): void
    {
        $exporter = new GhostExporter();
        $stats = array('posts_exported' => 0, 'pages_exported' => 0);

        $doc = json_decode($exporter->export($stats), true);

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $doc['data']['posts'][0]['uuid']
        );
    }

    /**
     * The author filter adds a WHERE clause for users and posts.
     *
     * @return void
     */
    public function testExportWithAuthorIdFiltersQueries(): void
    {
        $seen = array();
        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturnCallback(function ($sql, $params = array()) use (&$seen) {
            $seen[] = array($sql, $params);

            return $this->makeStatement($sql, $params);
        });
        Registry::set('dbc', $db);

        $exporter = new GhostExporter();
        $stats = array('posts_exported' => 0, 'pages_exported' => 0);
        $exporter->export($stats, 7);

        $userQuery = '';
        foreach ($seen as $call) {
            if (strpos($call[0], 'tbl_users') !== false
                && strpos($call[0], 'tbl_posts') === false) {
                $userQuery = $call[0];
                $this->assertSame(array(7), $call[1]);
            }
        }

        $this->assertStringContainsString('WHERE ID = ?', $userQuery);
    }

    /**
     * The site URL is derived from the request host and HTTPS flag.
     *
     * @return void
     */
    public function testConstructorDerivesSiteUrlFromServer(): void
    {
        $_SERVER['HTTP_HOST'] = 'blog.example.org';
        $_SERVER['HTTPS'] = 'on';

        $property = new ReflectionProperty(GhostExporter::class, 'siteUrl');
        $property->setAccessible(true);
        $exporter = new GhostExporter();

        $this->assertSame('https://blog.example.org', $property->getValue($exporter));
    }

    /**
     * A draft post maps to the Ghost draft status.
     *
     * @return void
     */
    public function testDraftPostMapsToDraftStatus(): void
    {
        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturnCallback(function ($sql, $params = array()) {
            $statement = $this->makeStatement($sql, $params);
            if (strpos($sql, 'tbl_posts') !== false && in_array('page', $params, true) === false) {
                $statement = $this->createMock(PDOStatement::class);
                $statement->method('fetchAll')->willReturn(array(array(
                    'ID' => 11,
                    'post_title' => 'Draft',
                    'post_slug' => 'draft',
                    'post_content' => 'x',
                    'post_status' => 'draft',
                    'post_author' => 7,
                    'post_date' => '2026-02-03 04:05:06',
                    'post_modified' => null,
                    'post_summary' => '',
                )));
            }

            return $statement;
        });
        Registry::set('dbc', $db);

        $exporter = new GhostExporter();
        $stats = array('posts_exported' => 0, 'pages_exported' => 0);
        $doc = json_decode($exporter->export($stats), true);

        $this->assertSame('draft', $doc['data']['posts'][0]['status']);
        $this->assertNull($doc['data']['posts'][0]['published_at']);
    }
}
