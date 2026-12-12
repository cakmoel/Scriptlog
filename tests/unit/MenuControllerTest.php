<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\MenuController;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\MenuDao;
use Scriptlog\Service\MenuService;

/**
 * Unit tests for MenuController.
 *
 * MenuService is final, so the controller is built with a real service on
 * top of a mocked MenuDao. Covers the list view (with and without session
 * messages) and the create/edit form rendering.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\MenuController
 */
class MenuControllerTest extends TestCase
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
     * Mocked menu DAO.
     *
     * @var MenuDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $menuDao;

    /**
     * Controller under test.
     *
     * @var MenuController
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

        // Rendering the form minting the CSRF token reads the app key via
        // the request-scoped settings memo, which would otherwise reach
        // medoo_init()/PDO. The unit suite runs without a database (see
        // CI), so seed a deterministic memo; the DAO is mocked.
        if (function_exists('app_settings_cache')) {
            $settings = &app_settings_cache();
            $settings = array(
                'site_name' => 'Scriptlog Test',
                'app_key' => 'test-key',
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
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->menuDao = $this->createMock(MenuDao::class);
        $service = new MenuService(
            $this->menuDao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );
        $this->controller = new MenuController($service);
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
     * The list view displays session errors and statuses and queries totals.
     *
     * @return void
     */
    public function testListItemsRendersSessionMessagesAndTotals(): void
    {
        $_SESSION['error'] = 'menuNotFound';
        $_SESSION['status'] = 'menuUpdated';

        $this->menuDao->method('totalMenuRecords')->willReturn(3);
        $this->menuDao->method('findMenus')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Error: Menu not found', $output);
        $this->assertStringContainsString('Menu updated', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * The list view renders without session messages.
     *
     * @return void
     */
    public function testListItemsWithoutMessages(): void
    {
        $this->menuDao->method('totalMenuRecords')->willReturn(0);
        $this->menuDao->method('findMenus')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Menus', $output);
    }

    /**
     * The create form is populated from the service dropdowns.
     *
     * @return void
     */
    public function testInsertRendersForm(): void
    {
        $this->menuDao->method('dropDownMenuParent')->willReturn('<select id="parent"></select>');
        $this->menuDao->method('dropDownMenuVisibility')->willReturn('<select id="visibility"></select>');
        $this->menuDao->method('dropDownLocale')->willReturn('<select id="locale"></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Add New Menu', $output);
        $this->assertStringContainsString('<select id="parent"></select>', $output);
        $this->assertStringContainsString('<select id="visibility"></select>', $output);
        $this->assertStringContainsString('<select id="locale"></select>', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * The edit form is populated from the stored menu row.
     *
     * @return void
     */
    public function testUpdateRendersForm(): void
    {
        $row = array(
            'ID' => 4,
            'menu_label' => 'Home',
            'menu_link' => 'https://example.com',
            'menu_status' => 'Y',
            'menu_visibility' => 'public',
            'parent_id' => 0,
            'menu_sort' => 1,
            'menu_locale' => 'en',
        );

        $this->menuDao->method('findMenu')->willReturn($row);
        $this->menuDao->method('dropDownMenuParent')->willReturn('<select id="parent"></select>');
        $this->menuDao->method('dropDownMenuVisibility')->willReturn('<select id="visibility"></select>');
        $this->menuDao->method('dropDownLocale')->willReturn('<select id="locale"></select>');

        $output = $this->capture(function (): void {
            $this->controller->update(4);
        });

        $this->assertStringContainsString('Edit Menu', $output);
        $this->assertStringContainsString('Home', $output);
        $this->assertStringContainsString('<select id="parent"></select>', $output);
    }
}
