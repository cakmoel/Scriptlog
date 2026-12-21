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

    /** @var string Operating-system family, used for Windows VT detection. */
    private $osFamily;

    /** @var bool|null Explicit STDOUT TTY override for capability tests. */
    private $outputIsTtyOverride;

    /**
     * @param resource $stdin Standard input stream
     * @param resource $stdout Standard output stream
     * @param resource $stderr Standard error stream
     * @param array<string, string> $environment Environment values to inspect
     * @param string|null $osFamily Operating-system family; detected when omitted
     * @param bool|null $outputIsTty Explicit STDOUT TTY state; detected when omitted
     */
    public function __construct(
        $stdin,
        $stdout,
        $stderr,
        array $environment = array(),
        ?string $osFamily = null,
        ?bool $outputIsTty = null
    ) {
        $this->stdin = $stdin;
        $this->stdout = $stdout;
        $this->stderr = $stderr;
        $this->environment = $environment;
        $this->osFamily = $osFamily !== null ? $osFamily : PHP_OS_FAMILY;
        $this->outputIsTtyOverride = $outputIsTty;
    }

    /**
     * Build a Terminal from the current process streams and environment.
     *
     * @return self
     */
    public static function fromGlobals(): self
    {
        $environment = array();

        foreach (array('NO_COLOR', 'TERM', 'COLUMNS', 'WT_SESSION', 'ANSICON', 'ConEmuANSI', 'TERM_PROGRAM') as $name) {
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
        if ($this->outputIsTtyOverride !== null) {
            return $this->outputIsTtyOverride;
        }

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

        $term = strtolower(trim($this->environment['TERM'] ?? '', " \t\n\r\0\x0B"));
        if ($term === 'dumb') {
            return false;
        }

        if (strcasecmp($this->osFamily, 'Windows') === 0 && !$this->windowsSupportsAnsi($term)) {
            return false;
        }

        return true;
    }

    /**
     * Whether a Windows console can render ANSI/VT sequences.
     *
     * Modern terminals advertise themselves through environment variables or
     * accept VT mode through PHP's Windows console helper. A legacy console
     * returns false so the presenter falls back to undecorated output instead
     * of printing raw escape sequences.
     *
     * @param string $term Lowercased TERM value
     * @return bool
     */
    private function windowsSupportsAnsi(string $term): bool
    {
        if ($term !== '') {
            return true;
        }

        if (isset($this->environment['WT_SESSION']) && $this->environment['WT_SESSION'] !== '') {
            return true;
        }

        if (isset($this->environment['ANSICON']) && $this->environment['ANSICON'] !== '') {
            return true;
        }

        if (isset($this->environment['ConEmuANSI'])
            && strcasecmp($this->environment['ConEmuANSI'], 'ON') === 0
        ) {
            return true;
        }

        if (isset($this->environment['TERM_PROGRAM']) && $this->environment['TERM_PROGRAM'] !== '') {
            return true;
        }

        if ($this->outputIsTtyOverride === null && function_exists('sapi_windows_vt100_support')) {
            return @sapi_windows_vt100_support($this->stdout, true);
        }

        return false;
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
