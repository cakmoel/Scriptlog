<?php

use Scriptlog\Core\AppContext;
use Scriptlog\Core\Authentication;
use Scriptlog\Core\AppException;
use Scriptlog\Core\BaseApp;
use Scriptlog\Dao\PluginDao;
use Scriptlog\Handler\Admin\Plugin\ActivatePluginCmd;
use Scriptlog\Handler\Admin\Plugin\DeletePluginCmd;
use Scriptlog\Handler\Admin\Plugin\DeactivatePluginCmd;
use PHPUnit\Framework\TestCase;

class PluginActionCsrfTest extends TestCase
{
    /**
     * Absolute path to the plugin actions view.
     *
     * @var string
     */
    private $pluginActionsViewPath;

    /**
     * PHPUnit setup.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->pluginActionsViewPath = __DIR__ . '/../../admin/ui/plug-in/all-plugins.php';
    }

    /**
     * The plugin activate/deactivate/delete controls must be real POST forms
     * carrying the dedicated plugin-action CSRF token (Phase 6, task 6.1).
     *
     * @return void
     */
    public function testPluginActionControlsUsePostFormsWithCsrfToken(): void
    {
        $source = file_get_contents($this->pluginActionsViewPath);

        $this->assertStringContainsString(
            'method="post"',
            $source,
            'Plugin action controls must be rendered as real POST forms.'
        );

        $this->assertStringContainsString(
            'csrfPluginAction',
            $source,
            'Plugin action forms must carry the dedicated csrfPluginAction token field.'
        );

        $this->assertStringContainsString(
            'name="Id"',
            $source,
            'Plugin action forms must carry the plugin id in a hidden Id field.'
        );
    }

    /**
     * The plugin action controls must not navigate via JavaScript GET, which
     * would make state changes reachable through a plain link/request.
     *
     * @return void
     */
    public function testPluginActionControlsDoNotUseJavaScriptGetNavigation(): void
    {
        $source = file_get_contents($this->pluginActionsViewPath);

        $this->assertStringNotContainsString(
            'javascript:deletePlugin',
            $source,
            'Delete must not be a javascript: GET navigation.'
        );

        $this->assertStringNotContainsString(
            'javascript:activatePlugin',
            $source,
            'Activate must not be a javascript: GET navigation.'
        );

        $this->assertStringNotContainsString(
            'javascript:deactivatePlugin',
            $source,
            'Deactivate must not be a javascript: GET navigation.'
        );

        $this->assertStringNotContainsString(
            'window.location.href',
            $source,
            'Plugin actions must not navigate via window.location JS at all.'
        );
    }

    /**
     * The install-plugin form must keep its own dedicated CSRF slot.
     *
     * @return void
     */
    public function testInstallPluginFormUsesDedicatedCsrfSlot(): void
    {
        $source = file_get_contents(__DIR__ . '/../../admin/ui/plug-in/install-plugin.php');

        $this->assertStringContainsString(
            'name="csrfToken"',
            $source,
            'The install-plugin form must post the csrfToken field.'
        );
    }

    /**
     * The plugin-action CSRF slot must be independent from the install slot,
     * so a token minted for one form can never authorize another action.
     *
     * @return void
     */
    public function testPluginActionCsrfSlotIsIndependentFromInstallSlot(): void
    {
        $installSource = file_get_contents(__DIR__ . '/../../admin/ui/plug-in/install-plugin.php');
        $actionSource = file_get_contents(__DIR__ . '/../../admin/ui/plug-in/all-plugins.php');

        $this->assertStringContainsString(
            'csrfPluginAction',
            $actionSource,
            'The plugin action forms must use the csrfPluginAction slot.'
        );

        $installToken = csrf_generate_token('csrfToken');
        $actionToken = csrf_generate_token('csrfPluginAction');

        $this->assertNotEmpty($installToken);
        $this->assertNotEmpty($actionToken);
        $this->assertNotEquals(
            $installToken,
            $actionToken,
            'The install and plugin-action CSRF slots must be independent.'
        );

        $this->assertTrue(
            csrf_check_token('csrfToken', array('csrfToken' => $installToken)),
            'The install form token must validate against the install slot.'
        );

        $this->assertFalse(
            csrf_check_token('csrfToken', array('csrfToken' => $actionToken)),
            'A plugin-action token must never satisfy the install form check.'
        );
    }

    // =========================================================================
    // Handler enforcement (Phase 6, task 6.2)
    // =========================================================================

    /**
     * Plugin action commands must reject non-POST requests with a 405.
     *
     * @return void
     */
    public function testPluginActionCommandRejectsGetRequest(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $context = $this->createPluginActionContext();

        $this->expectException(AppException::class);
        $this->expectExceptionCode(405);

        (new ActivatePluginCmd())->execute($context);
    }

    /**
     * Plugin action commands must reject POST submissions without a token.
     *
     * @return void
     */
    public function testPluginActionCommandRejectsMissingCsrfToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = array();
        $context = $this->createPluginActionContext();

        $this->expectException(AppException::class);
        $this->expectExceptionCode(400);

        (new ActivatePluginCmd())->execute($context);
    }

    /**
     * Plugin action commands must reject POST submissions with a forged token.
     *
     * @return void
     */
    public function testPluginActionCommandRejectsWrongCsrfToken(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = array('csrfPluginAction' => 'forged-token-value');
        $context = $this->createPluginActionContext();

        $this->expectException(AppException::class);
        $this->expectExceptionCode(400);

        (new DeletePluginCmd())->execute($context);
    }

    /**
     * A valid plugin-action CSRF token must pass the validation gate.
     *
     * @return void
     */
    public function testValidCsrfTokenPassesPluginActionCheck(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $token = csrf_generate_token('csrfPluginAction');
        $_POST = array('csrfPluginAction' => $token);

        $this->assertTrue(
            csrf_check_token('csrfPluginAction', $_POST, 60 * 10),
            'A valid plugin-action CSRF token must pass the validation gate.'
        );
    }

    /**
     * Build an admin action command context with inert collaborators.
     *
     * @return array
     */
    private function createPluginActionContext(): array
    {
        $authenticator = $this->createMock(Authentication::class);
        $authenticator->method('userAccessControl')->willReturn(true);

        $pluginDao = $this->createMock(PluginDao::class);
        $pluginDao->method('checkPluginId')->willReturn(true);

        $app = new AppContext(array('authenticator' => $authenticator));

        return array(
            'app' => $app,
            'id' => 3,
            'pluginDao' => $this->createMock(PluginDao::class),
            'pluginController' => $this->createMock(BaseApp::class),
        );
    }
}
