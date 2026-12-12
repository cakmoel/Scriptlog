<?php

namespace Scriptlog\Console\Exception;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;

/**
 * Base failure for the CLI kernel with a stable exit code.
 *
 * Commands throw a subclass instead of duplicating exit-code mapping. The
 * kernel catches this type first, prints the message on STDERR and returns
 * exitCode() to the shell.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Exception
 * @license  MIT
 * @version  1.0
 */
class ConsoleException extends \RuntimeException
{
    /**
     * Exit code the kernel should return for this failure.
     *
     * @return int One of the ExitCode constants
     */
    public function exitCode(): int
    {
        return ExitCode::FAILURE;
    }

    /**
     * Stable slug used in the JSON errors array.
     *
     * @return string
     */
    public function errorType(): string
    {
        return 'console';
    }
}
