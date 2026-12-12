<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\AuditLog;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Records command execution to an audit log after the command runs.
 *
 * This is a post-execution hook used by AbstractCommand, not a blocking
 * pre-guard. It implements GuardInterface so it can be stored uniformly.
 *
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class AuditGuard implements GuardInterface
{
    /** @var AuditLog */
    private $auditLog;

    /** @var string */
    private $osUser;

    /**
     * @param AuditLog $auditLog Audit sink
     * @param string|null $osUser OS user name
     */
    public function __construct(AuditLog $auditLog, ?string $osUser = null)
    {
        $this->auditLog = $auditLog;
        $this->osUser = $osUser !== null ? $osUser : $this->detectCurrentUser();
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool
    {
        return true;
    }

    /**
     * @param Input $input Parsed command line
     * @param int $exitCode Command exit code
     * @return void
     */
    public function record(Input $input, int $exitCode): void
    {
        $arguments = $this->collectArguments($input);
        $cwd = getcwd();
        $this->auditLog->record($input->command(), $arguments, $this->osUser, is_string($cwd) ? $cwd : '', $exitCode);
    }

    /**
     * @param Input $input Parsed command line
     * @return array<int, string>
     */
    private function collectArguments(Input $input): array
    {
        $args = array();
        $command = $input->command();
        /** @var mixed $argvRaw */
        $argvRaw = $_SERVER['argv'] ?? array();
        $raw = is_array($argvRaw) ? array_values($argvRaw) : array();
        $seen = false;
        foreach ($raw as $token) {
            $value = is_scalar($token) ? (string) $token : '';
            if (!$seen) {
                if ($value === $command) {
                    $seen = true;
                }
                continue;
            }
            $args[] = $value;
        }

        return $args;
    }

    /**
     * @return int
     */
    public function exitCode(): int
    {
        return ExitCode::SUCCESS;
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

        return is_string($name) ? $name : '';
    }
}
