<?php
/**
 * Per-API-Key Rate Limit Identity Test
 *
 * Verifies that a validated API key resolves to a stable per-key identity
 * while an unverified header value resolves to null (which makes the rate
 * limiter fall back to IP accounting). The raw header must never be used as
 * a bucket identity: a client could otherwise bypass limits by rotating it.
 *
 * @package Scriptlog\Tests
 */

require_once __DIR__ . '/../ApiTestCase.php';
require_once __DIR__ . '/../fixtures/ApiDataFixture.php';

class ApiRateLimitPerKeyTest extends ApiTestCase
{
    /**
     * Seed a valid key before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (!ApiDataFixture::isAvailable()) {
            $this->markTestSkipped('Test database unavailable');
        }

        ApiDataFixture::seed();
        unset($_SERVER['HTTP_X_API_KEY']);
    }

    /**
     * A verified key resolves to an identity derived from its database ID.
     *
     * @return void
     */
    public function testVerifiedApiKeyResolvesToDedicatedIdentity()
    {
        $apiKey = ApiDataFixture::getApiKey();
        $_SERVER['HTTP_X_API_KEY'] = $apiKey;

        $pdo = ApiDataFixture::connect();
        $stmt = $pdo->query('SELECT id FROM tbl_api_keys ORDER BY id DESC LIMIT 1');
        $keyId = (int)$stmt->fetchColumn();

        $this->assertSame('api_key:' . $keyId, \Scriptlog\Core\ApiAuth::getRateLimitIdentity());
    }

    /**
     * An arbitrary header value must not select a dedicated identity.
     *
     * @return void
     */
    public function testUnverifiedApiKeyFallsBackToIpAccounting()
    {
        $_SERVER['HTTP_X_API_KEY'] = str_repeat('x', 40);

        $this->assertNull(\Scriptlog\Core\ApiAuth::getRateLimitIdentity());
    }
}
