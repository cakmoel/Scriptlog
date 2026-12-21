<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Terminal;

/**
 * Tests for terminal capability detection.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class TerminalTest extends TestCase
{
    /**
     * @return void
     */
    public function testWidthUsesColumns(): void
    {
        $this->assertSame(120, $this->makeTerminal(array('COLUMNS' => '120'))->width());
    }

    /**
     * @return void
     */
    public function testWidthFallsBackWhenColumnsIsAbsentOrUnusable(): void
    {
        $this->assertSame(80, $this->makeTerminal(array())->width());
        $this->assertSame(80, $this->makeTerminal(array('COLUMNS' => 'wide'))->width());
        $this->assertSame(80, $this->makeTerminal(array('COLUMNS' => '10'))->width());
        $this->assertSame(80, $this->makeTerminal(array('COLUMNS' => '5000'))->width());
    }

    /**
     * @return void
     */
    public function testWidthHonoursCustomFallback(): void
    {
        $this->assertSame(100, $this->makeTerminal(array())->width(100));
        $this->assertSame(20, $this->makeTerminal(array())->width(5));
    }

    /**
     * @return void
     */
    public function testMemoryStreamsAreNotTerminals(): void
    {
        $terminal = $this->makeTerminal(array());

        $this->assertFalse($terminal->isOutputTty());
        $this->assertFalse($terminal->isInteractive());
        $this->assertFalse($terminal->supportsColor());
    }

    /**
     * @return void
     */
    public function testInteractiveCanBeDisabled(): void
    {
        $terminal = $this->makeTerminal(array());

        $this->assertFalse($terminal->isInteractive(true));
        $this->assertFalse($terminal->supportsColor(true));
    }

    /**
     * @return void
     */
    public function testPosixTtyHonoursTermAndNoColor(): void
    {
        $this->assertTrue($this->makeTerminal(array(), 'Linux', true)->supportsColor());
        $this->assertFalse($this->makeTerminal(array('TERM' => 'dumb'), 'Linux', true)->supportsColor());
        $this->assertFalse($this->makeTerminal(array('NO_COLOR' => '1'), 'Linux', true)->supportsColor());
    }

    /**
     * @return void
     */
    public function testWindowsLegacyConsoleDisablesAnsi(): void
    {
        $terminal = $this->makeTerminal(array(), 'Windows', true);

        $this->assertFalse($terminal->supportsColor());
    }

    /**
     * @return array<string, array{0:array<string, string>}>
     */
    public function windowsAnsiEnvironmentProvider(): array
    {
        return array(
            'windows terminal' => array(array('WT_SESSION' => 'session-id')),
            'ansicon' => array(array('ANSICON' => '1')),
            'conemu' => array(array('ConEmuANSI' => 'ON')),
            'term program' => array(array('TERM_PROGRAM' => 'vscode')),
            'term value' => array(array('TERM' => 'xterm-256color')),
        );
    }

    /**
     * @dataProvider windowsAnsiEnvironmentProvider
     * @param array<string, string> $environment Environment values
     * @return void
     */
    public function testWindowsModernTerminalsEnableAnsi(array $environment): void
    {
        $terminal = $this->makeTerminal($environment, 'Windows', true);

        $this->assertTrue($terminal->supportsColor());
    }

    /**
     * @return void
     */
    public function testWindowsNoColorOverridesModernTerminal(): void
    {
        $terminal = $this->makeTerminal(array('WT_SESSION' => 'session-id', 'NO_COLOR' => '1'), 'Windows', true);

        $this->assertFalse($terminal->supportsColor());
    }

    /**
     * @param array<string, string> $environment Environment values
     * @param string|null $osFamily Operating-system family
     * @param bool|null $outputIsTty Explicit STDOUT TTY state
     * @return Terminal
     */
    private function makeTerminal(array $environment, ?string $osFamily = null, ?bool $outputIsTty = null): Terminal
    {
        return new Terminal(
            fopen('php://memory', 'r'),
            fopen('php://memory', 'w+'),
            fopen('php://memory', 'w+'),
            $environment,
            $osFamily,
            $outputIsTty
        );
    }
}
