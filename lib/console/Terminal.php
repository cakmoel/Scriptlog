<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Read-only view of the terminal capabilities used by the presenter.
 *
 * The object is a value object: it never reads globals after construction, so
 * tests can pass explicit streams and an explicit environment. fromGlobals()
 * is the only place that touches STDIN/STDOUT/STDERR or getenv().
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class Terminal
{
    /** @var int Width assumed when COLUMNS is absent or unusable. */
    private const DEFAULT_WIDTH = 80;

    /** @var int Smallest width worth honouring. */
    private const MIN_WIDTH = 20;

    /** @var int Largest width worth honouring. */
    private const MAX_WIDTH = 1000;

    /** @var resource Standard input stream. */
    private $stdin;

    /** @var resource Standard output stream. */
    private $stdout;

    /** @var resource Standard error stream. */
    private $stderr;

    /** @var array<string, string> Relevant environment values. */
    private $environment;

    /**
     * @param resource $stdin Standard input stream
     * @param resource $stdout Standard output stream
     * @param resource $stderr Standard error stream
     * @param array<string, string> $environment Environment values to inspect
     */
    public function __construct($stdin, $stdout, $stderr, array $environment = array())
    {
        $this->stdin = $stdin;
        $this->stdout = $stdout;
        $this->stderr = $stderr;
        $this->environment = $environment;
    }

    /**
     * Build a Terminal from the current process streams and environment.
     *
     * @return self
     */
    public static function fromGlobals(): self
    {
        $environment = array();

        foreach (array('NO_COLOR', 'TERM', 'COLUMNS') as $name) {
            $value = getenv($name);
            if ($value !== false) {
                $environment[$name] = $value;
            }
        }

        return new self(STDIN, STDOUT, STDERR, $environment);
    }

    /**
     * Whether an interactive prompt is safe to show.
     *
     * @param bool $disabled True when --no-interaction was requested
     * @return bool
     */
    public function isInteractive(bool $disabled = false): bool
    {
        return !$disabled && $this->isTty($this->stdin) && $this->isTty($this->stdout);
    }

    /**
     * Whether STDOUT is attached to a terminal.
     *
     * @return bool
     */
    public function isOutputTty(): bool
    {
        return $this->isTty($this->stdout);
    }

    /**
     * Whether ANSI decoration may be emitted.
     *
     * @param bool $disabled True when --no-ansi or --plain was requested
     * @return bool
     */
    public function supportsColor(bool $disabled = false): bool
    {
        if ($disabled || !$this->isOutputTty()) {
            return false;
        }

        if (isset($this->environment['NO_COLOR'])) {
            return false;
        }

        return strtolower($this->environment['TERM'] ?? '') !== 'dumb';
    }

    /**
     * Usable output width in characters.
     *
     * COLUMNS is honoured when it is a sane number; otherwise a conservative
     * fallback keeps tables readable in cron jobs and CI logs.
     *
     * @param int $fallback Width used when COLUMNS is absent or unusable
     * @return int
     */
    public function width(int $fallback = self::DEFAULT_WIDTH): int
    {
        $fallback = max(self::MIN_WIDTH, min(self::MAX_WIDTH, $fallback));
        $columns = $this->environment['COLUMNS'] ?? '';

        if (!ctype_digit($columns)) {
            return $fallback;
        }

        $width = (int) $columns;
        if ($width < self::MIN_WIDTH || $width > self::MAX_WIDTH) {
            return $fallback;
        }

        return $width;
    }

    /**
     * @return resource
     */
    public function stdout()
    {
        return $this->stdout;
    }

    /**
     * @return resource
     */
    public function stderr()
    {
        return $this->stderr;
    }

    /**
     * Detect whether a stream is a terminal without requiring ext-posix.
     *
     * @param resource $stream Stream to inspect
     * @return bool
     */
    private function isTty($stream): bool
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
