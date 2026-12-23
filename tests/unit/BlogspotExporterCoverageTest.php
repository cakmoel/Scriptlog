<?php
/**
 * BlogspotExporterCoverageTest
 *
 * Unit tests for the Blogspot/Blogger export utility
 * (lib/utility/export-blogspot.php). The exporter reads through
 * Registry::get('dbc')->dbQuery(), so each test injects a mocked Db whose
 * queries return fixture rows, then asserts on the Atom XML document.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class BlogspotExporterCoverageTest extends TestCase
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
     * Install the default mocked database connection.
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
        if (strpos($sql, 'tbl_comments') !== false) {
            $rows = array(array(
                'comment_content' => 'Nice post',
                'comment_author_name' => 'Reader',
                'comment_date' => '2026-02-05 06:07:08',
            ));
        } elseif (strpos($sql, 'tbl_posts') !== false) {
            $rows = array(array(
                'ID' => 10,
                'post_title' => 'Hello & <World>',
                'post_slug' => 'hello-world',
                'post_content' => '<p>Body</p>',
                'post_status' => 'publish',
                'post_type' => 'post',
                'post_tags' => 'php, testing,',
                'post_author' => 7,
                'post_date' => '2026-02-03 04:05:06',
                'post_modified' => '2026-02-04 05:06:07',
                'user_login' => 'editor',
                'user_fullname' => 'Ed Editor',
                'user_email' => 'editor@example.com',
            ));
        } elseif (strpos($sql, 'tbl_topics') !== false) {
            $rows = array(array('ID' => 3, 'topic_title' => 'News', 'topic_slug' => 'news'));
        } else {
            $rows = array();
        }

        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn($rows);

        return $statement;
    }

    /**
     * The feed carries the Atom/Blogger envelope and one entry per post with
     * escaped title, CDATA content and author details.
     *
     * @return void
     */
    public function testExportBuildsBloggerFeed(): void
    {
        $exporter = new BlogspotExporter();
        $stats = array('posts_exported' => 0, 'pages_exported' => 0,
            'categories_exported' => 0, 'comments_exported' => 0);

        $xml = $exporter->export($stats);

        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        $this->assertStringContainsString('xmlns:blogger="http://schemas.google.com/blogger/2008"', $xml);
        $this->assertStringContainsString('<title type="text">Hello &amp; &lt;World&gt;</title>', $xml);
        $this->assertStringContainsString('<content type="html"><![CDATA[<p>Body</p>]]></content>', $xml);
        $this->assertStringContainsString('<name>Ed Editor</name>', $xml);
        $this->assertStringContainsString('<email>editor@example.com</email>', $xml);
        $this->assertStringContainsString('<thr:name>Reader</thr:name>', $xml);
        // Two entries: the post and the category label.
        $this->assertSame(2, substr_count($xml, '<entry>'));
        $this->assertStringContainsString('</feed>', $xml);

        $this->assertSame(1, $stats['posts_exported']);
        $this->assertSame(0, $stats['pages_exported']);
        $this->assertSame(1, $stats['categories_exported']);
        $this->assertSame(1, $stats['comments_exported']);
    }

    /**
     * A page row increments pages_exported instead of posts_exported.
     *
     * @return void
     */
    public function testPageRowCountsAsPage(): void
    {
        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturnCallback(function ($sql, $params = array()) {
            if (strpos($sql, 'tbl_posts') !== false) {
                $statement = $this->createMock(PDOStatement::class);
                $statement->method('fetchAll')->willReturn(array(array(
                    'ID' => 20,
                    'post_title' => 'About',
                    'post_slug' => 'about',
                    'post_content' => 'x',
                    'post_type' => 'page',
                    'post_tags' => '',
                    'post_date' => '2026-02-03 04:05:06',
                    'post_modified' => null,
                    'user_fullname' => '',
                    'user_login' => 'editor',
                    'user_email' => 'editor@example.com',
                    'comments' => array(),
                )));

                return $statement;
            }

            return $this->makeStatement($sql, $params);
        });
        Registry::set('dbc', $db);

        $stats = array('posts_exported' => 0, 'pages_exported' => 0,
            'categories_exported' => 0, 'comments_exported' => 0);
        (new BlogspotExporter())->export($stats);

        $this->assertSame(0, $stats['posts_exported']);
        $this->assertSame(1, $stats['pages_exported']);
    }

    /**
     * The author filter is bound as a query parameter on the posts query.
     *
     * @return void
     */
    public function testAuthorFilterIsBound(): void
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
        (new BlogspotExporter())->export($stats, 7);

        $postsCall = null;
        foreach ($seen as $call) {
            if (strpos($call[0], 'tbl_posts') !== false) {
                $postsCall = $call;
            }
        }

        $this->assertNotNull($postsCall);
        $this->assertStringContainsString('post_author = ?', $postsCall[0]);
        $this->assertSame(array(7, 'publish'), $postsCall[1]);
    }

    /**
     * The constructor derives the site URL from the request, including the
     * plain-HTTP branch.
     *
     * @return void
     */
    public function testConstructorDerivesSiteUrl(): void
    {
        $_SERVER['HTTP_HOST'] = 'blog.example.org';
        unset($_SERVER['HTTPS']);

        $property = new ReflectionProperty(BlogspotExporter::class, 'siteUrl');
        $property->setAccessible(true);
        $exporter = new BlogspotExporter();

        $this->assertSame('http://blog.example.org', $property->getValue($exporter));
    }

    /**
     * Without an HTTP host the constructor falls back to the example URL.
     *
     * @return void
     */
    public function testConstructorFallsBackWithoutHost(): void
    {
        unset($_SERVER['HTTP_HOST']);

        $property = new ReflectionProperty(BlogspotExporter::class, 'siteUrl');
        $property->setAccessible(true);
        $exporter = new BlogspotExporter();

        $this->assertSame('http://example.com', $property->getValue($exporter));
    }
}
