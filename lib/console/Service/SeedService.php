<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Exception\UnavailableException;

/**
 * Seeds default installer data (i18n, privacy policies, default settings).
 *
 * Reuses installer functions from install/include/setup.php and table
 * definitions from install/include/dbtable.php.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
class SeedService
{
    /** @var array<string, mixed> */
    private $dbConfig;

    /** @var string */
    private $appRoot;

    /**
     * @param array<string, mixed> $dbConfig Database config (host,user,pass,name,port,prefix)
     * @param string $appRoot Application root path
     */
    public function __construct(array $dbConfig, string $appRoot)
    {
        $this->dbConfig = $dbConfig;
        $this->appRoot = rtrim($appRoot, DIRECTORY_SEPARATOR);
    }

    /**
     * Seed default data.
     *
     * @param bool $dryRun Report only, do not write
     * @return array{dry_run:bool,applied:array<int,string>,skipped:array<int,string>,planned:array<int,string>}
     */
    public function seed(bool $dryRun = false): array
    {
        $prefix = (string) ($this->dbConfig['prefix'] ?? '');

        if ($dryRun) {
            return array(
                'dry_run' => true,
                'applied' => array(),
                'skipped' => array(),
                'planned' => array('i18n', 'privacy_policy', 'default_settings'),
            );
        }

        $this->requireSetupFiles();
        $link = $this->connectMysqli();
        $applied = array();
        $skipped = array();

        try {
            if (!$this->tableHasRows($link, $prefix . 'tbl_languages')) {
                if (!function_exists('install_i18n_data')) {
                    throw new UnavailableException('install_i18n_data() is not available.');
                }
                install_i18n_data($link, $prefix);
                $applied[] = 'i18n';
            } else {
                $skipped[] = 'i18n';
            }

            if (!$this->tableHasRows($link, $prefix . 'tbl_privacy_policies')) {
                if (!function_exists('install_privacy_policy_data')) {
                    throw new UnavailableException('install_privacy_policy_data() is not available.');
                }
                install_privacy_policy_data($link, $prefix);
                $applied[] = 'privacy_policy';
            } else {
                $skipped[] = 'privacy_policy';
            }

            $settingsApplied = $this->seedDefaultSettings($link, $prefix);
            if ($settingsApplied) {
                $applied[] = 'default_settings';
            } else {
                $skipped[] = 'default_settings';
            }
        } finally {
            $link->close();
        }

        return array('dry_run' => false, 'applied' => $applied, 'skipped' => $skipped, 'planned' => array());
    }

    private function requireSetupFiles(): void
    {
        $setup = $this->appRoot . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'setup.php';
        $dbtable = $this->appRoot . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'dbtable.php';
        if (!is_file($setup) || !is_file($dbtable)) {
            throw new UnavailableException('Installer files not found; cannot seed.');
        }
        require_once $dbtable;
        require_once $setup;
    }

    /**
     * @return \mysqli
     */
    private function connectMysqli(): \mysqli
    {
        if (!class_exists('mysqli')) {
            throw new UnavailableException('mysqli extension is required for db:seed.');
        }
        $host = (string) ($this->dbConfig['host'] ?? 'localhost');
        $user = (string) ($this->dbConfig['user'] ?? '');
        $pass = (string) ($this->dbConfig['pass'] ?? '');
        $name = (string) ($this->dbConfig['name'] ?? '');
        $port = (int) ($this->dbConfig['port'] ?? 3306);

        $link = @new \mysqli($host, $user, $pass, $name, $port);
        if ($link->connect_errno) {
            throw new \RuntimeException('Database connection failed: ' . $link->connect_error);
        }
        $link->set_charset('utf8mb4');
        return $link;
    }

    /**
     * @param \mysqli $link
     * @param string $table
     * @return bool
     */
    private function tableHasRows(\mysqli $link, string $table): bool
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return false;
        }
        $result = $link->query('SELECT 1 FROM `' . $table . '` LIMIT 1');
        if ($result === false) {
            return false;
        }
        $has = $result->num_rows > 0;
        $result->close();
        return $has;
    }

    /**
     * @param \mysqli $link
     * @param string $prefix
     * @return bool True if anything was inserted
     */
    private function seedDefaultSettings(\mysqli $link, string $prefix): bool
    {
        if (!function_exists('get_table_definitions')) {
            throw new UnavailableException('get_table_definitions() is not available.');
        }
        $tables = get_table_definitions($prefix);
        $inserted = false;

        $settingPairs = array(
            'lang_default' => 'en',
            'lang_available' => 'en,ar,zh,fr,ru,es,id',
            'lang_auto_detect' => '1',
            'lang_prefix_required' => '1',
            'cache_enabled' => '0',
            'cache_lifetime' => '3600',
            'cache_generation' => '1',
        );

        foreach ($settingPairs as $name => $value) {
            if ($this->settingExists($link, $prefix, $name)) {
                continue;
            }
            $stmt = $link->prepare($tables['saveSettings']);
            if ($stmt === false) {
                continue;
            }
            $stmt->bind_param('ss', $name, $value);
            $stmt->execute();
            $stmt->close();
            $inserted = true;
        }

        if (isset($tables['insertDefaultLanguage']) && !$this->tableHasRows($link, $prefix . 'tbl_languages')) {
            // languages seeded by install_i18n_data(); skip here
        }

        return $inserted;
    }

    /**
     * @param \mysqli $link
     * @param string $prefix
     * @param string $name
     * @return bool
     */
    private function settingExists(\mysqli $link, string $prefix, string $name): bool
    {
        $table = $prefix . 'tbl_settings';
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return false;
        }
        $stmt = $link->prepare('SELECT 1 FROM `' . $table . '` WHERE setting_name = ? LIMIT 1');
        if ($stmt === false) {
            return false;
        }
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $result = $stmt->get_result();
        $exists = $result !== false && $result->num_rows > 0;
        if ($result !== false) {
            $result->close();
        }
        $stmt->close();
        return $exists;
    }
}
