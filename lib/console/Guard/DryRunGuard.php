<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Exposes dry-run state to commands.
 *
 * This guard never blocks execution; commands use isActive() to skip mutations.
 *
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class DryRunGuard implements GuardInterface
{
    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool
    {
        if ($this->isActive($input)) {
            $output->debug('Dry-run mode active.');
        }

        return true;
    }

    /**
     * @param Input $input Parsed command line
     * @return bool
     */
    public function isActive(Input $input): bool
    {
        return $input->hasOption('dry-run');
    }

    /**
     * @return int
     */
    public function exitCode(): int
    {
        return ExitCode::SUCCESS;
    }
}
