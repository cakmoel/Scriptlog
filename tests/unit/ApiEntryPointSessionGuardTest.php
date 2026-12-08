<?php
/**
 * ApiEntryPointSessionGuardTest
 *
 * Regression test for api/index.php: the entry point must not re-install the
 * session save handler while a session is already active. Re-installing it
 * raises "Session save handler cannot be changed when a session is active",
 * which the application error handler promotes to an ErrorException and turns
 * every API request into a 301 redirect loop.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.1
 */

use PHPUnit\Framework\TestCase;

/**
 * ApiEntryPointSessionGuardTest
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.1
 */
class ApiEntryPointSessionGuardTest extends TestCase
{
    /**
     * Raw source of api/index.php.
     *
     * @var string
     */
    private $source;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $path = realpath(__DIR__ . '/../../api/index.php');

        $this->assertNotFalse($path, 'api/index.php must exist');
        $this->source = (string)file_get_contents($path);
    }

    /**
     * The guard must check both that the session maker exists and that no
     * session is active before touching the save handler.
     *
     * @return void
     */
    public function testSessionBootstrapIsGuarded()
    {
        $this->assertStringContainsString(
            'isset($app->sessionMaker)',
            $this->source,
            'api/index.php must check that $app->sessionMaker is set before bootstrapping the session'
        );

        $this->assertStringContainsString(
            'session_status() !== PHP_SESSION_ACTIVE',
            $this->source,
            'api/index.php must skip session bootstrapping when a session is already active'
        );
    }

    /**
     * The active-session check must appear before session_set_save_handler(),
     * otherwise the handler is still replaced for active sessions.
     *
     * @return void
     */
    public function testActiveSessionCheckPrecedesHandlerSwap()
    {
        $guardPosition = strpos($this->source, 'session_status() !== PHP_SESSION_ACTIVE');
        $handlerPosition = strpos($this->source, 'session_set_save_handler($app->sessionMaker');

        $this->assertNotFalse($guardPosition, 'The PHP_SESSION_ACTIVE guard is missing from api/index.php');
        $this->assertNotFalse($handlerPosition, 'session_set_save_handler($app->sessionMaker...) is missing from api/index.php');

        $this->assertLessThan(
            $handlerPosition,
            $guardPosition,
            'The PHP_SESSION_ACTIVE guard must appear before session_set_save_handler() in api/index.php'
        );
    }
}
