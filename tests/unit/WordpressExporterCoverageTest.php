<?php
/**
 * WordpressExporterCoverageTest
 *
 * Unit tests for the WordPress WXR exporter (lib/utility/export-wordpress.php).
 * A mocked Db feeds fixture rows through Registry::get('dbc'), and the tests
 * assert on the generated WXR XML and the updated export statistics.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class WordpressExporterCoverageTest extends TestCase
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
     * Build a Db mock returning fixture rows per table.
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
            $rows = array(array(
                'ID' => 1,
                'comment_author_name' => 'Visitor',
                'comment_author_email' => 'v@example.com',
                'comment_author_url' => 'https://v.example.com',
                'comment_author_ip' => '127.0.0.1',
                'comment_date' => '2026-02-05 06:07:08',
                'comment_content' => 'Nice post',
                'comment_status' => 'approved',
                'comment_parent_id' => 0,
                'user_id' => 0,
            ));
        } elseif (strpos($sql, 'tbl_post_topic') !== false) {
            $rows = array(array('ID' => 3, 'topic_title' => 'News', 'topic_slug' => 'news'));
        } elseif (strpos($sql, 'tbl_posts') !== false) {
            $rows = array(
                array(
                    'ID' => 10,
                    'post_title' => 'Hello',
                    'post_slug' => 'hello',
                    'post_content' => '<p>Body</p>',
                    'post_summary' => 'Summary',
                    'post_status' => 'publish',
                    'post_type' => 'post',
                    'post_date' => '2026-02-03 04:05:06',
                    'post_password' => '',
                    'post_tags' => 'php, testing',
                    'comment_status' => 'open',
                    'user_login' => 'editor',
                    'user_fullname' => 'Ed Editor',
                ),
                array(
                    'ID' => 20,
                    'post_title' => 'About',
                    'post_slug' => 'about',
                    'post_content' => 'Page body',
                    'post_summary' => '',
                    'post_status' => 'publish',
                    'post_type' => 'page',
                    'post_date' => '2026-02-02 01:02:03',
                    'post_password' => 'secret',
                    'post_tags' => '',
                    'comment_status' => 'closed',
                    'user_login' => 'editor',
                    'user_fullname' => 'Ed Editor',
                ),
            );
        } elseif (strpos($sql, 'tbl_topics') !== false) {
            $rows = array(array('ID' => 3, 'topic_title' => 'News', 'topic_slug' => 'news'));
        } elseif (strpos($sql, 'tbl_users') !== false) {
            $rows = array(array(
                'ID' => 7,
                'user_login' => 'editor',
                'user_email' => 'editor@example.com',
                'user_fullname' => 'Ed Editor',
            ));
        } else {
            $rows = array();
        }

        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);

        return $statement;
    }

    /**
     * The export produces a WXR document with channel metadata, authors,
     * categories and one item per post or page.
     *
     * @return void
     */
    public function testExportBuildsWxrDocument(): void
    {
        $exporter = new WordPressExporter();
        $stats = array(
            'posts_exported' => 0,
            'pages_exported' => 0,
            'categories_exported' => 0,
            'comments_exported' => 0,
        );

        $xml = $exporter->export($stats);

        $this->assertStringContainsString('<wp:wxr_version>1.2</wp:wxr_version>', $xml);
        $this->assertStringContainsString('<wp:author_login><![CDATA[editor]]></wp:author_login>', $xml);
        $this->assertStringContainsString('<wp:cat_name><![CDATA[News]]></wp:cat_name>', $xml);
        $this->assertSame(2, substr_count($xml, '<item>'));
        $this->assertStringContainsString('wp:post_type>post<', $xml);
        $this->assertStringContainsString('wp:post_type>page<', $xml);
        $this->assertStringContainsString('<wp:tag><![CDATA[php]]></wp:tag>', $xml);
        $this->assertStringContainsString('<wp:comment_approved>1</wp:comment_approved>', $xml);

        $this->assertSame(1, $stats['posts_exported']);
        $this->assertSame(1, $stats['pages_exported']);
        $this->assertSame(1, $stats['categories_exported']);
        $this->assertSame(2, $stats['comments_exported']);

        $this->assertNotFalse(simplexml_load_string($xml));
    }

    /**
     * The site URL falls back to the plain http scheme when HTTPS is unset.
     *
     * @return void
     */
    public function testConstructorUsesHttpWhenHttpsUnset(): void
    {
        $_SERVER['HTTP_HOST'] = 'blog.example.org';
        unset($_SERVER['HTTPS']);

        $property = new ReflectionProperty(WordPressExporter::class, 'siteUrl');
        $property->setAccessible(true);
        $exporter = new WordPressExporter();

        $this->assertSame('http://blog.example.org', $property->getValue($exporter));
    }

    /**
     * The author filter is applied to the authors and posts queries.
     *
     * @return void
     */
    public function testAuthorFilterAddsWhereClause(): void
    {
        $seen = array();
        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturnCallback(function ($sql, $params = array()) use (&$seen) {
            $seen[] = array($sql, $params);

            return $this->makeStatement($sql, $params);
        });
        Registry::set('dbc', $db);

        $exporter = new WordPressExporter();
        $stats = array(
            'posts_exported' => 0,
            'pages_exported' => 0,
            'categories_exported' => 0,
            'comments_exported' => 0,
        );
        $exporter->export($stats, 7);

        $authorSql = '';
        foreach ($seen as $call) {
            if (strpos($call[0], 'tbl_users') !== false && strpos($call[0], 'tbl_posts') === false) {
                $authorSql = $call[0];
            }
        }

        $this->assertStringContainsString('WHERE ID = ?', $authorSql);
    }
}
