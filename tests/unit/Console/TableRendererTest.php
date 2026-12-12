<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Console\TableRenderer;

/**
 * Tests for the streaming table renderer.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class TableRendererTest extends TestCase
{
    /**
     * @return void
     */
    public function testRendersHeadersAndRows(): void
    {
        $stream = fopen('php://memory', 'w+');
        TableRenderer::stream($stream, array('ID', 'Title'), array(array(1, 'Hello')));
        rewind($stream);

        $rendered = stream_get_contents($stream);

        $this->assertStringContainsString('ID', $rendered);
        $this->assertStringContainsString('Title', $rendered);
        $this->assertStringContainsString('Hello', $rendered);
    }

    /**
     * @return void
     */
    public function testShrinksColumnsToTheWidthBudget(): void
    {
        $stream = fopen('php://memory', 'w+');
        TableRenderer::stream(
            $stream,
            array('Identifier', 'Description'),
            array(array('1234567890', str_repeat('long description ', 10))),
            40
        );
        rewind($stream);

        foreach (explode(PHP_EOL, trim(stream_get_contents($stream))) as $line) {
            $this->assertLessThanOrEqual(40, mb_strwidth($line, 'UTF-8'));
        }
    }

    /**
     * @return void
     */
    public function testLeavesTheTableAloneWhenTheBudgetIsTooSmall(): void
    {
        $stream = fopen('php://memory', 'w+');
        TableRenderer::stream($stream, array('A', 'B'), array(array('value', 'value')), 5);
        rewind($stream);

        $this->assertStringContainsString('value', stream_get_contents($stream));
    }
}
