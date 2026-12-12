<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * A safety check that runs before a command handles input.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
interface GuardInterface
{
    /**
     * Whether execution may continue.
     *
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool;

    /**
     * Exit code returned when the guard refuses execution.
     *
     * @return int
     */
    public function exitCode(): int;
}
