<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Refuses execution outside the PHP CLI SAPI.
 *
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class SapiGuard implements GuardInterface
{
    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool
    {
        if (PHP_SAPI === 'cli') {
            return true;
        }

        $output->error('This command must run from the CLI SAPI.');

        return false;
    }

    /**
     * @return int
     */
    public function exitCode(): int
    {
        return ExitCode::FORBIDDEN;
    }
}
