<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\PostController;
use Scriptlog\Dao\PostDao;
use Scriptlog\Service\PostApplicationService;
use Scriptlog\Service\PostService;

/**
 * Unit Tests for PostController
 *
 * Both collaborators are mocked (PostService and PostApplicationService are
 * constructor-injected), and the rendered admin templates are asserted for
 * the listing and create/edit form paths.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\PostController
 */
class PostControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Request-method snapshot.
     *
     * @var string|null
     */
    private $requestMethod;

    /**
     * Mocked post service.
     *
     * @var PostService&\PHPUnit\Framework\MockObject\MockObject
     */
    private $postService;

    /**
     * Controller under test.
     *
     * @var PostController
     */
    private $controller;

    /**
     * Prepare globals and collaborators.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;

        // The edit form resolves the timezone via app_info(), which reads
        // the request-scoped settings memo and would otherwise reach
        // medoo_init()/PDO. The unit suite runs without a database (see
        // CI), so seed a deterministic memo; the services are mocked.
        if (function_exists('app_settings_cache')) {
            $settings = &app_settings_cache();
            $settings = array(
                'site_name' => 'Scriptlog Test',
                'app_url' => 'https://example.test',
                'timezone_setting' => '{"timezone_identifier":"UTC"}',
            );
            unset($settings);

            if (function_exists('reset_app_info_cache')) {
                reset_app_info_cache();
            }
        }

        $_SESSION = array();
        $_POST = array();
        $_FILES = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->postService = $this->createMock(PostService::class);
        $this->controller = new PostController(
            $this->postService,
            $this->createMock(PostApplicationService::class)
        );
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (function_exists('reset_app_settings_cache')) {
            reset_app_settings_cache();
        }

        $_SESSION = $this->sessionSnapshot;

        if ($this->requestMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->requestMethod;
        }
    }

    /**
     * Run a callable and capture its echoed output.
     *
     * @param callable $call Callable to run
     * @return string
     */
    private function capture(callable $call): string
    {
        ob_start();

        try {
            $call();
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }

    /**
     * A post row used by the edit form.
     *
     * @return array
     */
    private function postRow(): array
    {
        return array(
            'ID' => 5,
            'media_id' => 0,
            'post_author' => 1,
            'post_date' => '2024-01-01 10:00:00',
            'post_modified' => '2024-01-02 10:00:00',
            'post_title' => 'Hello World',
            'post_content' => '<p>Hello</p>',
            'post_summary' => 'Summary',
            'post_status' => 'publish',
            'post_visibility' => 'public',
            'post_password' => '',
            'post_tags' => 'php',
            'post_headlines' => 0,
            'comment_status' => 'open',
            'passphrase' => '',
            'post_locale' => 'en',
        );
    }

    /**
     * Administrators see the complete post listing with session messages.
     *
     * @return void
     */
    public function testListItemsForAdministrator(): void
    {
        $_SESSION['error'] = 'postNotFound';
        $_SESSION['status'] = 'postAdded';

        $this->postService->method('postAuthorLevel')->willReturn('administrator');
        $this->postService->method('totalPosts')->willReturn(3);
        $this->postService->method('grabPosts')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Error: Post Not Found!', $output);
        $this->assertStringContainsString('New post added', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * Non-administrators are scoped to their own posts.
     *
     * @return void
     */
    public function testListItemsForNonAdministrator(): void
    {
        $this->postService->method('postAuthorLevel')->willReturn('author');
        $this->postService->method('postAuthorId')->willReturn(7);
        $this->postService->expects($this->once())
            ->method('totalPosts')
            ->with(array(7))
            ->willReturn(1);
        $this->postService->expects($this->once())
            ->method('grabPosts')
            ->with('ID', 7)
            ->willReturn(array());

        $this->capture(function (): void {
            $this->controller->listItems();
        });
    }

    /**
     * The new-post form renders for administrators.
     *
     * @return void
     */
    public function testInsertRendersFormForAdministrator(): void
    {
        $this->postService->method('postAuthorLevel')->willReturn('administrator');
        $this->postService->method('getTopicCheckboxes')->willReturn('<input type="checkbox" id="topic">');
        $this->postService->method('getMediaUploadField')->willReturn('<input type="file" id="media">');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Add new post', $output);
        $this->assertStringContainsString('<input type="checkbox" id="topic">', $output);
        $this->assertStringContainsString('<input type="file" id="media">', $output);
        $this->assertStringContainsString('name="csrfPostForm"', $output);
    }

    /**
     * Contributors get the media dropdown instead of an upload field.
     *
     * @return void
     */
    public function testInsertRendersMediaDropdownForContributor(): void
    {
        $this->postService->method('postAuthorLevel')->willReturn('contributor');
        $this->postService->method('getTopicCheckboxes')->willReturn('');
        $this->postService->method('getMediaDropdown')->willReturn('<select id="media"></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('<select id="media"></select>', $output);
    }

    /**
     * The edit form renders the stored post.
     *
     * @return void
     */
    public function testUpdateRendersEditForm(): void
    {
        $this->postService->method('postAuthorLevel')->willReturn('administrator');
        $this->postService->method('grabPost')->willReturn($this->postRow());
        $this->postService->method('getTopicCheckboxes')->willReturn('');
        $this->postService->method('getMediaUploadField')->willReturn('');

        $output = $this->capture(function (): void {
            $this->controller->update(5);
        });

        $this->assertStringContainsString('Edit Post', $output);
        $this->assertStringContainsString('Hello World', $output);
    }
}
