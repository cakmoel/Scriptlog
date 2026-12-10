<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\TranslationController;
use Scriptlog\Core\Db;
use Scriptlog\Core\Registry;

/**
 * Unit tests for TranslationController.
 *
 * The controller builds its services itself, so a mocked Db is placed in the
 * Registry for the request and restored afterwards. The translation editor is
 * exercised for the default, all-languages, search, and context branches.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\TranslationController
 */
class TranslationControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Get snapshot.
     *
     * @var array
     */
    private $getSnapshot;

    /**
     * Registry connection snapshot.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Controller under test.
     *
     * @var TranslationController
     */
    private $controller;

    /**
     * Prepare the Registry connection and controller.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->getSnapshot = $_GET;
        $_SESSION = array();
        $_GET = array();

        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;

        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetchAll')->willReturn(array());
        $statement->method('fetch')->willReturn(false);
        $statement->method('fetchColumn')->willReturn(0);
        $statement->method('rowCount')->willReturn(0);

        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturn($statement);
        Registry::set('dbc', $db);

        $this->controller = new TranslationController();
    }

    /**
     * Restore the Registry, session and query.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        $_SESSION = $this->sessionSnapshot;
        $_GET = $this->getSnapshot;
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
     * The default editor view renders.
     *
     * @return void
     */
    public function testIndexRendersDefaultView(): void
    {
        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Translations', $output);
    }

    /**
     * The all-languages view renders.
     *
     * @return void
     */
    public function testIndexRendersAllLanguagesView(): void
    {
        $_GET['lang'] = 'all';

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Translations', $output);
    }

    /**
     * The search view renders and forwards the query.
     *
     * @return void
     */
    public function testIndexRendersSearchView(): void
    {
        $_GET['lang'] = 'en';
        $_GET['search'] = 'home';

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Translations', $output);
    }

    /**
     * The context-filtered view renders.
     *
     * @return void
     */
    public function testIndexRendersContextView(): void
    {
        $_GET['lang'] = 'en';
        $_GET['context'] = 'nav';

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Translations', $output);
    }

    /**
     * Session messages are consumed on the editor view.
     *
     * @return void
     */
    public function testIndexRendersSessionMessages(): void
    {
        $_SESSION['error'] = 'Something failed';
        $_SESSION['status'] = 'imported5';

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Something failed', $output);
        $this->assertStringContainsString('Successfully imported 5 translations.', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }
}
