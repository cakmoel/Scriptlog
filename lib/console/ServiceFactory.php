<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Adapter\DatabaseAuditLog;
use Scriptlog\Console\Adapter\NullAuditLog;
use Scriptlog\Console\Contract\AuditLog;
use Scriptlog\Dao\PluginDao;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ThemeDao;
use Scriptlog\Console\Guard\AuditGuard;
use Scriptlog\Console\Guard\ConfirmationGuard;
use Scriptlog\Console\Guard\DryRunGuard;
use Scriptlog\Console\Guard\EnvironmentGuard;
use Scriptlog\Console\Guard\PermissionGuard;
use Scriptlog\Console\Guard\SapiGuard;
use Scriptlog\Core\AppContext;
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
     * Build the CLI audit log.
     *
     * @return AuditLog
     */
    public function auditLog(): AuditLog
    {
        try {
            $dsn = 'mysql:host=' . (string) $this->context->db_host . ';port=' . (string) $this->context->db_port
                . ';dbname=' . (string) $this->context->db_name . ';charset=utf8mb4';
            $pdo = new \PDO($dsn, (string) $this->context->db_user, (string) $this->context->db_pwd, array(
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 3,
            ));
            $table = $this->safeTableName((string) $this->context->db_prefix . 'tbl_cli_audit_log');

            return new DatabaseAuditLog($pdo, $table);
        } catch (\Throwable $exception) {
            return new NullAuditLog();
        }
    }

    /**
     * Build standard guards for a mutating command.
     *
     * @param bool $development Whether app is in development mode
     * @param bool $requireConfirmation Whether confirmation is required
     * @return array<int, object>
     */
    public function mutatingGuards(bool $development, bool $requireConfirmation = true): array
    {
        $guards = array(
            new SapiGuard(),
            new EnvironmentGuard($development),
            new PermissionGuard(),
            new DryRunGuard(),
        );

        if ($requireConfirmation) {
            $guards[] = new ConfirmationGuard('Continue?');
        }

        $guards[] = new AuditGuard($this->auditLog());

        return $guards;
    }

    /**
     * @param string $name Table name
     * @return string
     */
    private function safeTableName(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            return 'tbl_cli_audit_log';
        }

        return $name;
    }
}
