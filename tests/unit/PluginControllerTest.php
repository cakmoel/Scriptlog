<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\PluginController;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\PluginDao;
use Scriptlog\Service\PluginService;

/**
 * Unit tests for PluginController.
 *
 * PluginService is final, so the controller is built with a real service over
 * a mocked PluginDao. Covers the plugin list (session messages) and the upload
 * form, plus the intentionally empty insert/update actions.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\PluginController
 */
class PluginControllerTest extends TestCase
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
     * Mocked plugin DAO.
     *
     * @var PluginDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $pluginDao;

    /**
     * Controller under test.
     *
     * @var PluginController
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

        $this->pluginDao = $this->createMock(PluginDao::class);
        $service = new PluginService(
            $this->pluginDao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );
        $this->controller = new PluginController($service);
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
     * The list view renders status and error messages from the session.
     *
     * @return void
     */
    public function testListItemsRendersMessages(): void
    {
        $_SESSION['error'] = 'pluginNotFound';
        $_SESSION['status'] = 'pluginActivated';

        $this->pluginDao->method('totalPluginRecords')->willReturn(1);
        $this->pluginDao->method('getPlugins')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Error: Plugin Not Found!', $output);
        $this->assertStringContainsString('Plugin actived', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * The list view renders the manifest-integrity error.
     *
     * @return void
     */
    public function testListItemsRendersManifestError(): void
    {
        $_SESSION['error'] = 'pluginManifestInvalid';

        $this->pluginDao->method('totalPluginRecords')->willReturn(0);
        $this->pluginDao->method('getPlugins')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('failed the integrity check', $output);
    }

    /**
     * The upload form renders with the level dropdown and CSRF token.
     *
     * @return void
     */
    public function testInstallPluginRendersForm(): void
    {
        $this->pluginDao->method('dropDownPluginLevel')->willReturn('<select id="level"></select>');

        $output = $this->capture(function (): void {
            $this->controller->installPlugin();
        });

        $this->assertStringContainsString('Upload Plugin', $output);
        $this->assertStringContainsString('name="zip_file"', $output);
        $this->assertStringContainsString('enctype="multipart/form-data"', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * insert() and update() are intentional no-ops.
     *
     * @return void
     */
    public function testInsertAndUpdateAreNoOps(): void
    {
        $output = $this->capture(function (): void {
            $this->controller->insert();
            $this->controller->update(1);
        });

        $this->assertSame('', $output);
    }
}
