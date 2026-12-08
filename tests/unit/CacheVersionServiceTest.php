<?php

/**
 * CacheVersionServiceTest
 *
 * Unit coverage for the cache generation bump used by theme changes.
 */

use PHPUnit\Framework\TestCase;

class CacheVersionServiceTest extends TestCase
{
    /**
     * The generation bump and dependent writes share one DAO transaction.
     *
     * @return void
     */
    public function testBumpWithinRunsCallbackAfterGenerationBump(): void
    {
        $order = [];

        $dao = $this->createMock(\Scriptlog\Dao\ConfigurationDao::class);
        $dao->expects($this->once())
            ->method('runInTransaction')
            ->willReturnCallback(function (callable $work) {
                return $work();
            });
        $dao->expects($this->once())
            ->method('bumpCacheGeneration')
            ->willReturnCallback(function () use (&$order) {
                $order[] = 'bump';

                return true;
            });

        $service = new \Scriptlog\Service\CacheVersionService($dao);
        $result = $service->bumpWithin(function () use (&$order) {
            $order[] = 'write';

            return true;
        });

        $this->assertTrue($result);
        $this->assertSame(['bump', 'write'], $order);
    }

    /**
     * A failed dependent write rolls back the generation bump.
     *
     * @return void
     */
    public function testBumpWithinRollsBackWhenCallbackFails(): void
    {
        $rolledBack = false;

        $dao = $this->createMock(\Scriptlog\Dao\ConfigurationDao::class);
        $dao->method('runInTransaction')
            ->willReturnCallback(function (callable $work) use (&$rolledBack) {
                try {
                    return $work();
                } catch (\Throwable $e) {
                    $rolledBack = true;

                    throw $e;
                }
            });
        $dao->expects($this->once())
            ->method('bumpCacheGeneration')
            ->willReturn(true);

        $service = new \Scriptlog\Service\CacheVersionService($dao);

        $this->assertFalse($service->bumpWithin(function () {
            return false;
        }));
        $this->assertTrue($rolledBack);
    }

    /**
     * A failed generation bump never runs the dependent writes.
     *
     * @return void
     */
    public function testBumpWithinSkipsCallbackWhenBumpFails(): void
    {
        $callbackRan = false;

        $dao = $this->createMock(\Scriptlog\Dao\ConfigurationDao::class);
        $dao->method('runInTransaction')
            ->willReturnCallback(function (callable $work) {
                return $work();
            });
        $dao->method('bumpCacheGeneration')->willReturn(false);

        $service = new \Scriptlog\Service\CacheVersionService($dao);

        $this->assertFalse($service->bumpWithin(function () use (&$callbackRan) {
            $callbackRan = true;

            return true;
        }));
        $this->assertFalse($callbackRan);
    }

    /**
     * Database exceptions are swallowed and surfaced as a failure flag.
     *
     * @return void
     */
    public function testBumpWithinReturnsFalseWhenDaoThrows(): void
    {
        $dao = $this->createMock(\Scriptlog\Dao\ConfigurationDao::class);
        $dao->method('runInTransaction')
            ->willReturnCallback(function (callable $work) {
                return $work();
            });
        $dao->method('bumpCacheGeneration')
            ->willThrowException(new \RuntimeException('database unavailable'));

        $service = new \Scriptlog\Service\CacheVersionService($dao);

        $this->assertFalse($service->bumpWithin(function () {
            return true;
        }));
    }
}
