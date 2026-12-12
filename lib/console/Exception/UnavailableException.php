<?php

namespace Scriptlog\Console\Exception;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;

/**
 * A required resource such as configuration, an autoloader or the database
 * is missing or cannot be reached.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Exception
 * @license  MIT
 * @version  1.0
 */
final class UnavailableException extends ConsoleException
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
        return ExitCode::UNAVAILABLE;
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
        return 'unavailable';
    }
}
