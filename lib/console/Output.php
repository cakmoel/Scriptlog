<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Console\TableRenderer;

/**
 * Presenter for all CLI commands.
 *
 * Data goes to STDOUT and diagnostics to STDERR. Decorations are disabled for
 * pipes, NO_COLOR, TERM=dumb and --no-ansi, and status text always carries a
 * plain-text prefix so colour is never the only signal.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class Output
{
    /** @var array<string, string> ANSI style codes. */
    private const STYLES = array(
        'red' => '31',
        'green' => '32',
        'yellow' => '33',
        'cyan' => '36',
        'bold' => '1',
        'dim' => '2',
    );

    /** @var resource Standard output stream. */
    private $stdout;

    /** @var resource Standard error stream. */
    private $stderr;

    /** @var bool Whether ANSI decoration is enabled. */
    private $ansi;

    /** @var int Verbosity level: 0 quiet, 1 normal, 2 or more verbose. */
    private $verbosity;

    /** @var int Table width applied when positive; zero leaves tables unwrapped. */
    private $width;

    /**
     * @param resource $stdout Standard output stream
     * @param resource $stderr Standard error stream
     * @param bool $ansi Whether ANSI decoration is enabled
     * @param int $verbosity Verbosity level
     * @param int $width Table width when positive; zero disables wrapping
     */
    public function __construct($stdout, $stderr, bool $ansi, int $verbosity = 1, int $width = 0)
    {
        $this->stdout = $stdout;
        $this->stderr = $stderr;
        $this->ansi = $ansi;
        $this->verbosity = $verbosity;
        $this->width = max(0, $width);
    }

    /**
     * Build an Output from the environment and raw argv.
     *
     * `--json` remains the canonical machine-readable switch; `--format=json`
     * is accepted as an alias. `--plain` and `--format=plain` force undecorated
     * output, including for screen readers and captured logs.
     *
     * @param array<int, string> $argv Raw argv
     * @param Terminal|null $terminal Terminal capabilities; detected when omitted
     * @return self
     */
    public static function fromEnvironment(array $argv, ?Terminal $terminal = null): self
    {
        $terminal = $terminal ?? Terminal::fromGlobals();
        $plain = in_array('--plain', $argv, true)
            || in_array('--format=plain', $argv, true);
        $noAnsi = in_array('--no-ansi', $argv, true);
        $ansi = !$plain && $terminal->supportsColor($noAnsi);
        $verbosity = in_array('-q', $argv, true) || in_array('--quiet', $argv, true) ? 0 : 1;

        if ($verbosity === 1 && in_array('-v', $argv, true)) {
            $verbosity = 2;
        }

        $width = $terminal->isOutputTty() ? $terminal->width() : 0;

        return new self(STDOUT, STDERR, $ansi, $verbosity, $width);
    }

    /**
     * Table width applied to rendered rows.
     *
     * @return int Zero when tables are not wrapped
     */
    public function width(): int
    {
        return $this->width;
    }

    /**
     * @return bool
     */
    public function isDecorated(): bool
    {
        return $this->ansi;
    }

    /**
     * Write raw text to STDOUT without a trailing newline.
     *
     * @param string $message Text content
     * @return void
     */
    public function write(string $message): void
    {
        if ($this->verbosity > 0) {
            @fwrite($this->stdout, $message);
        }
    }

    /**
     * Write a normal line to STDOUT.
     *
     * @param string $message Line content
     * @return void
     */
    public function line(string $message = ''): void
    {
        if ($this->verbosity > 0) {
            @fwrite($this->stdout, $message . PHP_EOL);
        }
    }

    /**
     * Report success with an OK prefix.
     *
     * @param string $message Message
     * @return void
     */
    public function success(string $message): void
    {
        $this->line($this->style('green', 'OK    ') . $message);
    }

    /**
     * Report information with an INFO prefix.
     *
     * @param string $message Message
     * @return void
     */
    public function info(string $message): void
    {
        $this->line($this->style('cyan', 'INFO  ') . $message);
    }

    /**
     * Report a warning on STDERR with a WARN prefix.
     *
     * @param string $message Message
     * @return void
     */
    public function warning(string $message): void
    {
        @fwrite($this->stderr, $this->style('yellow', 'WARN  ') . $message . PHP_EOL);
    }

    /**
     * Report an error on STDERR with an ERROR prefix.
     *
     * @param string $message Message
     * @return void
     */
    public function error(string $message): void
    {
        @fwrite($this->stderr, $this->style('red', 'ERROR ') . $message . PHP_EOL);
    }

    /**
     * Write a diagnostic line only at verbose level.
     *
     * @param string $message Message
     * @return void
     */
    public function debug(string $message): void
    {
        if ($this->verbosity > 1) {
            @fwrite($this->stderr, $this->style('dim', '[debug] ') . $message . PHP_EOL);
        }
    }

    /**
     * Write one JSON document to STDOUT.
     *
     * @param array<string, mixed> $data Data to encode
     * @return void
     */
    public function json(array $data): void
    {
        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {
            $this->error('Unable to encode JSON output.');

            return;
        }

        @fwrite($this->stdout, $json . PHP_EOL);
    }

    /**
     * Emit a JSON failure document with one structured error.
     *
     * Keeping failures in the same document as successful results means
     * automation only has to parse one stream.
     *
     * @param string $command Command name
     * @param string $type Stable error type slug
     * @param string $message Human-readable message
     * @return void
     */
    public function jsonError(string $command, string $type, string $message): void
    {
        $this->json(array(
            'schema' => 'scriptlog-cli/1',
            'command' => $command,
            'data' => array(),
            'errors' => array(
                array('type' => $type, 'message' => $message),
            ),
        ));
    }

    /**
     * Stream an aligned table to STDOUT.
     *
     * @param array<int, string> $headers Column headers
     * @param array<int, array<int, string|int>> $rows Rows
     * @return void
     */
    public function table(array $headers, array $rows): void
    {
        if ($this->verbosity === 0) {
            return;
        }

        TableRenderer::stream($this->stdout, $headers, $rows, $this->width);
    }

    /**
     * Apply an ANSI style when decoration is enabled.
     *
     * @param string $style Style name
     * @param string $text Text to style
     * @return string
     */
    public function style(string $style, string $text): string
    {
        if (!$this->ansi || !isset(self::STYLES[$style])) {
            return $text;
        }

        return "\033[" . self::STYLES[$style] . 'm' . $text . "\033[0m";
    }
}
