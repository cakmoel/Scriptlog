<?php

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class ConfigurationEvent
 *
 * @category  Event Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ConfigurationDao;
use Scriptlog\Dao\UserDao;

class ConfigurationService
{
    /**
     * setting's ID
     *
     * @var integer
     */
    private $setting_id;

    /**
     * Setting name
     *
     * @var string
     */
    private $setting_name;

    /**
     * Setting Value
     *
     * @var string
     */
    private $setting_value;

    /**
     * An instance of ConfigurationDao
     *
     * @var object
     *
     */
    private $configDao;

    /**
     * An instance of formValidator
     *
     * @var object
     *
     */
    private $validator;

    /**
     * An instance of sanitizer
     *
     * @var object
     *
     */
    private $sanitizer;

    public function __construct(ConfigurationDao $configDao, FormValidator $validator, Sanitize $sanitize)
    {
        $this->configDao = $configDao;
        $this->validator = $validator;
        $this->sanitizer = $sanitize;
    }

    public function setConfigId($setting_id)
    {
        $this->setting_id = $setting_id;
    }

    public function setConfigName($setting_name)
    {
        $this->setting_name = prevent_injection($setting_name);
    }

    public function setConfigValue($setting_value)
    {
        $this->setting_value = $setting_value;
    }

    public function grabSettings($orderBy = 'ID')
    {
        return $this->configDao->findConfigs($orderBy);
    }

    public function grabGeneralSettings($orderBy = 'ID', $limit = 7)
    {
        return $this->configDao->findGeneralConfigs($orderBy, $limit);
    }

    public function grabReadingSettings($orderBy = 'ID')
    {
        return $this->configDao->findReadingConfigs($orderBy);
    }

    public function grabSettingByName($setting_name)
    {
        return $this->configDao->findConfigByName($setting_name, $this->sanitizer);
    }

    /**
     * Resolve API rate-limit settings with safe defaults.
     *
     * @param array{enabled: bool, read: int, write: int} $defaults Values used when a setting is absent
     * @return array{enabled: bool, read: int, write: int} Normalized settings
     */
    public function getApiRateLimitSettings(array $defaults): array
    {
        $stored = $this->configDao->findSettingsByNames(
            ['api_rate_limit_enabled', 'api_rate_limit_read', 'api_rate_limit_write'],
            $this->sanitizer
        );

        $enabled = $defaults['enabled'];
        if (array_key_exists('api_rate_limit_enabled', $stored)) {
            $enabled = ((int)$stored['api_rate_limit_enabled'] === 1);
        }

        $read = $defaults['read'];
        if (array_key_exists('api_rate_limit_read', $stored)) {
            $read = max(1, (int)$stored['api_rate_limit_read']);
        }

        $write = $defaults['write'];
        if (array_key_exists('api_rate_limit_write', $stored)) {
            $write = max(1, (int)$stored['api_rate_limit_write']);
        }

        return [
            'enabled' => (bool)$enabled,
            'read' => (int)$read,
            'write' => (int)$write
        ];
    }

    public function grabSetting($id)
    {
        return $this->configDao->findConfig($id, $this->sanitizer);
    }

    /**
     * addSetting
     *
     * Creates a new configuration row. The DAO sanitizes both the name and
     * the value internally.
     *
     * @return bool
     */
    public function addSetting()
    {

        $this->validator->sanitize($this->setting_name, 'string');
        $this->validator->sanitize($this->setting_value, 'string');

        return $this->configDao->createConfig(
            $this->setting_name,
            $this->setting_value,
            $this->sanitizer
        );
    }

    /**
     * modifySetting
     *
     */
    public function modifySetting()
    {

        $this->validator->sanitize($this->setting_name, 'string');

        if (!empty($this->setting_name)) {
            return $this->configDao->updateConfig($this->sanitizer, [

              'setting_name' => $this->setting_name,
              'setting_value' => $this->setting_value

            ], $this->setting_id);
        }
    }

    /**
     * removeSetting
     *
     */
    public function removeSetting()
    {

        $this->validator->sanitize($this->setting_id, 'int');

        if (!$this->configDao->findConfig($this->setting_id, $this->sanitizer)) {
            direct_page('index.php?load=settings&error=configNotFound', 404);
        }

        return $this->configDao->deleteConfig($this->setting_id, $this->sanitizer);
    }

    /**
     * timezoneIdentifierDropDown
     *
     * @param string $selected
     *
     */
    public function timezoneIdentifierDropDown($selected = "")
    {
        return $this->configDao->dropDownTimezone($selected);
    }

    /**
     * membershipDefaultRole
     *
     * @param string $selected
     * @return mixed
     *
     */
    public function membershipDefaultRoleDropDown($selected = "")
    {
        $defaultRole = class_exists('UserDao') ? new UserDao() : "";
        return $defaultRole->dropDownUserLevel($selected);
    }

    /**
     * totalSettings
     *
     * @param array|mixed $data
     *
     */
    public function totalSettings($data = null)
    {
        return $this->configDao->totalConfigRecords($data);
    }
}
