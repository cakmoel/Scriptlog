<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Dao\ConfigurationDao;
use Scriptlog\Service\CacheVersionService;

/**
 * Unit tests for CacheVersionService.
 *
 * Verifies the transactional cache-generation bump contract: the work
 * callback runs only after a successful bump, its result is returned, and
 * any failure (bump, dependent write, or exception) yields false.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Service\CacheVersionService
 */
class CacheVersionServiceTest extends TestCase
{
    /**
     * Mocked configuration DAO.
     *
     * @var ConfigurationDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $dao;

    /**
     * Create the service with a mocked DAO.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->dao = $this->createMock(ConfigurationDao::class);
    }

    /**
     * A successful bump returns the callback result.
     *
     * @return void
     */
    public function testBumpWithinReturnsWorkResult(): void
    {
        $this->dao->method('runInTransaction')->willReturnCallback(function (callable $work) {
            return $work();
        });
        $this->dao->method('bumpCacheGeneration')->willReturn(true);

        $service = new CacheVersionService($this->dao);

        $this->assertSame('written', $service->bumpWithin(function () {
            return 'written';
        }));
    }

    /**
     * The callback runs only after the generation bump succeeded.
     *
     * @return void
     */
    public function testBumpWithinBumpsBeforeRunningWork(): void
    {
        $calls = array();

        $this->dao->method('runInTransaction')->willReturnCallback(function (callable $work) {
            return $work();
        });
        $this->dao->method('bumpCacheGeneration')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'bump';
            return true;
        });

        $service = new CacheVersionService($this->dao);
        $service->bumpWithin(function () use (&$calls) {
            $calls[] = 'work';
        });

        $this->assertSame(array('bump', 'work'), $calls);
    }

    /**
     * A failed bump aborts before the work callback runs.
     *
     * @return void
     */
    public function testBumpWithinSkipsWorkWhenBumpFails(): void
    {
        $workRan = false;

        $this->dao->method('runInTransaction')->willReturnCallback(function (callable $work) {
            return $work();
        });
        $this->dao->method('bumpCacheGeneration')->willReturn(false);

        $service = new CacheVersionService($this->dao);
        $result = $service->bumpWithin(function () use (&$workRan) {
            $workRan = true;
            return 'never';
        });

        $this->assertFalse($result);
        $this->assertFalse($workRan);
    }

    /**
     * A false result from the dependent write is treated as failure.
     *
     * @return void
     */
    public function testBumpWithinReturnsFalseWhenWorkReturnsFalse(): void
    {
        $this->dao->method('runInTransaction')->willReturnCallback(function (callable $work) {
            return $work();
        });
        $this->dao->method('bumpCacheGeneration')->willReturn(true);

        $service = new CacheVersionService($this->dao);

        $this->assertFalse($service->bumpWithin(function () {
            return false;
        }));
    }

    /**
     * An exception inside the transaction is swallowed into a false result.
     *
     * @return void
     */
    public function testBumpWithinReturnsFalseWhenWorkThrows(): void
    {
        $this->dao->method('runInTransaction')->willReturnCallback(function (callable $work) {
            return $work();
        });
        $this->dao->method('bumpCacheGeneration')->willReturn(true);

        $service = new CacheVersionService($this->dao);

        $this->assertFalse($service->bumpWithin(function () {
            throw new RuntimeException('write failed');
        }));
    }
}
