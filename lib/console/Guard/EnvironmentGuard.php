<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Refuses mutating commands in production without explicit acknowledgement.
 *
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class EnvironmentGuard implements GuardInterface
{
    /** @var bool */
    private $development;

    /**
     * @param bool $development Whether the application is in development mode
     */
    public function __construct(bool $development)
    {
        $this->development = $development;
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool
    {
        if ($this->development) {
            return true;
        }

        if ($input->option('env') === 'production') {
            return true;
        }

        $output->error('Refusing to run a mutating command in production without --env=production.');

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
