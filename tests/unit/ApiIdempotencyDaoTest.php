<?php

/**
 * ApiIdempotencyDao Unit Tests
 *
 * Tests for the API idempotency replay-state primitives:
 * - computeFingerprint(): deterministic SHA-256 over method + canonical payload
 * - computeFingerprint(): order-independent key sorting
 * - computeFingerprint(): method and payload sensitivity
 * - ApiIdempotencyDao persistence method surface
 */

use Scriptlog\Dao\ApiIdempotencyDao;

class ApiIdempotencyDaoTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return void
     */
    public function testComputeFingerprintIsDeterministic()
    {
        $fingerprintA = ApiIdempotencyDao::computeFingerprint('POST', ['post_title' => 'Hello', 'post_content' => 'World']);
        $fingerprintB = ApiIdempotencyDao::computeFingerprint('POST', ['post_title' => 'Hello', 'post_content' => 'World']);

        $this->assertSame($fingerprintA, $fingerprintB);
        $this->assertSame(64, strlen($fingerprintA));
        $this->assertTrue(ctype_xdigit($fingerprintA));
        $this->assertSame(64, strlen((string)$fingerprintB));
    }

    /**
     * @return void
     */
    public function testComputeFingerprintIsOrderIndependent()
    {
        $fingerprintA = ApiIdempotencyDao::computeFingerprint('POST', ['post_title' => 'Hello', 'post_content' => 'World']);
        $fingerprintB = ApiIdempotencyDao::computeFingerprint('POST', ['post_content' => 'World', 'post_title' => 'Hello']);

        $this->assertSame($fingerprintA, $fingerprintB);
    }

    /**
     * @return void
     */
    public function testComputeFingerprintDiffersForDifferentMethodsAndPayloads()
    {
        $postFingerprint = ApiIdempotencyDao::computeFingerprint('POST', ['post_title' => 'Hello']);
        $putFingerprint = ApiIdempotencyDao::computeFingerprint('PUT', ['post_title' => 'Hello']);
        $otherPayloadFingerprint = ApiIdempotencyDao::computeFingerprint('POST', ['post_title' => 'Different']);

        $this->assertNotSame($postFingerprint, $putFingerprint);
        $this->assertNotSame($postFingerprint, $otherPayloadFingerprint);
    }

    /**
     * @return void
     */
    public function testIdempotencyDaoHasPersistenceMethods()
    {
        $this->assertTrue(method_exists('Scriptlog\Dao\ApiIdempotencyDao', 'findByUserAndKey'));
        $this->assertTrue(method_exists('Scriptlog\Dao\ApiIdempotencyDao', 'createIdempotencyRecord'));
        $this->assertTrue(method_exists('Scriptlog\Dao\ApiIdempotencyDao', 'updateIdempotencyOutcome'));
        $this->assertTrue(method_exists('Scriptlog\Dao\ApiIdempotencyDao', 'cleanupExpired'));
    }
}
