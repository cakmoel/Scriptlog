<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\UserDao;
use Scriptlog\Service\MigrationService;

/**
 * Unit tests for MigrationService.
 *
 * Covers import previews for every supported source, statistics handling,
 * author filtering, and the pure status/date mapping helpers. Database writes
 * are exercised separately by MigrationServiceIntegrationTest.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Service\MigrationService
 */
class MigrationServicePreviewTest extends TestCase
{
    /**
     * Minimal WordPress WXR document.
     *
     * @var string
     */
    private $wxr = '<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel>
    <title>Preview Blog</title>
    <link>http://example.com</link>
    <wp:wxr_version>1.2</wp:wxr_version>
    <item>
      <title>Preview Post</title>
      <content:encoded><![CDATA[<p>Preview content</p>]]></content:encoded>
      <wp:post_id>101</wp:post_id>
      <wp:post_name>preview-post</wp:post_name>
      <wp:status>publish</wp:status>
      <wp:post_type>post</wp:post_type>
    </item>
  </channel>
</rss>';

    /**
     * Minimal Ghost JSON document.
     *
     * @var string
     */
    private $ghost = '{"posts": []}';

    /**
     * Minimal Blogger Atom feed.
     *
     * @var string
     */
    private $blogspot = '<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
  <id>tag:blogger.com,1999:blog-1</id>
  <title>Preview Blogspot</title>
  <subtitle>Sub</subtitle>
</feed>';

    /**
     * Minimal Scriptlog native export JSON document.
     *
     * @var string
     */
    private $scriptlog = '{"_meta":{"format":"scriptlog-native","version":"1.0","exported_from":"https://example.com"},"site":{"title":"Scriptlog Site"},"topics":[{"ID":1,"topic_title":"News","topic_slug":"news"}],"posts":[{"ID":2,"post_title":"Hello","post_slug":"hello","post_content":"<p>Body</p>","post_status":"publish","post_type":"blog"}],"pages":[{"ID":3,"post_title":"About","post_slug":"about","post_content":"<p>About</p>","post_status":"publish","post_type":"page"}],"comments":[{"ID":4,"comment_post_id":2,"comment_content":"Nice","comment_status":"approved"}]}';

    /**
     * Mocked sanitizer.
     *
     * @var Sanitize&\PHPUnit\Framework\MockObject\MockObject
     */
    private $sanitizer;

    /**
     * Mocked user DAO.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Service under test.
     *
     * @var MigrationService
     */
    private $service;

    /**
     * Reflection handle for private helpers.
     *
     * @var ReflectionClass
     */
    private $reflection;

    /**
     * Build the service with mocked collaborators.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->sanitizer = $this->createMock(Sanitize::class);
        $this->userDao = $this->createMock(UserDao::class);
        $this->service = new MigrationService($this->sanitizer, $this->userDao);
        $this->reflection = new ReflectionClass(MigrationService::class);
    }

    /**
     * Invoke a private method on the service.
     *
     * @param string $method Method name
     * @param array $args Arguments
     * @return mixed
     */
    private function invoke(string $method, array $args = array())
    {
        $ref = $this->reflection->getMethod($method);
        if (PHP_VERSION_ID < 80100) {
            $ref->setAccessible(true);
        }

        return $ref->invokeArgs($this->service, $args);
    }

    /**
     * Source constants keep their documented values.
     *
     * @return void
     */
    public function testSourceConstants(): void
    {
        $this->assertSame('wordpress', MigrationService::SOURCE_WORDPRESS);
        $this->assertSame('ghost', MigrationService::SOURCE_GHOST);
        $this->assertSame('blogspot', MigrationService::SOURCE_BLOGSPOT);
        $this->assertSame('scriptlog', MigrationService::SOURCE_SCRIPTLOG);
    }

    /**
     * The author ID setter casts to int.
     *
     * @return void
     */
    public function testSetAuthorIdCastsToInt(): void
    {
        $this->service->setAuthorId('9');

        $this->assertSame(9, $this->reflection->getProperty('authorId')->getValue($this->service));
    }

    /**
     * Statistics start zeroed and can be reset.
     *
     * @return void
     */
    public function testStatsStartZeroedAndReset(): void
    {
        $this->assertSame(0, $this->service->getStats()['posts_created']);

        $this->reflection->getProperty('importStats')->setValue($this->service, array(
            'posts_created' => 5,
            'posts_updated' => 1,
            'posts_skipped' => 0,
            'pages_created' => 2,
            'categories_created' => 3,
            'comments_created' => 4,
            'comments_skipped' => 0,
            'errors' => array('boom'),
        ));

        $this->service->resetStats();

        $this->assertSame(0, $this->service->getStats()['posts_created']);
        $this->assertSame(array(), $this->service->getStats()['errors']);
    }

    /**
     * Import users are returned from the DAO.
     *
     * @return void
     */
    public function testGetImportUsersReturnsDaoRows(): void
    {
        $users = array(array('ID' => 1, 'user_login' => 'admin'));
        $this->userDao->expects($this->once())
            ->method('getUsers')
            ->with('ID', PDO::FETCH_ASSOC)
            ->willReturn($users);

        $this->assertSame($users, $this->service->getImportUsers());
    }

    /**
     * An empty DAO result is normalised to an array.
     *
     * @return void
     */
    public function testGetImportUsersNormalisesEmptyResult(): void
    {
        $this->userDao->method('getUsers')->willReturn(false);

        $this->assertSame(array(), $this->service->getImportUsers());
    }

    /**
     * A WordPress preview reports posts, categories, and tags.
     *
     * @return void
     */
    public function testPreviewWordPressImport(): void
    {
        $preview = $this->service->previewImport($this->wxr, MigrationService::SOURCE_WORDPRESS);

        $this->assertTrue($preview['success']);
        $this->assertSame(1, $preview['posts_count']);
        $this->assertArrayHasKey('categories_count', $preview);
        $this->assertArrayHasKey('tags_count', $preview);
        $this->assertArrayHasKey('site_info', $preview);
        $this->assertCount(1, $preview['posts']);
    }

    /**
     * A Ghost preview reports the parsed collections.
     *
     * @return void
     */
    public function testPreviewGhostImport(): void
    {
        $preview = $this->service->previewImport($this->ghost, MigrationService::SOURCE_GHOST);

        $this->assertTrue($preview['success']);
        $this->assertSame(0, $preview['posts_count']);
        $this->assertSame(array(), $preview['posts']);
    }

    /**
     * A Blogger preview reports posts, pages, and categories.
     *
     * @return void
     */
    public function testPreviewBlogspotImport(): void
    {
        $preview = $this->service->previewImport($this->blogspot, MigrationService::SOURCE_BLOGSPOT);

        $this->assertTrue($preview['success']);
        $this->assertSame(0, $preview['posts_count']);
        $this->assertSame(0, $preview['pages_count']);
        $this->assertArrayHasKey('categories_count', $preview);
    }

    /**
     * A Scriptlog preview reports posts, pages, topics, comments and site info.
     *
     * @return void
     */
    public function testPreviewScriptlogImport(): void
    {
        $preview = $this->service->previewImport($this->scriptlog, MigrationService::SOURCE_SCRIPTLOG);

        $this->assertTrue($preview['success']);
        $this->assertSame(1, $preview['posts_count']);
        $this->assertSame(1, $preview['pages_count']);
        $this->assertSame(1, $preview['categories_count']);
        $this->assertSame(1, $preview['comments_count']);
        $this->assertSame('Scriptlog Site', $preview['site_info']['title']);
        $this->assertCount(1, $preview['posts']);
        $this->assertCount(1, $preview['pages']);
        $this->assertCount(1, $preview['categories']);
    }

    /**
     * A Scriptlog preview rejects a non-object JSON document.
     *
     * @return void
     */
    public function testPreviewScriptlogRejectsNonObjectJson(): void
    {
        $preview = $this->service->previewImport('"not-an-object"', MigrationService::SOURCE_SCRIPTLOG);

        $this->assertFalse($preview['success']);
        $this->assertStringContainsString('expected a JSON object', $preview['error']);
    }

    /**
     * An unknown source is reported as a failed preview.
     *
     * @return void
     */
    public function testPreviewRejectsUnknownSource(): void
    {
        $preview = $this->service->previewImport('{}', 'medium');

        $this->assertFalse($preview['success']);
        $this->assertStringContainsString('Unknown source', $preview['error']);
    }

    /**
     * Invalid Ghost JSON is reported as a failed preview.
     *
     * @return void
     */
    public function testPreviewRejectsMalformedGhostJson(): void
    {
        $preview = $this->service->previewImport('{not-json', MigrationService::SOURCE_GHOST);

        $this->assertFalse($preview['success']);
        $this->assertStringContainsString('Failed to parse JSON', $preview['error']);
    }

    /**
     * Malformed Blogger XML is reported as a failed preview.
     *
     * @return void
     */
    public function testPreviewRejectsMalformedBlogspotXml(): void
    {
        $preview = $this->service->previewImport('<feed><unclosed>', MigrationService::SOURCE_BLOGSPOT);

        $this->assertFalse($preview['success']);
        $this->assertStringContainsString('Failed to parse Blogger XML', $preview['error']);
    }

    /**
     * Post statuses are mapped onto the stored vocabulary.
     *
     * @return void
     */
    public function testMapStatus(): void
    {
        $this->assertSame('publish', $this->invoke('mapStatus', array('publish')));
        $this->assertSame('publish', $this->invoke('mapStatus', array('published')));
        $this->assertSame('draft', $this->invoke('mapStatus', array('draft')));
        $this->assertSame('pending', $this->invoke('mapStatus', array('pending')));
        $this->assertSame('private', $this->invoke('mapStatus', array('private')));
        $this->assertSame('draft', $this->invoke('mapStatus', array('unknown')));
    }

    /**
     * Comment statuses are mapped onto the stored vocabulary.
     *
     * @return void
     */
    public function testMapCommentStatus(): void
    {
        $this->assertSame('approved', $this->invoke('mapCommentStatus', array('approved')));
        $this->assertSame('approved', $this->invoke('mapCommentStatus', array('1')));
        $this->assertSame('approved', $this->invoke('mapCommentStatus', array('published')));
        $this->assertSame('pending', $this->invoke('mapCommentStatus', array('0')));
        $this->assertSame('spam', $this->invoke('mapCommentStatus', array('spam')));
        $this->assertSame('pending', $this->invoke('mapCommentStatus', array('unknown')));
    }

    /**
     * Dates are normalised to MySQL datetime format.
     *
     * @return void
     */
    public function testFormatDate(): void
    {
        $this->assertSame(
            '2024-01-01 12:00:00',
            $this->invoke('formatDate', array('2024-01-01 12:00:00'))
        );

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $this->invoke('formatDate', array(''))
        );

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $this->invoke('formatDate', array('not a date'))
        );
    }

    /**
     * Empty input is not sanitized.
     *
     * @return void
     */
    public function testSanitizeInputReturnsEmptyStringForEmptyInput(): void
    {
        $this->assertSame('', $this->invoke('sanitizeInput', array('')));
    }

    /**
     * Non-empty input goes through injection prevention.
     *
     * @return void
     */
    public function testSanitizeInputReturnsString(): void
    {
        $result = $this->invoke('sanitizeInput', array('<b>Title</b>'));

        $this->assertIsString($result);
        $this->assertStringContainsString('Title', $result);
    }
}
