<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\PageController;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Dao\PageDao;
use Scriptlog\Service\PageService;

/**
 * Unit tests for PageController.
 *
 * PageService is final, so the controller is assembled with a real service
 * over mocked DAOs. Covers the page list and the create/edit form views.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\PageController
 */
class PageControllerTest extends TestCase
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
     * Mocked page DAO.
     *
     * @var PageDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $pageDao;

    /**
     * Mocked media DAO.
     *
     * @var MediaDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $mediaDao;

    /**
     * Controller under test.
     *
     * @var PageController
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
        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;

        $_SESSION = array();
        $_POST = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->pageDao = $this->createMock(PageDao::class);
        $this->mediaDao = $this->createMock(MediaDao::class);

        $service = new PageService(
            $this->pageDao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class),
            $this->mediaDao
        );
        $this->controller = new PageController($service);
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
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
     * A stored page row used by update().
     *
     * @return array
     */
    private function pageRow(): array
    {
        return array(
            'ID' => 6,
            'media_id' => 0,
            'post_date' => '2024-01-01 10:00:00',
            'post_modified' => '2024-01-02 10:00:00',
            'post_title' => 'About Us',
            'post_content' => 'Page body',
            'post_summary' => 'Summary',
            'post_status' => 'publish',
            'post_sticky' => 0,
            'post_locale' => 'en',
        );
    }

    /**
     * The list view shows errors, statuses, and the page total.
     *
     * @return void
     */
    public function testListItemsRendersMessages(): void
    {
        $_SESSION['error'] = 'pageNotFound';
        $_SESSION['status'] = 'pageUpdated';

        $this->pageDao->method('totalPageRecords')->willReturn(2);
        $this->pageDao->method('findPages')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Error: Page Not Found', $output);
        $this->assertStringContainsString('Page has been updated', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * The create form is populated from the service.
     *
     * @return void
     */
    public function testInsertRendersForm(): void
    {
        $this->mediaDao->method('imageRadioButton')->willReturn('<input type="radio" id="media">');
        $this->pageDao->method('dropDownPostStatus')->willReturn('<select id="status"></select>');
        $this->pageDao->method('dropDownLocale')->willReturn('<select id="locale"></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Add New Page', $output);
        $this->assertStringContainsString('<input type="radio" id="media">', $output);
        $this->assertStringContainsString('<select id="status"></select>', $output);
        $this->assertStringContainsString('<select id="locale"></select>', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * The edit form is populated from the stored page.
     *
     * @return void
     */
    public function testUpdateRendersForm(): void
    {
        $this->pageDao->method('findPageById')->willReturn($this->pageRow());
        $this->mediaDao->method('imageRadioButton')->willReturn('<input type="radio" id="media">');
        $this->pageDao->method('dropDownPostStatus')->willReturn('<select id="status"></select>');
        $this->pageDao->method('dropDownLocale')->willReturn('<select id="locale"></select>');

        $output = $this->capture(function (): void {
            $this->controller->update(6);
        });

        $this->assertStringContainsString('Edit Page', $output);
        $this->assertStringContainsString('About Us', $output);
        $this->assertStringContainsString('Page body', $output);
        $this->assertStringContainsString('<select id="status"></select>', $output);
    }
}
