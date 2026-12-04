<?php

namespace Scriptlog\Dao;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class Configuration extends Dao
 *
 * @category  Dao Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Core\Dao;
use Scriptlog\Core\Sanitize;

class ConfigurationDao extends Dao
{
    private $selected;

    /**
     *
     */
    public function __construct()
    {

        parent::__construct();
    }

    /**
     * Update configuration
     *
     * @method public updateConfig()
     * @param object $sanitize
     * @param array $bind
     * @param integer $configId
     *
     */
    public function updateConfig($sanitize, $bind, $configId)
    {
        $cleanId = $this->filteringId($sanitize, $configId, 'sql');

        if (!empty($bind['setting_name'])) {
            $this->modify("tbl_settings", [

              'setting_name' => $bind['setting_name'],
              'setting_value' => $bind['setting_value']

            ], ['ID' => $cleanId]);
        }
    }

    /**
     * Delete config
     *
     * @method public deleteConfig()
     * @param integer $configId
     *
     */
    public function deleteConfig($configId, $sanitize)
    {
        $idsanitized = $this->filteringId($sanitize, $configId, 'sql');
        $this->deleteRecord("tbl_settings", ['ID' => $idsanitized]);
    }

    /**
     * Find configurations
     *
     * @method public findConfigs()
     * @param string $orderBy -- default order by ID
     * @return array
     *
     */
    public function findConfigs($orderBy = 'ID')
    {

        $sql = "SELECT ID, setting_name, setting_value FROM tbl_settings ORDER BY ':orderBy' ";

        $this->setSQL($sql);

        $configs = $this->findAll([':orderBy' => $orderBy]);

        return (empty($configs)) ?: $configs;
    }

    /**
     * Find general configurations
     *
     * @param string $orderBy
     * @param integer $limit
     * @return array
     *
     */
    public function findGeneralConfigs($orderBy = 'ID', $limit = 7)
    {
        $sql = "SELECT ID, setting_name, setting_value FROM tbl_settings ORDER BY '$orderBy' DESC LIMIT :limit ";

        $this->setSQL($sql);

        $general_configs = $this->findAll([':limit' => $limit]);

        return (empty($general_configs)) ?: $general_configs;
    }

    /**
     * findReadingConfigs
     *
     * @param string $orderBy
     * @return array
     *
     */
    public function findReadingConfigs($orderBy = 'ID')
    {
        $sql = "SELECT ID, setting_name, setting_value FROM tbl_settings WHERE ID BETWEEN 8 AND 11 ORDER BY '$orderBy' ";

        $this->setSQL($sql);

        $reading_configs = $this->findAll([]);

        return (empty($reading_configs)) ?: $reading_configs;
    }

    /**
     * Find Configuration
     *
     * @method public findConfig()
     * @param integer $id
     * @param object $sanitize
     * @return array
     *
     */
    public function findConfig($id, $sanitize)
    {

        $sql = "SELECT ID, setting_name, setting_value FROM tbl_settings WHERE ID = ':ID' ";

        $id_sanitized = $this->filteringId($sanitize, $id, 'sql');

        $this->setSQL($sql);

        $detailConfig = $this->findRow([':ID' => $id_sanitized]);

        return (empty($detailConfig)) ?: $detailConfig;
    }

    /**
     * findConfigByName
     *
     * @param string $setting_name
     * @param object $sanitize
     * @return array
     *
     */
    public function findConfigByName($setting_name, $sanitize)
    {

        $sql = "SELECT ID, setting_name, setting_value FROM tbl_settings WHERE setting_name = ? LIMIT 1";

        $name_sanitized = $this->filteringId($sanitize, $setting_name, 'xss');

        $this->setSQL($sql);

        $detailConfig = $this->findRow([$name_sanitized]);

        return (empty($detailConfig) || $detailConfig === false) ? [] : $detailConfig;
    }

    /**
     * Load several configuration values in one prepared query.
     *
     * @param array<int, string> $settingNames Setting names to load
     * @param Sanitize $sanitize Sanitizer used for each name
     * @return array<string, string> Map of setting name to stored value
     */
    public function findSettingsByNames(array $settingNames, Sanitize $sanitize): array
    {
        $names = [];

        foreach ($settingNames as $name) {
            if (!is_string($name) || trim($name, " \n\r\t\v\x00") === '') {
                continue;
            }

            $names[] = $this->filteringId($sanitize, $name, 'xss');
        }

        if ($names === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($names), '?'));
        $this->setSQL(
            "SELECT setting_name, setting_value FROM tbl_settings WHERE setting_name IN ({$placeholders})"
        );

        $rows = $this->findAll($names, \PDO::FETCH_ASSOC);
        $settings = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['setting_name'])) {
                continue;
            }

            $settings[(string)$row['setting_name']] = (string)($row['setting_value'] ?? '');
        }

        return $settings;
    }

    /**
     * Check configuration Id
     *
     * @method public checkConfigId()
     * @param integer $id
     * @param object $sanitize
     *
     */
    public function checkConfigId($id, $sanitize)
    {
        $cleanId = $this->filteringId($sanitize, $id, 'sql');
        $sql = "SELECT ID FROM tbl_settings WHERE ID = ?";
        $this->setSQL($sql);
        $stmt = $this->checkCountValue([$cleanId]);
        return $stmt > 0;
    }

    /**
     * Checking to setup
     *
     */
    public function checkToSetup()
    {
        $sql = "SELECT ID FROM tbl_settings";
        $this->setSQL($sql);
        $stmt = $this->checkCountValue();
        return $stmt < 1;
    }

    /**
     * dropDownTimezone
     *
     * @param string $selected
     *
     */
    public function dropDownTimezone($selected = null)
    {

        $name = 'timezone';

        $dropdown = '<div class="form-group">' . PHP_EOL;
        $dropdown .= '<label for="timezone">Timezone</label>' . PHP_EOL;
        $dropdown .= '<select class="form-control select2" style="width: 100%;" name="' . $name . '" id="' . $name . '">' . PHP_EOL;
        $dropdown .= '<option disabled selected>Please Select Timezone</option>' . PHP_EOL;

        $this->selected = $selected;

        $timezone_list = \DateTimeZone::listIdentifiers(\DateTimeZone::ALL);

        foreach ($timezone_list as $option) {
            $select = $this->selected === $option ? '  selected' : '';

            /*** add each option to the dropdown ***/
            $dropdown .= '<option value="' . $option . '"' . $select . '>' . $option . '</option>' . PHP_EOL;
        }

        /*** close the select ***/
        $dropdown .= '</select>' . PHP_EOL;
        $dropdown .= '</div>';

        /*** and return the completed dropdown ***/
        return $dropdown;
    }

    /**
     * Total Config records
     *
     * @param mixed $data
     * @return integer|numeric
     *
     */
    public function totalConfigRecords($data = null)
    {
        $sql = "SELECT ID FROM tbl_settings";
        $this->setSQL($sql);
        return $this->checkCountValue($data);
    }

    /**
     * Create a new configuration entry
     *
     * @param string $settingName
     * @param string $settingValue
     * @param object $sanitize
     * @return bool
     */
    public function createConfig($settingName, $settingValue, $sanitize)
    {
        $sanitizedName = $sanitize->sanitize($settingName, 'xss');
        $sanitizedValue = $sanitize->sanitize($settingValue, 'uri');

        $this->create("tbl_settings", [
          'setting_name' => $sanitizedName,
          'setting_value' => $sanitizedValue
        ]);

        return true;
    }

    /**
     * Update configuration by name
     *
     * @param string $settingName
     * @param string $settingValue
     * @param object $sanitize
     * @return bool
     */
    public function updateConfigByName($settingName, $settingValue, $sanitize)
    {
        $sanitizedName = $sanitize->sanitize($settingName, 'xss');
        $sanitizedValue = $sanitize->sanitize($settingValue, 'uri');

        $config = $this->findConfigByName($sanitizedName, $sanitize);

        if (!empty($config)) {
            $this->modify("tbl_settings", [
              'setting_value' => $sanitizedValue
            ], ['ID' => $config['ID']]);
            return true;
        }

        return false;
    }

    /**
     * Atomically increment the full-page cache generation.
     *
     * The increment is a single SQL statement, so concurrent admin actions
     * cannot lose a bump. If the setting row is missing (for example on an
     * install that has not run the migration yet), it is created with value 2
     * so the next request uses a fresh cache namespace.
     *
     * @return bool True when the generation was incremented or created
     */
    public function bumpCacheGeneration()
    {
        $sql = "UPDATE tbl_settings SET setting_value = CAST(setting_value AS UNSIGNED) + 1 WHERE setting_name = ?";

        $this->setSQL($sql);
        $statement = $this->dbc->dbQuery($sql, ['cache_generation']);

        if ($statement->rowCount() > 0) {
            return true;
        }

        $this->create("tbl_settings", [
          'setting_name' => 'cache_generation',
          'setting_value' => '2'
        ]);

        return true;
    }
}
