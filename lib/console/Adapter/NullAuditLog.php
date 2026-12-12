<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\AuditLog;

/**
 * @psalm-api
 * No-op audit log used when auditing is disabled or unavailable.
 *
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class NullAuditLog implements AuditLog
{
    /**
     * @param string $command Command name
     * @param array<int, string> $arguments Redacted argument list
     * @param string $osUser Operating-system user name
     * @param string $cwd Current working directory
     * @param int $exitCode Command exit code
     * @return void
     */
    public function record(string $command, array $arguments, string $osUser, string $cwd, int $exitCode): void
    {
        // Intentionally empty.
    }
}
