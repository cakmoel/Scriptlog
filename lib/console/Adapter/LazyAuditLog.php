<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\AuditLog;

/**
 * @psalm-api
 * Defers construction of an audit sink until the first record call.
 *
 * Read-only and mutating commands receive an audit guard before execution;
 * deferring the PDO connection keeps commands such as `post:list` from opening
 * a second connection during construction.
 *
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class LazyAuditLog implements AuditLog
{
    /** @var callable():AuditLog */
    private $resolver;

    /** @var AuditLog|null */
    private $resolved = null;

    /**
     * @param callable():AuditLog $resolver Builds the real audit sink on demand
     */
    public function __construct(callable $resolver)
    {
        $this->resolver = $resolver;
    }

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
        if ($this->resolved === null) {
            $resolver = $this->resolver;
            $this->resolved = $resolver();
        }

        $this->resolved->record($command, $arguments, $osUser, $cwd, $exitCode);
    }
}
