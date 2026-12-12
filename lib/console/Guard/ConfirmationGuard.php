<?php

namespace Scriptlog\Console\Guard;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Requires explicit confirmation before a destructive action.
 *
 * In non-interactive mode it fails closed unless --force is present.
 *
 * @category Console
 * @package  Scriptlog\Console\Guard
 * @license  MIT
 * @version  1.0
 */
final class ConfirmationGuard implements GuardInterface
{
    /** @var string */
    private $prompt;

    /** @var resource */
    private $inputStream;

    /**
     * @param string $prompt Confirmation prompt
     * @param resource|null $inputStream Input stream
     */
    public function __construct(string $prompt, $inputStream = null)
    {
        $this->prompt = $prompt;
        $this->inputStream = is_resource($inputStream) ? $inputStream : STDIN;
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return bool
     */
    public function passes(Input $input, Output $output): bool
    {
        if ($input->hasOption('force')) {
            return true;
        }

        if ($input->hasOption('no-interaction', 'n')) {
            $output->error('Confirmation required. Re-run with --force or without --no-interaction.');
            return false;
        }

        $output->write($this->prompt . ' [y/N]: ');
        $answer = fgets($this->inputStream);
        $value = is_string($answer) ? strtolower(trim($answer)) : '';

        if ($value === 'y' || $value === 'yes') {
            return true;
        }

        $output->warning('Cancelled.');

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
