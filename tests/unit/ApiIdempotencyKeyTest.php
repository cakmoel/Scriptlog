<?php

/**
 * ApiIdempotencyKey Unit Tests
 *
 * Tests for Idempotency-Key acceptance on mutating API endpoints:
 * - getIdempotencyKey() returns null on read-only methods (GET ignored)
 * - getIdempotencyKey() returns the trimmed key on POST when present
 * - getIdempotencyKey() rejects blank keys
 * - getIdempotencyKey() rejects oversized keys
 * - ApiResponse idempotency constants
 */

use Scriptlog\Controller\ApiController;
use Scriptlog\Core\ApiAuth;
use Scriptlog\Core\ApiResponse;

class ApiIdempotencyKeyTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var array Server superglobal backup
     */
    private $serverBackup = [];

    /**
     * Backup and restore $_SERVER around each test.
     */
    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
    }

    /**
     * Restore $_SERVER after each test.
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
    }

    /**
     * Create an ApiController instance without running the HTTP bootstrap.
     *
     * @return ApiController
     */
    private function createController()
    {
        return new class extends ApiController {
            public function __construct() {}
        };
    }

    /**
     * @return void
     */
    public function testGetIdempotencyKeyReturnsNullOnGetMethodEvenWithKey()
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'order-123';

        $controller = $this->createController();

        $this->assertNull($controller->getIdempotencyKey());
    }

    /**
     * @return void
     */
    public function testGetIdempotencyKeyReturnsNullWhenHeaderAbsentOnPost()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($_SERVER['HTTP_IDEMPOTENCY_KEY']);

        $controller = $this->createController();

        $this->assertNull($controller->getIdempotencyKey());
    }

    /**
     * @return void
     */
    public function testGetIdempotencyKeyReturnsTrimmedKeyOnPost()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = '  order-123  ';

        $controller = $this->createController();

        $this->assertSame('order-123', $controller->getIdempotencyKey());
    }

    /**
     * @return void
     */
    public function testGetIdempotencyKeyRejectsBlankKey()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = '   ';

        $controller = $this->createController();

        $this->assertNull($controller->getIdempotencyKey());
    }

    /**
     * @return void
     */
    public function testGetIdempotencyKeyRejectsOversizedKey()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = str_repeat('a', ApiResponse::IDEMPOTENCY_MAX_KEY_LENGTH + 1);

        $controller = $this->createController();

        $this->assertNull($controller->getIdempotencyKey());
    }

    /**
     * @return void
     */
    public function testGetIdempotencyKeyAcceptsKeyAtMaxLength()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = str_repeat('a', ApiResponse::IDEMPOTENCY_MAX_KEY_LENGTH);

        $controller = $this->createController();

        $this->assertSame(str_repeat('a', ApiResponse::IDEMPOTENCY_MAX_KEY_LENGTH), $controller->getIdempotencyKey());
    }

    /**
     * @return void
     */
    public function testIdempotencyConstants()
    {
        $this->assertSame('Idempotency-Key', ApiResponse::IDEMPOTENCY_KEY_HEADER);
        $this->assertSame(255, ApiResponse::IDEMPOTENCY_MAX_KEY_LENGTH);
    }

    /**
     * @return void
     */
    public function testGetIdempotencyUserIdReturnsAuthenticatedUserId()
    {
        ApiAuth::setSessionUser(['ID' => 5, 'user_level' => 'administrator'], 'api_key');
        $controller = $this->createController();
        $this->assertSame(5, $controller->getIdempotencyUserId());

        ApiAuth::setSessionUser(['user_login' => 'anonymous'], 'session');
        $this->assertSame(0, $controller->getIdempotencyUserId());
    }

    /**
     * @return void
     */
    public function testFindIdempotencyRecordReturnsNullForEmptyKey()
    {
        $controller = $this->createController();

        $this->assertNull($controller->findIdempotencyRecord(''));
    }

    /**
     * @return void
     */
    public function testEvaluateIdempotencyReturnsNewWhenNoStoredRecordExists()
    {
        $controller = $this->createController();

        $this->assertSame('new', $controller->evaluateIdempotency(null, 'fingerprint-1'));
    }

    /**
     * @return void
     */
    public function testEvaluateIdempotencyReturnsReplayWhenFingerprintMatches()
    {
        $controller = $this->createController();

        $this->assertSame('replay', $controller->evaluateIdempotency(['request_fingerprint' => 'fingerprint-1'], 'fingerprint-1'));
    }

    /**
     * @return void
     */
    public function testEvaluateIdempotencyReturnsConflictWhenFingerprintDiffers()
    {
        $controller = $this->createController();

        $this->assertSame('conflict', $controller->evaluateIdempotency(['request_fingerprint' => 'fingerprint-1'], 'fingerprint-2'));
    }

    /**
     * @return void
     */
    public function testReplayIdempotentDeleteMethodExists()
    {
        $this->assertTrue(method_exists('Scriptlog\Controller\ApiController', 'replayIdempotentDelete'));
    }
}
