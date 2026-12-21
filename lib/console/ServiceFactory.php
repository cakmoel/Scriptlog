<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Adapter\DatabaseAuditLog;
use Scriptlog\Console\Adapter\LazyAuditLog;
use Scriptlog\Console\Contract\AuditLog;
use Scriptlog\Dao\PluginDao;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ThemeDao;
use Scriptlog\Core\AppContext;
use Scriptlog\Core\Db;
use Scriptlog\Core\DbFactory;
use Scriptlog\Service\LanguageService;
use Scriptlog\Service\NotificationService;
use Scriptlog\Service\PluginService;
use Scriptlog\Service\PostService;
use Scriptlog\Service\ConfigurationService;
use Scriptlog\Service\ThemeService;
use Scriptlog\Service\TranslationService;
use Scriptlog\Service\UserService;

/**
 * Builds first-party services from the booted AppContext.
 *
 * This is the only place where the CLI reads the service container. Commands
 * receive the resulting services through constructor injection.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class ServiceFactory
{
    /** @var AppContext Booted application context. */
    private $context;

    /**
     * @param AppContext $context Booted application context
     */
    public function __construct(AppContext $context)
    {
        $this->context = $context;
    }

    /**
     * Build a PostService from the DAOs exported by Bootstrap.
     *
     * @return PostService
     */
    public function postService(): PostService
    {
        return new PostService(
            $this->context->postDao,
            $this->context->validator,
            $this->context->sanitizer,
            $this->context->topicDao,
            $this->context->mediaDao
        );
    }

    /**
     * Build a UserService from the DAOs exported by Bootstrap.
     *
     * @return UserService
     */
    public function userService(): UserService
    {
        return new UserService(
            $this->context->userDao,
            $this->context->validator,
            $this->context->userToken,
            $this->context->sanitizer,
            null,
            $this->context->postDao
        );
    }

    /**
     * Build a ConfigurationService.
     *
     * @return ConfigurationService
     */
    public function configService(): ConfigurationService
    {
        return new ConfigurationService(
            $this->context->configDao,
            $this->context->validator,
            $this->context->sanitizer
        );
    }

    /**
     * Build a PluginService from a freshly constructed PluginDao (not exported
     * by AppContext) plus the container's validator and sanitizer.
     *
     * @return PluginService
     */
    public function pluginService(): PluginService
    {
        return new PluginService(
            new PluginDao(),
            $this->context->validator,
            $this->context->sanitizer
        );
    }

    /**
     * Return the sanitizer exported by Bootstrap.
     *
     * @return Sanitize
     */
    public function sanitizer(): Sanitize
    {
        return $this->context->sanitizer;
    }

    /**
     * Build a PluginDao. Not exported by AppContext, so constructed here.
     *
     * @return PluginDao
     */
    public function pluginDao(): PluginDao
    {
        return new PluginDao();
    }

    /**
     * Build a ThemeService from the DAOs exported by Bootstrap.
     *
     * @return ThemeService
     */
    public function themeService(): ThemeService
    {
        return new ThemeService(
            new ThemeDao(),
            $this->context->validator,
            $this->context->sanitizer
        );
    }

    /**
     * Build a LanguageService (self-constructs its DAOs).
     *
     * @return LanguageService
     */
    public function languageService(): LanguageService
    {
        return new LanguageService();
    }

    /**
     * Build a TranslationService (self-constructs its DAOs and loader).
     *
     * @return TranslationService
     */
    public function translationService(): TranslationService
    {
        return new TranslationService();
    }

    /**
     * Build a NotificationService from the ConfigurationService.
     *
     * @return NotificationService
     */
    public function notificationService(): NotificationService
    {
        return new NotificationService($this->configService());
    }

    /**
     * Build a lazy database-backed audit log.
     *
     * The PDO connection is opened only when a command is actually recorded,
     * keeping construction-time connections and minimal-tier boot costs flat.
     *
     * @return AuditLog
     */
    public function auditLog(): AuditLog
    {
        $tableName = (string) $this->context->db_prefix . 'tbl_cli_audit_log';
        $factory = $this;

        return new LazyAuditLog(static function () use ($factory, $tableName): AuditLog {
            return new DatabaseAuditLog($factory->pdo(), $tableName);
        });
    }

    /**
     * Build a PDO connection from the booted context.
     *
     * @return \PDO
     */
    public function pdo(): \PDO
    {
        $dsn = 'mysql:host=' . (string) $this->context->db_host . ';port=' . (string) $this->context->db_port
            . ';dbname=' . (string) $this->context->db_name . ';charset=utf8mb4';
        return new \PDO($dsn, (string) $this->context->db_user, (string) $this->context->db_pwd, array(
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT => 5,
        ));
    }

    /**
     * Build key rotation gateway.
     *
     * @param string $appRoot Application root
     * @return \Scriptlog\Console\Adapter\KeyRotationGatewayAdapter
     */
    public function keyRotationGateway(string $appRoot): \Scriptlog\Console\Adapter\KeyRotationGatewayAdapter
    {
        $base = rtrim($appRoot, DIRECTORY_SEPARATOR);
        $envPath = $base . DIRECTORY_SEPARATOR . '.env';
        $configPath = $base . DIRECTORY_SEPARATOR . 'config.php';

        $keyPath = $this->keyPathFromDatabase();
        if ($keyPath === '' || !is_file($keyPath)) {
            $keyPath = '';
            $envKey = getenv('DEFUSE_KEY_PATH');
            if (!is_string($envKey) || $envKey === '') {
                $envKey = isset($_ENV['DEFUSE_KEY_PATH']) && is_string($_ENV['DEFUSE_KEY_PATH'])
                    ? $_ENV['DEFUSE_KEY_PATH']
                    : '';
            }
            if ($envKey !== '') {
                $keyPath = $envKey;
            }
        }
        if ($keyPath === '' && is_file($configPath)) {
            $cfg = require $configPath;
            if (is_array($cfg) && isset($cfg['app']['defuse_key']) && is_string($cfg['app']['defuse_key'])) {
                $keyPath = $cfg['app']['defuse_key'];
            }
        }
        if ($keyPath !== '' && !$this->isAbsolutePath($keyPath)) {
            $resolved = realpath($base . DIRECTORY_SEPARATOR . $keyPath);
            $keyPath = $resolved !== false ? $resolved : $base . DIRECTORY_SEPARATOR . $keyPath;
        }

        $service = new \Scriptlog\Console\Service\KeyRotationService($this->pdo(), (string) $this->context->db_prefix, $keyPath, $configPath, $envPath);
        return new \Scriptlog\Console\Adapter\KeyRotationGatewayAdapter($service);
    }

    /**
     * Read the defuse_key_path setting the same way ScriptlogCryptonize does.
     *
     * @return string
     */
    private function keyPathFromDatabase(): string
    {
        $prefix = (string) $this->context->db_prefix;
        if ($prefix !== '' && preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1) {
            return '';
        }
        try {
            $stmt = $this->pdo()->prepare(
                'SELECT setting_value FROM `' . $prefix . "tbl_settings` WHERE setting_name = :name LIMIT 1"
            );
            $stmt->execute(array(':name' => 'defuse_key_path'));
            $value = $stmt->fetchColumn();
            return is_string($value) ? $value : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * @param string $path Filesystem path
     * @return bool
     */
    private function isAbsolutePath(string $path): bool
    {
        return $path !== '' && ($path[0] === '/' || (strlen($path) > 1 && $path[1] === ':'));
    }

    /**
     * Build DB dump gateway.
     *
     * @return \Scriptlog\Console\Adapter\PdoDumpGateway
     */
    public function dbDumpGateway(): \Scriptlog\Console\Adapter\PdoDumpGateway
    {
        $pdo = $this->pdo();
        $tables = $this->listTables($pdo);
        return new \Scriptlog\Console\Adapter\PdoDumpGateway(new \Scriptlog\Console\Service\PdoDumpDriver($pdo), $tables);
    }

    /**
     * Build import gateway.
     *
     * @return \Scriptlog\Console\Adapter\ServiceImportGateway
     */
    public function importGateway(): \Scriptlog\Console\Adapter\ServiceImportGateway
    {
        $service = new \Scriptlog\Service\MigrationService($this->context->sanitizer, $this->context->userDao);
        return new \Scriptlog\Console\Adapter\ServiceImportGateway($service);
    }

    /**
     * Build export gateway.
     *
     * @return \Scriptlog\Console\Adapter\ServiceExportGateway
     */
    public function exportGateway(): \Scriptlog\Console\Adapter\ServiceExportGateway
    {
        $service = new \Scriptlog\Service\ExportService($this->context->userDao);
        return new \Scriptlog\Console\Adapter\ServiceExportGateway($service);
    }

    /**
     * Build a SchemaMigrationService.
     *
     * @param string $appRoot Application root path
     * @return \Scriptlog\Console\Service\SchemaMigrationService
     */
    public function schemaMigrationService(string $appRoot): \Scriptlog\Console\Service\SchemaMigrationService
    {
        $pdo = $this->pdo();
        $dsn = 'mysql:host=' . (string) $this->context->db_host . ';port=' . (string) $this->context->db_port
            . ';dbname=' . (string) $this->context->db_name . ';charset=utf8mb4';
        $db = DbFactory::connect(array($dsn, (string) $this->context->db_user, (string) $this->context->db_pwd));
        if (!$db instanceof Db) {
            $db = new Db(array($dsn, (string) $this->context->db_user, (string) $this->context->db_pwd));
        }
        $db->setTablePrefix((string) $this->context->db_prefix);
        $connection = new \Scriptlog\Console\Adapter\DbSchemaConnection($db, $pdo);
        $migrationsDir = rtrim($appRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'install';
        return new \Scriptlog\Console\Service\SchemaMigrationService($connection, $migrationsDir, $appRoot);
    }

    /**
     * Build a SeedService.
     *
     * @param string $appRoot Application root path
     * @return \Scriptlog\Console\Service\SeedService
     */
    public function seedService(string $appRoot): \Scriptlog\Console\Service\SeedService
    {
        $config = array(
            'host' => (string) $this->context->db_host,
            'user' => (string) $this->context->db_user,
            'pass' => (string) $this->context->db_pwd,
            'name' => (string) $this->context->db_name,
            'port' => (string) $this->context->db_port,
            'prefix' => (string) $this->context->db_prefix,
        );
        return new \Scriptlog\Console\Service\SeedService($config, $appRoot);
    }

    /**
     * Build an InstallService.
     *
     * @param string $appRoot Application root path
     * @return \Scriptlog\Console\Service\InstallService
     */
    public function installService(string $appRoot): \Scriptlog\Console\Service\InstallService
    {
        return new \Scriptlog\Console\Service\InstallService($appRoot);
    }

    /**
     * @param \PDO $pdo Database connection
     * @return array<int,string>
     */
    private function listTables(\PDO $pdo): array
    {
        $stmt = $pdo->query("SHOW TABLES");
        if ($stmt === false) {
            return array();
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_NUM);
        $tables = array();
        foreach ($rows as $row) {
            if (isset($row[0]) && preg_match('/^[A-Za-z0-9_]+$/', (string) $row[0]) === 1) {
                $tables[] = (string) $row[0];
            }
        }
        return $tables;
    }
}
