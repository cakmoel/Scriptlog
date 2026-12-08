<?php
/**
 * ScheduledPostThrottleTest
 *
 * S3: the throttled entry point checks at most once per interval, so
 * steady-state frontend hits pay zero queries. A stale timestamp still
 * delegates to publishDuePosts() (covered by ScheduledPostServiceTest).
 *
 * The stale path below uses the disabled setting so no namespaced clock
 * stub or database is needed: isEnabled() short-circuits first.
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Dao\ConfigurationDao;
use Scriptlog\Dao\PostDao;
use Scriptlog\Core\Sanitize;
use Scriptlog\Service\ScheduledPostService;

class ScheduledPostThrottleTest extends TestCase
{
    /** @var string */
    private $cacheDir;

    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->cacheDir = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR . 'scheduled_throttle_test_' . uniqid()
            . DIRECTORY_SEPARATOR;
        mkdir($this->cacheDir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->cacheDir . '*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        @rmdir($this->cacheDir);
    }

    private function makeService(ConfigurationDao $configDao, PostDao $postDao)
    {
        $sanitizer = $this->createMock(Sanitize::class);
        return new ScheduledPostService($postDao, $configDao, $sanitizer);
    }

    public function testFreshStampSkipsAllWork()
    {
        $configDao = $this->createMock(ConfigurationDao::class);
        $configDao->expects($this->never())->method('findConfigByName');
        $postDao = $this->createMock(PostDao::class);
        $postDao->expects($this->never())->method('publishDueScheduledPosts');

        touch($this->cacheDir . 'scheduled-post-check.txt');

        $service = $this->makeService($configDao, $postDao);
        $this->assertSame(0, $service->publishDuePostsThrottled($this->cacheDir, 300));
    }

    public function testStaleStampDelegatesAndRefreshesStamp()
    {
        $configDao = $this->createMock(ConfigurationDao::class);
        $configDao->method('findConfigByName')->willReturnCallback(function ($name) {
            return array('setting_name' => $name, 'setting_value' => '0');
        });
        $postDao = $this->createMock(PostDao::class);
        $postDao->expects($this->never())->method('publishDueScheduledPosts');

        $stampFile = $this->cacheDir . 'scheduled-post-check.txt';
        touch($stampFile, time() - 3600);
        clearstatcache();

        $service = $this->makeService($configDao, $postDao);
        // Disabled setting: publishDuePosts() short-circuits to 0, proving
        // the throttle delegated past the timestamp gate.
        $this->assertSame(0, $service->publishDuePostsThrottled($this->cacheDir, 300));
        $this->assertGreaterThan(time() - 60, (int)filemtime($stampFile));
    }

    public function testIntervalFloorIsSixtySeconds()
    {
        $configDao = $this->createMock(ConfigurationDao::class);
        $configDao->expects($this->never())->method('findConfigByName');
        $postDao = $this->createMock(PostDao::class);

        // Stamp 30 seconds old with a requested 1-second interval: the
        // 60-second floor must still skip.
        touch($this->cacheDir . 'scheduled-post-check.txt', time() - 30);
        clearstatcache();

        $service = $this->makeService($configDao, $postDao);
        $this->assertSame(0, $service->publishDuePostsThrottled($this->cacheDir, 1));
    }
}
