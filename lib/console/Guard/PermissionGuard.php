<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Restricts CLI mutations to an allow-listed OS user.
 *
 * An empty allow-list means the shell access boundary is trusted, matching the
 * Composer/WP-CLI model documented in the plan.
 *
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class PermissionGuard implements GuardInterface
{
    /** @var array<int, string> */
    private $allowedUsers;

    /** @var string */
    private $currentUser;

    /**
     * @param array<int, string> $allowedUsers Allowed OS user names
     * @param string|null $currentUser Current OS user name
     */
    public function __construct(array $allowedUsers = array(), ?string $currentUser = null)
    {
        $this->allowedUsers = array_values($allowedUsers);
        $this->currentUser = $currentUser !== null ? $currentUser : $this->detectCurrentUser();
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool
    {
        if ($this->allowedUsers === array()) {
            return true;
        }

        if (in_array($this->currentUser, $this->allowedUsers, true)) {
            return true;
        }

        $output->error('CLI operator is not allowed to run this command.');

        return false;
    }

    /**
     * @return int
     */
    public function exitCode(): int
    {
        return ExitCode::FORBIDDEN;
    }

    /**
     * @return string
     */
    private function detectCurrentUser(): string
    {
        $user = getenv('USER');
        if (is_string($user) && $user !== '') {
            return $user;
        }

        $name = getenv('USERNAME');
        if (is_string($name) && $name !== '') {
            return $name;
        }

        return '';
    }
}
