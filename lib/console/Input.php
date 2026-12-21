<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Immutable parsed command line.
 *
 * Supports long options (--name=value or --flag), clustered short options
 * (-abc), the -- end-of-options marker, and positional arguments.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class Input
{
    /** @var string Command name, or an empty string when none was given. */
    private $command;

    /** @var array<int, string> Positional arguments. */
    private $arguments;

    /** @var array<string, string|bool> Parsed options. */
    private $options;

    /** @var int Resolved verbosity level: 0 quiet, 1 normal, 2 or more verbose. */
    private $verbosity;

    /**
     * @param string $command Command name
     * @param array<int, string> $arguments Positional arguments
     * @param array<string, string|bool> $options Parsed options
     * @param int $verbosity Resolved verbosity level
     */
    private function __construct(string $command, array $arguments, array $options, int $verbosity = 1)
    {
        $this->command = $command;
        $this->arguments = $arguments;
        $this->options = $options;
        $this->verbosity = $verbosity;
    }

    /**
     * Parse an argv array.
     *
     * @param array<int, string> $argv Raw argv from the CLI SAPI
     * @return self
     */
    public static function fromArgv(array $argv): self
    {
        $verbosity = self::verbosityFromArgv($argv);
        array_shift($argv);
        $command = '';
        $arguments = array();
        $options = array();
        $endOfOptions = false;

        foreach ($argv as $token) {
            if ($endOfOptions) {
                $arguments[] = $token;
            } elseif ($token === '--') {
                $endOfOptions = true;
            } elseif (strpos($token, '--') === 0) {
                $parts = array_pad(explode('=', substr($token, 2), 2), 2, true);
                $options[(string) $parts[0]] = $parts[1];
            } elseif (strlen($token) > 1 && $token[0] === '-') {
                foreach (str_split(substr($token, 1)) as $flag) {
                    $options[$flag] = true;
                }
            } elseif ($command === '') {
                $command = $token;
            } else {
                $arguments[] = $token;
            }
        }

        return new self($command, $arguments, $options, $verbosity);
    }

    /**
     * @return string
     */
    public function command(): string
    {
        return $this->command;
    }

    /**
     * @param int $index Zero-based argument index
     * @param string|null $default Value returned when the argument is absent
     * @return string|null
     */
    public function argument(int $index, ?string $default = null): ?string
    {
        return $this->arguments[$index] ?? $default;
    }

    /**
     * Return true when any of the given option names is present.
     *
     * @param string ...$names Option names
     * @return bool
     */
    public function hasOption(string ...$names): bool
    {
        foreach ($names as $name) {
            if (isset($this->options[$name])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return a string option value, or the default for flags.
     *
     * @param string $name Option name
     * @param string|null $default Fallback value
     * @return string|null
     */
    public function option(string $name, ?string $default = null): ?string
    {
        $value = $this->options[$name] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /**
     * Resolve verbosity from raw argv tokens without requiring command parsing.
     *
     * Quiet wins over verbose. Clustered short flags count each `v` occurrence
     * (`-vv` is level 3), `--verbose` enables level 2, and `--verbose=N` maps
     * to `1 + N` so `--verbose=2` reaches trace output.
     *
     * @param array<int, string> $argv Raw argv
     * @return int 0 quiet, 1 normal, 2 or more verbose
     */
    public static function verbosityFromArgv(array $argv): int
    {
        $quiet = false;
        $verboseFlags = 0;
        $numericLevel = 1;
        $endOfOptions = false;

        foreach ($argv as $token) {
            if (!is_string($token) || $endOfOptions) {
                continue;
            }

            if ($token === '--') {
                $endOfOptions = true;
                continue;
            }

            if ($token === '-q' || $token === '--quiet') {
                $quiet = true;
                continue;
            }

            if ($token === '--verbose') {
                $verboseFlags++;
                continue;
            }

            if (strpos($token, '--verbose=') === 0) {
                $value = substr($token, strlen('--verbose='));
                if (ctype_digit($value)) {
                    $numericLevel = max($numericLevel, 1 + (int) $value);
                } else {
                    $verboseFlags++;
                }
                continue;
            }

            if (strlen($token) > 1 && $token[0] === '-' && $token[1] !== '-') {
                foreach (str_split(substr($token, 1)) as $flag) {
                    if ($flag === 'q') {
                        $quiet = true;
                    }
                    if ($flag === 'v') {
                        $verboseFlags++;
                    }
                }
            }
        }

        if ($quiet) {
            return 0;
        }

        return max($numericLevel, 1 + $verboseFlags);
    }

    /**
     * Resolve verbosity: 0 quiet, 1 normal, 2 or more verbose.
     *
     * @return int
     */
    public function verbosity(): int
    {
        return $this->verbosity;
    }

    /**
     * Whether machine-readable JSON output was requested.
     *
     * `--json` is canonical; `--format=json` is accepted as an alias so the
     * documented flag contract matches both styles.
     *
     * @return bool
     */
    public function wantsJson(): bool
    {
        return $this->hasOption('json') || $this->option('format') === 'json';
    }

    /**
     * Whether undecorated, screen-reader-friendly output was requested.
     *
     * @return bool
     */
    public function isPlain(): bool
    {
        return $this->hasOption('plain') || $this->option('format') === 'plain';
    }

    /**
     * Whether interactive prompts are allowed.
     *
     * `--no-interaction` and `-n` disable prompts so mutating commands can
     * fail closed instead of blocking a cron job or CI pipeline.
     *
     * @return bool
     */
    public function isInteractive(): bool
    {
        return !$this->hasOption('no-interaction', 'n');
    }
}
