<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\PasswordSource;

/**
 * Reads secrets from a POSIX terminal with echo disabled.
 *
 * When stdin is not a TTY (a pipe or redirected file), input is already not
 * echoed by a terminal, so a single line is read directly. On Windows an
 * interactive TTY has no portable hidden-input primitive here; the source
 * refuses instead of displaying the secret, and callers fall back to a secret
 * file option.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class PosixPasswordSource implements PasswordSource
{
    /** @var resource */
    private $inputStream;

    /** @var resource */
    private $outputStream;

    /** @var string */
    private $osFamily;

    /** @var bool */
    private $interactive;

    /** @var callable(bool):bool|null */
    private $echoController;

    /**
     * @param resource|null $inputStream Secret input stream, defaults to STDIN
     * @param resource|null $outputStream Prompt stream, defaults to STDERR
     * @param string|null $osFamily PHP_OS_FAMILY override for tests
     * @param bool|null $interactive TTY override for tests
     * @param callable(bool):bool|null $echoController Echo toggle override for tests
     */
    public function __construct(
        $inputStream = null,
        $outputStream = null,
        ?string $osFamily = null,
        ?bool $interactive = null,
        ?callable $echoController = null
    ) {
        $this->inputStream = is_resource($inputStream) ? $inputStream : STDIN;
        $this->outputStream = is_resource($outputStream) ? $outputStream : STDERR;
        $this->osFamily = $osFamily !== null ? $osFamily : PHP_OS_FAMILY;
        $this->interactive = $interactive !== null ? $interactive : $this->detectTty($this->inputStream);
        $this->echoController = $echoController;
    }

    /**
     * {@inheritDoc}
     *
     * @see PasswordSource::read()
     */
    public function read(string $prompt): string
    {
        if (!$this->interactive) {
            return $this->readLine($prompt);
        }

        if (strcasecmp($this->osFamily, 'Windows') === 0) {
            throw new \RuntimeException('Hidden password prompts are not supported on this Windows terminal. Use --password-file=, --db-pass-file=, or --admin-pass-file=.');
        }

        if (!$this->setEcho(false)) {
            throw new \RuntimeException('Unable to disable terminal echo for hidden password input. Use a password file option instead.');
        }

        try {
            return $this->readLine($prompt);
        } finally {
            $this->setEcho(true);
            @fwrite($this->outputStream, PHP_EOL);
        }
    }

    /**
     * Read one line from the configured input stream.
     *
     * @param string $prompt Prompt text
     * @return string Secret value without trailing CR/LF
     */
    private function readLine(string $prompt): string
    {
        @fwrite($this->outputStream, $prompt);
        $line = fgets($this->inputStream);
        if (!is_string($line)) {
            return '';
        }

        return rtrim($line, "\r\n");
    }

    /**
     * Toggle terminal echo using constant stty arguments only.
     *
     * @param bool $enable True to restore echo
     * @return bool Whether the change succeeded
     */
    private function setEcho(bool $enable): bool
    {
        if ($this->echoController !== null) {
            return (bool) call_user_func($this->echoController, $enable);
        }

        if (!function_exists('exec')) {
            return false;
        }

        $command = $enable ? 'stty echo' : 'stty -echo';
        $output = array();
        $code = 1;
        @exec($command, $output, $code);

        return $code === 0;
    }

    /**
     * Detect whether a stream is attached to a terminal.
     *
     * @param resource $stream Stream to inspect
     * @return bool
     */
    private function detectTty($stream): bool
    {
        if (!is_resource($stream)) {
            return false;
        }

        if (function_exists('stream_isatty')) {
            return @stream_isatty($stream);
        }

        if (function_exists('posix_isatty')) {
            return @posix_isatty($stream);
        }

        return false;
    }
}
