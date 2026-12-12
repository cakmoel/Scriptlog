<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Db;
use Scriptlog\Dao\ApiIdempotencyDao;

/**
 * Unit tests for ApiIdempotencyDao.
 *
 * The DAO is instantiated without its constructor and a mocked Db is injected.
 * Covers the canonical request fingerprint plus every persistence method.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Dao\ApiIdempotencyDao
 */
class ApiIdempotencyDaoTest extends TestCase
{
    /**
     * Mocked database wrapper.
     *
     * @var Db&\PHPUnit\Framework\MockObject\MockObject
     */
    private $dbc;

    /**
     * DAO under test.
     *
     * @var ApiIdempotencyDao
     */
    private $dao;

    /**
     * Build the DAO and inject the mocked connection.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->dbc = $this->createMock(Db::class);

        $reflection = new ReflectionClass(ApiIdempotencyDao::class);
        $this->dao = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('dbc')->setValue($this->dao, $this->dbc);
        $reflection->getProperty('prefix')->setValue($this->dao, '');
    }

    /**
     * The fingerprint is independent of payload key order.
     *
     * @return void
     */
    public function testFingerprintIsCanonical(): void
    {
        $a = ApiIdempotencyDao::computeFingerprint('POST', array('b' => 2, 'a' => array('y' => 1, 'x' => 2)));
        $b = ApiIdempotencyDao::computeFingerprint('post', array('a' => array('x' => 2, 'y' => 1), 'b' => 2));

        $this->assertSame($a, $b);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $a);
    }

    /**
     * The method and payload both affect the fingerprint.
     *
     * @return void
     */
    public function testFingerprintDependsOnMethodAndPayload(): void
    {
        $payload = array('title' => 'Hello');

        $this->assertNotSame(
            ApiIdempotencyDao::computeFingerprint('POST', $payload),
            ApiIdempotencyDao::computeFingerprint('PUT', $payload)
        );

        $this->assertNotSame(
            ApiIdempotencyDao::computeFingerprint('POST', $payload),
            ApiIdempotencyDao::computeFingerprint('POST', array('title' => 'Other'))
        );
    }

    /**
     * A stored record is returned by user and key.
     *
     * @return void
     */
    public function testFindByUserAndKeyReturnsRecord(): void
    {
        $record = array('id' => 1, 'user_id' => 2, 'idempotency_key' => 'key');
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetch')->willReturn($record);
        $this->dbc->method('dbQuery')->willReturn($stmt);

        $this->assertSame($record, $this->dao->findByUserAndKey(2, 'key'));
    }

    /**
     * A missing record is normalised to null.
     *
     * @return void
     */
    public function testFindByUserAndKeyReturnsNullWhenMissing(): void
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetch')->willReturn(false);
        $this->dbc->method('dbQuery')->willReturn($stmt);

        $this->assertNull($this->dao->findByUserAndKey(2, 'key'));
    }

    /**
     * A new record is inserted and its insert ID returned.
     *
     * @return void
     */
    public function testCreateIdempotencyRecordWithoutExpiry(): void
    {
        $this->dbc->expects($this->once())
            ->method('dbInsert')
            ->with('tbl_api_idempotency', array(
                'user_id' => 2,
                'idempotency_key' => 'key',
                'request_fingerprint' => 'fp',
                'expires_at' => null,
            ));
        $this->dbc->method('dbLastInsertId')->willReturn('42');

        $this->assertSame(42, $this->dao->createIdempotencyRecord(2, 'key', 'fp'));
    }

    /**
     * An expiry timestamp is stored as a MySQL datetime.
     *
     * @return void
     */
    public function testCreateIdempotencyRecordWithExpiry(): void
    {
        $timestamp = 1700000000;

        $this->dbc->expects($this->once())
            ->method('dbInsert')
            ->with('tbl_api_idempotency', $this->callback(function (array $data) use ($timestamp): bool {
                return $data['expires_at'] === date('Y-m-d H:i:s', $timestamp);
            }));
        $this->dbc->method('dbLastInsertId')->willReturn('7');

        $this->assertSame(7, $this->dao->createIdempotencyRecord(2, 'key', 'fp', $timestamp));
    }

    /**
     * The recorded outcome is written back to the record.
     *
     * @return void
     */
    public function testUpdateIdempotencyOutcome(): void
    {
        $this->dbc->expects($this->once())
            ->method('dbUpdate')
            ->with('tbl_api_idempotency', array(
                'response_code' => 201,
                'response_body' => '{"id":5}',
                'resource_id' => 5,
                'expires_at' => 1700000000,
            ), array('id' => 9));

        $this->dao->updateIdempotencyOutcome(9, 201, '{"id":5}', 5, 1700000000);
    }

    /**
     * Cleanup without a timestamp binds null.
     *
     * @return void
     */
    public function testCleanupExpiredWithoutTimestamp(): void
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('rowCount')->willReturn(3);

        $captured = array();
        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$captured, $stmt): PDOStatement {
                $captured = $args;
                return $stmt;
            }
        );

        $this->assertSame(3, $this->dao->cleanupExpired());
        $this->assertSame(array(null), $captured);
    }

    /**
     * Cleanup with a timestamp binds the formatted cutoff.
     *
     * @return void
     */
    public function testCleanupExpiredWithTimestamp(): void
    {
        $timestamp = 1700000000;
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('rowCount')->willReturn(0);

        $captured = array();
        $this->dbc->method('dbQuery')->willReturnCallback(
            function (string $sql, array $args = array()) use (&$captured, $stmt): PDOStatement {
                $captured = $args;
                return $stmt;
            }
        );

        $this->assertSame(0, $this->dao->cleanupExpired($timestamp));
        $this->assertSame(array(date('Y-m-d H:i:s', $timestamp)), $captured);
    }
}
