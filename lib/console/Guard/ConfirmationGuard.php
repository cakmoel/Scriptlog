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

    /** @var bool Whether this guard approved the current run. */
    private $confirmed = false;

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
        $this->confirmed = false;

        if ($input->hasOption('dry-run')) {
            return true;
        }

        if ($input->hasOption('force')) {
            $this->confirmed = true;
            return true;
        }

        if ($input->hasOption('no-interaction', 'n')) {
            $output->error('Confirmation required. Re-run with --force or without --no-interaction.');
            return false;
        }

        $output->write($this->prompt . ' [y/N]: ');
        $answer = fgets($this->inputStream);
        $value = is_string($answer) ? strtolower(trim($answer, " \t\n\r\0\x0B")) : '';

        if ($value === 'y' || $value === 'yes') {
            $this->confirmed = true;
            return true;
        }

        $output->warning('Cancelled.');

        return false;
    }

    /**
     * Whether the current execution was explicitly confirmed.
     *
     * Commands use this so an interactive "yes" succeeds while a bare direct
     * invocation without any guard still fails safely.
     *
     * @return bool
     */
    public function hasConfirmed(): bool
    {
        return $this->confirmed;
    }

    /**
     * @return int
     */
    public function exitCode(): int
    {
        return ExitCode::FORBIDDEN;
    }
}
