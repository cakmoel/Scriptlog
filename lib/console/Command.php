<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Contract implemented by every CLI command.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
interface Command
{
    /**
     * One-line description shown by the help command.
     *
     * @return string
     */
    public function description(): string;

    /**
     * One-line usage synopsis shown by --help.
     *
     * @return string
     */
    public function usage(): string;

    /**
     * Execute the command.
     *
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int One of the ExitCode constants
     */
    public function execute(Input $input, Output $output): int;
}
