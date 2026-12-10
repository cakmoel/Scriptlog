<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\ExportController;
use Scriptlog\Dao\UserDao;
use Scriptlog\Service\ExportService;

/**
 * Unit tests for ExportController.
 *
 * ExportService is final and resolves the database from the Registry in its
 * constructor (the Registry value is not needed for these paths). Covers the
 * export page, the no-op CRUD aliases, and every request-validation branch of
 * export() that returns before the download headers.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\ExportController
 */
class ExportControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Post snapshot.
     *
     * @var array
     */
    private $postSnapshot;

    /**
     * Mocked user DAO.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Controller under test.
     *
     * @var ExportController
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
        $this->postSnapshot = $_POST;

        $_SESSION = array();
        $_POST = array();

        $this->userDao = $this->createMock(UserDao::class);
        $this->controller = new ExportController(new ExportService($this->userDao));
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = $this->sessionSnapshot;
        $_POST = $this->postSnapshot;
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
     * The export page renders with the author list.
     *
     * @return void
     */
    public function testIndexRendersExportPage(): void
    {
        $this->userDao->method('getUsers')->willReturn(array(
            array('ID' => 1, 'user_fullname' => 'Admin', 'user_login' => 'admin', 'user_level' => 'administrator'),
        ));

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Export Content', $output);
        $this->assertStringContainsString('Admin', $output);
    }

    /**
     * The CRUD aliases all render the export page.
     *
     * @return void
     */
    public function testCrudAliasesRenderIndex(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->insert();
            $this->controller->update();
            $this->controller->remove();
        });

        $this->assertGreaterThanOrEqual(3, substr_count($output, 'Export Content'));
    }

    /**
     * A request without the export flag renders the page.
     *
     * @return void
     */
    public function testExportWithoutSubmitRendersIndex(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->export();
        });

        $this->assertStringContainsString('Export Content', $output);
    }

    /**
     * A missing CSRF field is reported.
     *
     * @return void
     */
    public function testExportRejectsMissingCsrfField(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['exportSubmit'] = '1';

        $output = $this->capture(function (): void {
            $this->controller->export();
        });

        $this->assertStringContainsString('Invalid security token', $output);
    }

    /**
     * An invalid CSRF token is reported.
     *
     * @return void
     */
    public function testExportRejectsInvalidCsrfToken(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['exportSubmit'] = '1';
        $_POST['csrf_token'] = 'bogus';

        $output = $this->capture(function (): void {
            $this->controller->export();
        });

        $this->assertStringContainsString('Invalid security token', $output);
    }

    /**
     * A missing destination is reported.
     *
     * @return void
     */
    public function testExportRejectsMissingDestination(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['exportSubmit'] = '1';
        $_POST['csrf_token'] = 'present';
        $_POST['csrfToken'] = csrf_generate_token('csrfToken');

        $output = $this->capture(function (): void {
            $this->controller->export();
        });

        $this->assertStringContainsString('Please select a destination platform', $output);
    }

    /**
     * An unknown destination is reported.
     *
     * @return void
     */
    public function testExportRejectsUnknownDestination(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['exportSubmit'] = '1';
        $_POST['csrf_token'] = 'present';
        $_POST['csrfToken'] = csrf_generate_token('csrfToken');
        $_POST['destination'] = 'medium';

        $output = $this->capture(function (): void {
            $this->controller->export();
        });

        $this->assertStringContainsString('Invalid destination platform', $output);
    }

    /**
     * A failing export is reported instead of downloaded.
     *
     * @return void
     */
    public function testExportReportsServiceFailure(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['exportSubmit'] = '1';
        $_POST['csrf_token'] = 'present';
        $_POST['csrfToken'] = csrf_generate_token('csrfToken');
        $_POST['destination'] = 'scriptlog';
        $_POST['author_id'] = '2';

        $output = $this->capture(function (): void {
            $this->controller->export();
        });

        $this->assertStringContainsString('Export Content', $output);
    }
}
