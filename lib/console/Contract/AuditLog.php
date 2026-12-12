<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * @psalm-api
 * Port for recording CLI command execution to an audit sink.
 *
 * Implementations must not throw on best-effort logging failures in ways that
 * hide the original command result; callers decide how to handle failures.
 *
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface AuditLog
{
    /**
     * Record a CLI command execution.
     *
     * @param string $command Command name
     * @param array<int, string> $arguments Redacted argument list
     * @param string $osUser Operating-system user name
     * @param string $cwd Current working directory
     * @param int $exitCode Command exit code
     * @return void
     */
    public function record(string $command, array $arguments, string $osUser, string $cwd, int $exitCode): void;
}
