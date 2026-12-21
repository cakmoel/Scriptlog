<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\PasswordSource;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\Input;

/**
 * Resolves secrets from a file option or an interactive PasswordSource.
 *
 * Passwords are never accepted as argv values. A supplied file option always
 * wins; otherwise an interactive source is used unless --no-interaction was
 * given, in which case the command fails closed with a usage error.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
final class SecretReader
{
    /** @var PasswordSource|null */
    private $passwords;

    /**
     * @param PasswordSource|null $passwords Interactive password source
     */
    public function __construct(?PasswordSource $passwords = null)
    {
        $this->passwords = $passwords;
    }

    /**
     * Read a secret from --<file-option>= or an interactive prompt.
     *
     * @param Input $input Parsed command line
     * @param string $fileOption File option name without leading dashes
     * @param string $prompt Interactive prompt
     * @param bool $required Whether a non-empty secret is required
     * @return string Secret value, or an empty string when optional and absent
     * @throws UsageException When the secret is missing, unreadable, or prompts are disabled
     */
    public function read(Input $input, string $fileOption, string $prompt, bool $required = true): string
    {
        $path = $input->option($fileOption);
        if ($path !== null && $path !== '') {
            $secret = $this->readFile($path, $fileOption);
            if ($required && $secret === '') {
                throw new UsageException('Secret file is empty: --' . $fileOption);
            }

            return $secret;
        }

        if (!$required) {
            return '';
        }

        if (!$input->isInteractive()) {
            throw new UsageException('--' . $fileOption . '= is required in non-interactive mode. Do not pass secrets as argv.');
        }

        if ($this->passwords === null) {
            throw new UsageException('--' . $fileOption . '= is required. Do not pass secrets as argv.');
        }

        try {
            $secret = $this->passwords->read($prompt);
        } catch (\RuntimeException $exception) {
            throw new UsageException($exception->getMessage());
        }

        if ($secret === '') {
            throw new UsageException('Password is empty.');
        }

        return $secret;
    }

    /**
     * Read and normalize a secret file.
     *
     * @param string $path File path
     * @param string $fileOption Option name for error messages
     * @return string File contents without trailing CR/LF
     * @throws UsageException When the path or file is invalid
     */
    private function readFile(string $path, string $fileOption): string
    {
        if (strpos($path, "\0") !== false) {
            throw new UsageException('Invalid --' . $fileOption . ' path.');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new UsageException('Secret file not readable: --' . $fileOption);
        }

        $value = file_get_contents($path);
        if (!is_string($value)) {
            throw new UsageException('Could not read secret file: --' . $fileOption);
        }

        return rtrim($value, "\r\n");
    }
}
