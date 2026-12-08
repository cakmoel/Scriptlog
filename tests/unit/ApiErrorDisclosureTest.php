<?php

/**
 * API Error Disclosure Tests
 *
 * Guards the Phase 2.1 contract: exception details are written to the server
 * log only, while clients receive fixed, generic 500 messages.
 */

class ApiErrorDisclosureTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Previous error_log destination, restored after each test.
     *
     * @var string|false
     */
    private $errorLogBackup;

    /**
     * Temporary log file created for the current test.
     *
     * @var string|null
     */
    private $temporaryLog;

    /**
     * Remember the configured error log destination.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->errorLogBackup = ini_get('error_log');
        $this->temporaryLog = null;
    }

    /**
     * Restore the error log destination and remove the temporary log file.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->errorLogBackup !== false) {
            ini_set('error_log', (string)$this->errorLogBackup);
        }

        if ($this->temporaryLog !== null && file_exists($this->temporaryLog)) {
            unlink($this->temporaryLog);
        }
    }

    /**
     * API exception details are recorded server-side with request context.
     *
     * @return void
     */
    public function testLogExceptionWritesDetailsToServerLogOnly(): void
    {
        $this->temporaryLog = tempnam(sys_get_temp_dir(), 'api-error-');
        $this->assertIsString($this->temporaryLog);
        ini_set('error_log', $this->temporaryLog);

        $exception = new \RuntimeException('secret connection string', 4321);

        ApiResponse::logException($exception, 'FETCH_ERROR', 'PostsApiController::index');

        $log = (string)file_get_contents($this->temporaryLog);

        $this->assertStringContainsString('FETCH_ERROR', $log);
        $this->assertStringContainsString('PostsApiController::index', $log);
        $this->assertStringContainsString('RuntimeException', $log);
        $this->assertStringContainsString('secret connection string', $log);
        $this->assertStringContainsString('4321', $log);
        $this->assertStringContainsString((string)$exception->getLine(), $log);
    }

    /**
     * A shared helper is available so catch blocks cannot improvise disclosure.
     *
     * @return void
     */
    public function testServerErrorHelperIsAvailable(): void
    {
        $this->assertTrue(method_exists(ApiResponse::class, 'serverError'));
    }

    /**
     * No API catch block may place exception details in a client response.
     *
     * @return void
     */
    public function testApiControllersDoNotExposeExceptionMessages(): void
    {
        $root = dirname(__DIR__, 2);
        $paths = array_merge(
            glob($root . '/lib/controller/api/*ApiController.php') ?: [],
            [$root . '/api/index.php']
        );
        $offenders = [];

        foreach ($paths as $path) {
            $source = (string)file_get_contents($path);
            $matched = preg_match_all(
                '/ApiResponse::(?:error|serverError)\([^;]*?\$e->getMessage\(\)/s',
                $source
            );

            if ($matched > 0) {
                $offenders[] = basename($path) . ' (' . $matched . ')';
            }
        }

        $this->assertSame([], $offenders, 'Exception messages found in client-facing error responses');
    }
}
