<?php

namespace Scriptlog\Console\Exception;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;

/**
 * Invalid arguments, options or values supplied by the operator.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Exception
 * @license  MIT
 * @version  1.0
 */
final class UsageException extends ConsoleException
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
        return ExitCode::USAGE;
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
        return 'usage';
    }
}
