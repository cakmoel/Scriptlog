<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\AuditLog;

/**
 * Builds and attaches the safety guard chain for CLI commands.
 *
 * Read-only commands receive only the SAPI and audit guards. Mutating commands
 * add environment, operator-permission and dry-run guards; destructive
 * commands add an interactive confirmation guard before the audit hook.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class GuardFactory
{
    /** @var bool Whether the application runs in development mode. */
    private $development;

    /** @var array<int, string> Allowed OS user names; empty means trust the shell. */
    private $allowedUsers;

    /**
     * @param bool $development Application development mode
     * @param array<int, string> $allowedUsers Allowed OS operator names
     */
    public function __construct(bool $development, array $allowedUsers = array())
    {
        $this->development = $development;
        $this->allowedUsers = $this->normalizeUsers($allowedUsers);
    }

    /**
     * Build a factory from APP_DEVELOPMENT and CLI_ADMIN_USERS.
     *
     * CLI_ADMIN_USERS is a comma-separated list from the process environment
     * or the project .env file. An empty list trusts shell access, matching
     * the documented Composer/WP-CLI boundary.
     *
     * @return self
     */
    public static function fromEnvironment(): self
    {
        $development = defined('APP_DEVELOPMENT') ? (bool) APP_DEVELOPMENT : false;
        $raw = null;
        if (function_exists('scriptlog_env_get')) {
            $raw = scriptlog_env_get('CLI_ADMIN_USERS');
        }
        if (($raw === null || $raw === '') && function_exists('scriptlog_env_file_value')) {
            $raw = scriptlog_env_file_value('CLI_ADMIN_USERS');
        }

        $users = array();
        if (is_string($raw) && trim($raw, " \t\n\r\0\x0B") !== '') {
            foreach (explode(',', $raw) as $user) {
                $user = trim($user, " \t\n\r\0\x0B");
                if ($user !== '') {
                    $users[] = $user;
                }
            }
        }

        return new self($development, $users);
    }

    /**
     * Attach guards that every command needs.
     *
     * @param AbstractCommand $command Command to guard
     * @param AuditLog $auditLog Audit sink
     * @return void
     */
    public function attachReadOnly(AbstractCommand $command, AuditLog $auditLog): void
    {
        $command->setGuards(
            new SapiGuard(),
            new AuditGuard($auditLog)
        );
    }

    /**
     * Attach the full chain for mutating commands.
     *
     * @param AbstractCommand $command Command to guard
     * @param AuditLog $auditLog Audit sink
     * @param string|null $confirmationPrompt Prompt for destructive commands
     * @return void
     */
    public function attachMutation(AbstractCommand $command, AuditLog $auditLog, ?string $confirmationPrompt = null): void
    {
        $guards = array(
            new SapiGuard(),
            new EnvironmentGuard($this->development),
            new PermissionGuard($this->allowedUsers),
            new DryRunGuard(),
        );

        if ($confirmationPrompt !== null) {
            $guards[] = new ConfirmationGuard($confirmationPrompt);
        }

        $guards[] = new AuditGuard($auditLog);

        $command->setGuards(...$guards);
    }

    /**
     * @param array<int, string> $users Operator names
     * @return array<int, string>
     */
    private function normalizeUsers(array $users): array
    {
        $normalized = array();
        foreach ($users as $user) {
            $user = trim((string) $user, " \t\n\r\0\x0B");
            if ($user !== '' && !in_array($user, $normalized, true)) {
                $normalized[] = $user;
            }
        }

        return $normalized;
    }
}
