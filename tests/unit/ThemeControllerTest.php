<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\ThemeController;
use Scriptlog\Service\CacheVersionInterface;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ThemeDao;
use Scriptlog\Service\ThemeService;

/**
 * Unit tests for ThemeController.
 *
 * ThemeService is final and builds infrastructure collaborators in its
 * constructor, so the controller is assembled with a real service over a
 * mocked ThemeDao plus a mocked cache-version collaborator. Covers the list
 * view (session messages) and the three form views.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\ThemeController
 */
class ThemeControllerTest extends TestCase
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
     * Mocked theme DAO.
     *
     * @var ThemeDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $themeDao;

    /**
     * Controller under test.
     *
     * @var ThemeController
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

        $_SESSION = array();
        $_POST = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->themeDao = $this->createMock(ThemeDao::class);
        $service = new ThemeService(
            $this->themeDao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class),
            $this->createMock(CacheVersionInterface::class)
        );
        $this->controller = new ThemeController($service);
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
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
     * The list view renders status messages for theme lifecycle events.
     *
     * @return void
     */
    public function testListItemsRendersStatusMessages(): void
    {
        $_SESSION['status'] = 'themeActivated';

        $this->themeDao->method('totalThemeRecords')->willReturn(2);
        $this->themeDao->method('findThemes')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Theme activated', $output);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * The list view renders theme errors, including a license message.
     *
     * @return void
     */
    public function testListItemsRendersLicenseError(): void
    {
        $_SESSION['error'] = 'themeLicenseError';
        $_SESSION['error_message'] = 'Invalid license';

        $this->themeDao->method('totalThemeRecords')->willReturn(0);
        $this->themeDao->method('findThemes')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('License Error: Invalid license', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('error_message', $_SESSION);
    }

    /**
     * The list view renders the not-found error.
     *
     * @return void
     */
    public function testListItemsRendersNotFoundError(): void
    {
        $_SESSION['error'] = 'themeNotFound';

        $this->themeDao->method('totalThemeRecords')->willReturn(0);
        $this->themeDao->method('findThemes')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Error: Theme Not Found!', $output);
    }

    /**
     * The create form renders with a CSRF token.
     *
     * @return void
     */
    public function testInsertRendersForm(): void
    {
        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Add New Theme', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * The theme upload form renders with its dedicated CSRF slot.
     *
     * @return void
     */
    public function testSetupThemeRendersInstallForm(): void
    {
        $output = $this->capture(function (): void {
            $this->controller->setupTheme();
        });

        $this->assertStringContainsString('Upload Theme', $output);
        $this->assertStringContainsString('name="csrfThemeInstall"', $output);
    }

    /**
     * The edit form is populated from the stored theme row.
     *
     * @return void
     */
    public function testUpdateRendersForm(): void
    {
        $this->themeDao->method('findTheme')->willReturn(array(
            'ID' => 2,
            'theme_title' => 'Blog',
            'theme_desc' => 'Default theme',
            'theme_designer' => 'Scriptlog',
            'theme_directory' => 'blog',
            'theme_status' => 'Y',
        ));

        $output = $this->capture(function (): void {
            $this->controller->update(2);
        });

        $this->assertStringContainsString('Edit Theme', $output);
        $this->assertStringContainsString('Default theme', $output);
        $this->assertStringContainsString('blog', $output);
    }
}
