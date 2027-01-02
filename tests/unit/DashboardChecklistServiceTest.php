<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Dao\PostDao;
use Scriptlog\Dao\PrivacyPolicyDao;
use Scriptlog\Dao\TopicDao;
use Scriptlog\Service\ConfigurationService;
use Scriptlog\Service\DashboardChecklistService;

/**
 * Unit tests for DashboardChecklistService.
 *
 * The service turns existing data (post count, topic count, site
 * identity settings, SMTP settings and privacy policy presence) into a
 * first-run checklist. Tests mock the service collaborators so no
 * database is required.
 *
 * @coversDefaultClass Scriptlog\Service\DashboardChecklistService
 */
class DashboardChecklistServiceTest extends TestCase
{
    /**
     * Post count reported by the mocked PostDao.
     *
     * @var int
     */
    private $postCount = 0;

    /**
     * Topic count reported by the mocked TopicDao (null means "unknown").
     *
     * @var int|null
     */
    private $topicCount;

    /**
     * Whether a default privacy policy exists.
     *
     * @var bool
     */
    private $policyExists = false;

    /**
     * Site identity settings returned by the mocked ConfigurationService.
     *
     * @var array
     */
    private $settings = array();

    /**
     * Mocked PostDao.
     *
     * @var PostDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $postDao;

    /**
     * Mocked TopicDao.
     *
     * @var TopicDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $topicDao;

    /**
     * Mocked ConfigurationService.
     *
     * @var ConfigurationService&\PHPUnit\Framework\MockObject\MockObject
     */
    private $configService;

    /**
     * Mocked PrivacyPolicyDao.
     *
     * @var PrivacyPolicyDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $policyDao;

    /**
     * Create the mocked collaborators with callback-based stubs.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->topicCount = null;
        $this->settings = array();

        $this->postDao = $this->createMock(PostDao::class);
        $this->topicDao = $this->createMock(TopicDao::class);
        $this->configService = $this->createMock(ConfigurationService::class);
        $this->policyDao = $this->createMock(PrivacyPolicyDao::class);

        $this->postDao->method('totalPostRecords')->willReturnCallback(function () {
            return $this->postCount;
        });
        $this->topicDao->method('totalTopicRecords')->willReturnCallback(function () {
            return $this->topicCount;
        });
        $this->configService->method('grabSettingByName')->willReturnCallback(
            function ($settingName) {
                return isset($this->settings[$settingName]) ? $this->settings[$settingName] : array();
            }
        );
        $this->policyDao->method('findDefault')->willReturnCallback(function () {
            return $this->policyExists ? array('ID' => 1, 'locale' => 'en') : null;
        });
    }

    /**
     * Build the service under test with the mocked collaborators.
     *
     * @return DashboardChecklistService
     */
    private function buildService(): DashboardChecklistService
    {
        return new DashboardChecklistService(
            $this->postDao,
            $this->topicDao,
            $this->configService,
            $this->policyDao
        );
    }

    /**
     * getChecklistItems() returns the six planned items in order.
     *
     * @return void
     */
    public function testGetChecklistItemsReturnsSixItemsInOrder(): void
    {
        $service = $this->buildService();

        $items = $service->getChecklistItems();

        $this->assertCount(6, $items);
        $this->assertSame(
            array('first_post', 'first_category', 'site_identity', 'smtp', 'privacy_policy', 'backup'),
            array_map(function ($item) {
                return $item['key'];
            }, $items)
        );
    }

    /**
     * getChecklistItems() marks first_post done only when posts exist.
     *
     * @return void
     */
    public function testFirstPostDoneWhenPostsExist(): void
    {
        $this->postCount = 3;

        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertTrue($items[0]['done']);
        $this->assertSame('index.php?load=posts', $items[0]['url']);
    }

    /**
     * getChecklistItems() keeps first_post undone when there are no posts.
     *
     * @return void
     */
    public function testFirstPostNotDoneWithoutPosts(): void
    {
        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertFalse($items[0]['done']);
    }

    /**
     * getChecklistItems() marks first_category done only when topics exist.
     *
     * @return void
     */
    public function testFirstCategoryDoneWhenTopicsExist(): void
    {
        $this->topicCount = 2;

        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertTrue($items[1]['done']);
        $this->assertSame('index.php?load=topics', $items[1]['url']);
    }

    /**
     * getChecklistItems() marks first_category undone when the topic count is null.
     *
     * @return void
     */
    public function testFirstCategoryNotDoneWithNullTopicCount(): void
    {
        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertFalse($items[1]['done']);
    }

    /**
     * getChecklistItems() requires both site name and tagline for site_identity.
     *
     * @return void
     */
    public function testSiteIdentityDoneOnlyWithNameAndTagline(): void
    {
        $service = $this->buildService();
        $items = $service->getChecklistItems();
        $this->assertFalse($items[2]['done']);

        $this->settings['site_name'] = array('setting_name' => 'site_name', 'setting_value' => 'My Blog');
        $this->settings['site_tagline'] = array('setting_name' => 'site_tagline', 'setting_value' => 'A blog');
        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertTrue($items[2]['done']);
        $this->assertSame('index.php?load=option-general', $items[2]['url']);
    }

    /**
     * getChecklistItems() marks smtp done when an SMTP host is configured.
     *
     * @return void
     */
    public function testSmtpDoneWhenHostConfigured(): void
    {
        $this->settings['smtp_host'] = array('setting_name' => 'smtp_host', 'setting_value' => 'smtp.example.com');

        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertTrue($items[3]['done']);
        $this->assertSame('index.php?load=option-mail', $items[3]['url']);
    }

    /**
     * getChecklistItems() marks privacy_policy done only when a default policy exists.
     *
     * @return void
     */
    public function testPrivacyPolicyDoneWhenDefaultPolicyExists(): void
    {
        $this->policyExists = true;

        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertTrue($items[4]['done']);
        $this->assertSame('index.php?load=privacy-policy', $items[4]['url']);
    }

    /**
     * The backup item has no admin URL (CLI command) and is never done.
     *
     * @return void
     */
    public function testBackupItemHasNoUrlAndIsNotDone(): void
    {
        $service = $this->buildService();
        $items = $service->getChecklistItems();

        $this->assertSame('backup', $items[5]['key']);
        $this->assertNull($items[5]['url']);
        $this->assertFalse($items[5]['done']);
    }

    /**
     * isItemKey() accepts only known checklist keys.
     *
     * @return void
     */
    public function testIsItemKeyAcceptsKnownKeysOnly(): void
    {
        $service = $this->buildService();

        $this->assertTrue($service->isItemKey('first_post'));
        $this->assertTrue($service->isItemKey('backup'));
        $this->assertFalse($service->isItemKey('unknown_item'));
    }

    /**
     * isItemDismissed() reports dismissal per item key.
     *
     * @return void
     */
    public function testIsItemDismissed(): void
    {
        $service = $this->buildService();

        $this->assertFalse($service->isItemDismissed('first_post', array()));
        $this->assertTrue($service->isItemDismissed('first_post', array('scriptlog_dashboard_dismissed_first_post' => '1')));
        $this->assertFalse($service->isItemDismissed('first_category', array('scriptlog_dashboard_dismissed_first_post' => '1')));
    }

    /**
     * getVisibleChecklistItems() hides dismissed items only.
     *
     * @return void
     */
    public function testGetVisibleChecklistItemsFiltersDismissedItems(): void
    {
        $service = $this->buildService();
        $cookies = array(
            'scriptlog_dashboard_dismissed_first_post' => '1',
        );

        $items = $service->getVisibleChecklistItems($cookies);

        $this->assertSame(
            array('first_category', 'site_identity', 'smtp', 'privacy_policy', 'backup'),
            array_map(function ($item) {
                return $item['key'];
            }, $items)
        );
    }
}
