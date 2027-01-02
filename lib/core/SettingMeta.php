<?php

namespace Scriptlog\Core;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class SettingMeta
 *
 * Human-readable metadata for the known tbl_settings keys. It replaces
 * raw setting_name values in admin UI templates with a label, a
 * one-line description and task grouping.
 *
 * @category Core Class
 */
class SettingMeta
{
    /**
     * Metadata for every setting key that the general settings page renders.
     *
     * Each entry provides the label, a one-line description, whether the
     * value is a secret (rendered read-only), and the task group used
     * for ordering.
     *
     * @var array
     */
    const SETTINGS = array(
        'app_key' => array(
            'label' => 'Application Key',
            'description' => 'Secret key used for license and encryption handling.',
            'secret' => true,
            'readOnly' => true,
            'group' => 'Secret',
        ),
        'app_url' => array(
            'label' => 'Site Address (URL)',
            'description' => 'Base URL of the site.',
            'secret' => false,
            'readOnly' => false,
            'group' => 'URL',
        ),
        'site_name' => array(
            'label' => 'Site Title',
            'description' => 'Shown as the site title.',
            'secret' => false,
            'readOnly' => false,
            'group' => 'Site identity',
        ),
        'site_tagline' => array(
            'label' => 'Tagline',
            'description' => 'Short tagline under the site title.',
            'secret' => false,
            'readOnly' => false,
            'group' => 'Site identity',
        ),
        'site_description' => array(
            'label' => 'Description',
            'description' => 'Meta description of the site.',
            'secret' => false,
            'readOnly' => false,
            'group' => 'Site identity',
        ),
        'site_keywords' => array(
            'label' => 'Keywords',
            'description' => 'Comma-separated SEO keywords.',
            'secret' => false,
            'readOnly' => false,
            'group' => 'Site identity',
        ),
        'site_email' => array(
            'label' => 'Administration Email Address',
            'description' => 'Used for system notifications.',
            'secret' => false,
            'readOnly' => false,
            'group' => 'Email',
        ),
    );

    /**
     * Task group order used to group settings by task.
     *
     * @var array
     */
    const GROUP_ORDER = array('Site identity', 'URL', 'Email', 'Secret');

    /**
     * Return the metadata for a setting name.
     *
     * @param string $settingName
     * @return array|null
     */
    public static function meta($settingName)
    {
        if (!isset(self::SETTINGS[$settingName])) {
            return null;
        }

        return self::SETTINGS[$settingName];
    }

    /**
     * Return the given settings, keeping only known keys and ordering
     * them by task group.
     *
     * @param array $settings
     * @return array
     */
    public static function sortByTask(array $settings)
    {
        $ordered = array();
        foreach (self::GROUP_ORDER as $group) {
            foreach ($settings as $setting) {
                if (isset(self::SETTINGS[$setting['setting_name']])
                    && (self::SETTINGS[$setting['setting_name']]['group'] === $group)) {
                    $ordered[] = $setting;
                }
            }
        }

        return $ordered;
    }
}
