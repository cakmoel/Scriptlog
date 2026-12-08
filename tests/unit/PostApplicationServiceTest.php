<?php
/**
 * Unit tests for PostApplicationService.
 *
 * Covers the post create/update orchestration flows through a mocked
 * PostService: image processing delegation, field population and the
 * final persistence calls.
 *
 * @category Tests
 * @version 1.0
 * @since    1.0
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Service\PostApplicationService;
use Scriptlog\Service\PostService;

class PostApplicationServiceTest extends TestCase
{
    /**
     * Mocked PostService instance.
     *
     * @var PostService&\PHPUnit\Framework\MockObject\MockObject
     */
    private $postService;

    /**
     * Service under test.
     *
     * @var PostApplicationService
     */
    private $service;

    /**
     * Set up a fresh service with a mocked PostService for every test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        // date_for_database() resolves the configured timezone through
        // app_info(). The unit suite has no database, so seed the memo to keep
        // this test focused on the service orchestration.
        $settings = &app_settings_cache();
        $settings = array(
            'site_name' => 'Scriptlog Test',
            'app_url' => 'https://example.test',
            'timezone_setting' => '{"timezone_identifier":"UTC"}',
        );
        reset_app_info_cache();

        $this->postService = $this->createMock(PostService::class);
        $this->service = new PostApplicationService($this->postService);
    }

    protected function tearDown(): void
    {
        reset_app_info_cache();

        $settings = &app_settings_cache();
        $settings = null;
    }

    /**
     * Test that createPost() processes the featured image and persists via PostService.
     *
     * @return void
     */
    public function testCreatePostProcessesImageAndPersistsPost(): void
    {
        $filtered = $this->buildCreateFiltered();

        $this->postService->expects($this->once())
            ->method('processPostImage');
        $this->postService->expects($this->once())
            ->method('addPost');

        $this->service->createPost('', '', '', 0, '', '', 1, $filtered);
    }

    /**
     * Test that updatePost() re-encrypts protected content when visibility is protected
     * and persists via PostService::modifyPost().
     *
     * @return void
     */
    public function testUpdatePostProcessesImageAndModifiesPost(): void
    {
        $filtered = $this->buildUpdateFiltered();

        $this->postService->expects($this->once())
            ->method('setPostId')
            ->with(5);
        $this->postService->expects($this->once())
            ->method('processPostImage');
        $this->postService->expects($this->once())
            ->method('modifyPost');

        $this->service->updatePost(5, '', '', '', 0, '', '', '', null, $filtered);
    }

    /**
     * The URL-resolved post ID is authoritative; a forged POST post_id must
     * not redirect the write to another author's post.
     *
     * @return void
     */
    public function testUpdatePostIgnoresForgedRequestPostId(): void
    {
        $filtered = $this->buildUpdateFiltered();
        $filtered['post_id'] = 99;

        $this->postService->expects($this->once())
            ->method('setPostId')
            ->with(5);
        $this->postService->method('processPostImage');
        $this->postService->method('modifyPost');

        $this->service->updatePost(5, '', '', '', 0, '', '', '', null, $filtered);
    }

    /**
     * Build the distilled payload used by the create-post flow.
     *
     * @return array
     */
    private function buildCreateFiltered(): array
    {
        return array(
            'post_id' => 0,
            'post_title' => 'My Test Post',
            'post_content' => '<p>Hello world</p>',
            'post_date' => '',
            'post_status' => 'publish',
            'visibility' => 'public',
            'post_summary' => 'Short summary',
            'post_tags' => '',
            'post_headlines' => 0,
            'comment_status' => 'open',
            'post_locale' => 'en',
            'catID' => 1,
        );
    }

    /**
     * Build the distilled payload used by the update-post flow.
     *
     * @return array
     */
    private function buildUpdateFiltered(): array
    {
        return array(
            'post_id' => 5,
            'post_title' => 'Updated Post',
            'post_content' => '<p>Updated content</p>',
            'post_modified' => '',
            'post_date' => '',
            'post_status' => 'publish',
            'visibility' => 'public',
            'post_summary' => 'Short summary',
            'post_tags' => '',
            'post_headlines' => 0,
            'comment_status' => 'open',
            'post_locale' => 'en',
            'catID' => 1,
        );
    }
}
