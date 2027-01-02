<?php

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

use Scriptlog\Dao\PostDao;
use Scriptlog\Dao\PrivacyPolicyDao;
use Scriptlog\Dao\TopicDao;

/**
 * Class DashboardChecklistService
 *
 * Builds the first-run dashboard checklist from data that already exists
 * (post count, topic count, site identity settings, SMTP settings and
 * privacy policy presence). The service is pure with respect to its
 * inputs: every value comes from constructor-injected collaborators.
 *
 * @category Service class
 * @license MIT
 */
class DashboardChecklistService
{
    /**
     * Cookie name prefix used to store per-item dismissal flags.
     *
     * @var string
     */
    const DISMISSED_COOKIE_PREFIX = 'scriptlog_dashboard_dismissed_';

    /**
     * PostDao instance
     *
     * @var PostDao
     */
    private $postDao;

    /**
     * TopicDao instance
     *
     * @var TopicDao
     */
    private $topicDao;

    /**
     * ConfigurationService instance
     *
     * @var ConfigurationService
     */
    private $configService;

    /**
     * PrivacyPolicyDao instance
     *
     * @var PrivacyPolicyDao
     */
    private $policyDao;

    /**
     * Constructor
     *
     * @param PostDao $postDao
     * @param TopicDao $topicDao
     * @param ConfigurationService $configService
     * @param PrivacyPolicyDao $policyDao
     */
    public function __construct(PostDao $postDao, TopicDao $topicDao, ConfigurationService $configService, PrivacyPolicyDao $policyDao)
    {
        $this->postDao = $postDao;
        $this->topicDao = $topicDao;
        $this->configService = $configService;
        $this->policyDao = $policyDao;
    }

    /**
     * Build the checklist items in a stable order.
     *
     * Each item carries its key, label, a one-line description, an
     * admin URL (null for CLI-only actions) and a done flag computed
     * from the current data.
     *
     * @return array<int, array{key: string, label: string, description: string, url: ?string, done: bool}>
     */
    public function getChecklistItems(): array
    {
        $postCount = $this->postDao->totalPostRecords();
        $topicCount = $this->topicDao->totalTopicRecords() ?: 0;
        $siteName = $this->getSettingValue('site_name');
        $siteTagline = $this->getSettingValue('site_tagline');
        $smtpHost = $this->getSettingValue('smtp_host');
        $policyExists = ($this->policyDao->findDefault() !== null);

        $items = array(
            array(
                'key' => 'first_post',
                'label' => 'Publish your first post',
                'description' => 'Create your first blog post.',
                'url' => 'index.php?load=posts',
                'done' => ($postCount > 0),
            ),
            array(
                'key' => 'first_category',
                'label' => 'Create a category',
                'description' => 'Add a category to group your posts.',
                'url' => 'index.php?load=topics',
                'done' => ($topicCount > 0),
            ),
            array(
                'key' => 'site_identity',
                'label' => 'Set site title and tagline',
                'description' => 'Give the site a title and a tagline.',
                'url' => 'index.php?load=option-general',
                'done' => ($siteName !== '' && $siteTagline !== ''),
            ),
            array(
                'key' => 'smtp',
                'label' => 'Configure email (SMTP) and send a test',
                'description' => 'Set the SMTP settings so emails can be sent.',
                'url' => 'index.php?load=option-mail',
                'done' => ($smtpHost !== ''),
            ),
            array(
                'key' => 'privacy_policy',
                'label' => 'Publish a privacy policy page',
                'description' => 'Add a privacy policy.',
                'url' => 'index.php?load=privacy-policy',
                'done' => $policyExists,
            ),
            array(
                'key' => 'backup',
                'label' => 'Download a database backup',
                'description' => 'Back up the database with the db:backup CLI command.',
                'url' => null,
                'done' => false,
            ),
        );

        return $items;
    }

    /**
     * Check whether a key belongs to a known checklist item.
     *
     * Used to validate dismissal links before a cookie is set.
     *
     * @param string $key
     * @return bool
     */
    public function isItemKey(string $key): bool
    {
        foreach ($this->getChecklistItems() as $item) {
            if ($item['key'] === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether a checklist item was dismissed via its cookie.
     *
     * @param string $key
     * @param array $cookies
     * @return bool
     */
    public function isItemDismissed(string $key, array $cookies): bool
    {
        return isset($cookies[self::DISMISSED_COOKIE_PREFIX . $key]);
    }

    /**
     * Return the checklist items that have not been dismissed.
     *
     * @param array $cookies
     * @return array<int, array>
     */
    public function getVisibleChecklistItems(array $cookies): array
    {
        $visible = array();
        foreach ($this->getChecklistItems() as $item) {
            if (!$this->isItemDismissed($item['key'], $cookies)) {
                $visible[] = $item;
            }
        }

        return $visible;
    }

    /**
     * Read a settings value by setting name.
     *
     * @param string $settingName
     * @return string
     */
    private function getSettingValue(string $settingName): string
    {
        $row = $this->configService->grabSettingByName($settingName);
        if (empty($row) || !isset($row['setting_value'])) {
            return '';
        }

        return (string) $row['setting_value'];
    }
}
