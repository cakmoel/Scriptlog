<?php

namespace Scriptlog\Console\Exception;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;

/**
 * Refusal caused by permissions, environment or a safety guard.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Exception
 * @license  MIT
 * @version  1.0
 */
final class PermissionException extends ConsoleException
{
    /**
     * {@inheritDoc}
     *
     * @see ConsoleException::exitCode()
     *
     * @return int
     */
    public function exitCode(): int
    {
        return ExitCode::FORBIDDEN;
    }

    /**
     * {@inheritDoc}
     *
     * @see ConsoleException::errorType()
     *
     * @return string
     */
    public function errorType(): string
    {
        return 'permission';
    }
}
