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
     * @param array<string, string> $environment Environment values
     * @return Terminal
     */
    private function makeTerminal(array $environment): Terminal
    {
        return new Terminal(
            fopen('php://memory', 'r'),
            fopen('php://memory', 'w+'),
            fopen('php://memory', 'w+'),
            $environment
        );
    }
}
