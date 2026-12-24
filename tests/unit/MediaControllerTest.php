<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\MediaController;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Model\DownloadModel;
use Scriptlog\Service\MediaService;

/**
 * Unit tests for MediaController.
 *
 * MediaService is final, so the controller is assembled with a real service
 * over mocked DAOs. Covers the media list for both administrator and
 * non-administrator users plus the upload/edit form rendering.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\MediaController
 */
class MediaControllerTest extends TestCase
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
     * Previous error_log destination.
     *
     * @var string|false
     */
    private $errorLog;

    /**
     * Mocked media DAO.
     *
     * @var MediaDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $mediaDao;

    /**
     * Controller under test.
     *
     * @var MediaController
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

        $this->errorLog = ini_get('error_log');
        ini_set('error_log', '/dev/null');

        // The edit form calls app_url(), which reads the request-scoped
        // settings memo and would otherwise reach medoo_init()/PDO. The
        // unit suite runs without a database (see CI), so seed a
        // deterministic memo; the DAOs are mocked.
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

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;

        $_SESSION = array();
        $_POST = array();
        $_FILES = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->mediaDao = $this->createMock(MediaDao::class);

        $service = new MediaService(
            $this->mediaDao,
            $this->createMock(DownloadModel::class),
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );
        $this->controller = new MediaController($service);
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
        ini_set('error_log', (string) $this->errorLog);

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
     * Administrators see every media item.
     *
     * @return void
     */
    public function testListItemsForAdministrator(): void
    {
        $_SESSION['scriptlog_session_level'] = 'administrator';
        $_SESSION['status'] = 'mediaAdded';

        $this->mediaDao->method('totalMediaRecords')->willReturn(4);
        $this->mediaDao->method('findAllMedia')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Media Library', $output);
        $this->assertStringContainsString('New media added', $output);
    }

    /**
     * Authors are scoped to their own media.
     *
     * @return void
     */
    public function testListItemsForNonAdministrator(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';
        $_SESSION['error'] = 'mediaNotFound';

        $this->mediaDao->expects($this->once())
            ->method('totalMediaRecords')
            ->with(array('author'))
            ->willReturn(1);
        $this->mediaDao->expects($this->once())
            ->method('findAllMedia')
            ->with('ID', 'author')
            ->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Error: Media Not Found', $output);
    }

    /**
     * The upload form renders with both dropdowns.
     *
     * @return void
     */
    public function testInsertRendersUploadForm(): void
    {
        $this->mediaDao->method('dropDownMediaTarget')->willReturn('<select id="target"></select>');
        $this->mediaDao->method('dropDownMediaAccess')->willReturn('<select id="access"></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Upload New Media', $output);
        $this->assertStringContainsString('<select id="target"></select>', $output);
        $this->assertStringContainsString('<select id="access"></select>', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * The edit form renders with the stored media and metadata.
     *
     * @return void
     */
    public function testUpdateRendersEditForm(): void
    {
        $_SESSION['scriptlog_session_level'] = 'administrator';

        $this->mediaDao->method('findMediaById')->willReturn(array(
            'ID' => 3,
            'media_filename' => 'image.jpg',
            'media_caption' => 'Caption',
            'media_type' => 'image',
            'media_target' => 'blog',
            'media_user' => 'admin',
            'media_access' => 'public',
            'media_status' => 1,
        ));
        $this->mediaDao->method('findMediaMetaValue')->willReturn(array(
            'ID' => 8,
            'media_id' => 3,
            'meta_key' => 'post_id',
            'meta_value' => json_encode(array(
                'Origin' => 'image.jpg',
                'File type' => 'image/jpeg',
                'File size' => '1 KB',
                'Uploaded at' => '2024-01-01 10:00:00',
                'Dimension' => '10x10',
            )),
        ));
        $this->mediaDao->method('dropDownMediaTarget')->willReturn('<select id="target"></select>');
        $this->mediaDao->method('dropDownMediaAccess')->willReturn('<select id="access"></select>');
        $this->mediaDao->method('dropDownMediaStatus')->willReturn('<select id="status"></select>');

        $output = $this->capture(function (): void {
            $this->controller->update(3);
        });

        $this->assertStringContainsString('Edit Media', $output);
        $this->assertStringContainsString('image.jpg', $output);
        $this->assertStringContainsString('<select id="target"></select>', $output);
    }
}
