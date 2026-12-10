<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\LanguageController;
use Scriptlog\Core\Db;
use Scriptlog\Core\Registry;

/**
 * Unit tests for LanguageController.
 *
 * The controller builds LanguageService itself, so a mocked Db is placed in
 * the Registry for the request and restored afterwards. Covers the language
 * list and the create/edit form views.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\LanguageController
 */
class LanguageControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Registry connection snapshot.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Request-method snapshot.
     *
     * @var string|null
     */
    private $requestMethod;

    /**
     * Mocked statement returned for every query.
     *
     * @var PDOStatement&\PHPUnit\Framework\MockObject\MockObject
     */
    private $statement;

    /**
     * Controller under test.
     *
     * @var LanguageController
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
        $_SESSION = array();

        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;

        $this->statement = $this->createMock(PDOStatement::class);
        $this->statement->method('fetchAll')->willReturn(array());
        $this->statement->method('fetch')->willReturn(false);
        $this->statement->method('fetchColumn')->willReturn(0);
        $this->statement->method('rowCount')->willReturn(0);

        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturn($this->statement);
        Registry::set('dbc', $db);

        $this->controller = new LanguageController();
    }

    /**
     * Restore the Registry and session.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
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
     * The language list renders session errors and statuses.
     *
     * @return void
     */
    public function testIndexRendersMessages(): void
    {
        $_SESSION['error'] = 'Something failed';
        $_SESSION['status'] = 'languageCreated';

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Languages', $output);
        $this->assertStringContainsString('Something failed', $output);
        $this->assertStringContainsString('Language has been created successfully.', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * An unknown status falls back to the generic message.
     *
     * @return void
     */
    public function testIndexRendersGenericStatus(): void
    {
        $_SESSION['status'] = 'mystery';

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Operation completed successfully.', $output);
    }

    /**
     * The create form renders for GET requests.
     *
     * @return void
     */
    public function testCreateRendersForm(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $output = $this->capture(function (): void {
            $this->controller->create();
        });

        $this->assertStringContainsString('Add Language', $output);
        $this->assertStringContainsString('name="lang_code"', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
    }

    /**
     * The edit form renders the stored language for GET requests.
     *
     * @return void
     */
    public function testEditRendersForm(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->statement = $this->createMock(PDOStatement::class);
        $this->statement->method('fetch')->willReturn(array(
            'ID' => 2,
            'lang_code' => 'ar',
            'lang_name' => 'Arabic',
            'lang_native' => 'العربية',
            'lang_locale' => 'ar_AR',
            'lang_direction' => 'rtl',
            'lang_sort' => 2,
            'lang_is_default' => 0,
            'lang_is_active' => 1,
        ));

        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturn($this->statement);
        Registry::set('dbc', $db);

        $controller = new LanguageController();

        $output = $this->capture(function () use ($controller): void {
            $controller->edit(2);
        });

        $this->assertStringContainsString('Edit Language', $output);
        $this->assertStringContainsString('Arabic', $output);
    }
}
