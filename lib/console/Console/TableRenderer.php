<?php

namespace Scriptlog\Console\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Streams aligned tables to an output stream without buffering all rows.
 *
 * Column widths are derived from the headers and the supplied rows, capped
 * at 60 characters. When a total width budget is supplied (the terminal
 * width), columns shrink evenly without dropping below four characters. Cells
 * wider than the column are truncated using mb_strwidth(), which is correct
 * for UTF-8 text.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Console
 * @license  MIT
 * @version  1.0
 */
final class TableRenderer
{
    /** @var int Maximum rendered width of a single column. */
    private const MAX_WIDTH = 60;

    /** @var int Minimum rendered width of a single column. */
    private const MIN_WIDTH = 4;

    /**
     * Write a table to the given stream, one row at a time.
     *
     * @param resource $handle Output stream
     * @param array<int, string> $headers Column headers
     * @param array<int, array<int, string|int>> $rows Rows to render
     * @param int $maxWidth Total width budget when positive; zero leaves tables unwrapped
     * @return void
     */
    public static function stream($handle, array $headers, array $rows, int $maxWidth = 0): void
    {
        $widths = array();
        foreach (array_values($headers) as $index => $header) {
            $widths[$index] = min(self::MAX_WIDTH, max(self::MIN_WIDTH, mb_strwidth((string) $header, 'UTF-8')));
        }

        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $cell) {
                if (!isset($widths[$index])) {
                    $widths[$index] = self::MIN_WIDTH;
                }
                $width = mb_strwidth((string) $cell, 'UTF-8');
                if ($width > $widths[$index] && $width <= self::MAX_WIDTH) {
                    $widths[$index] = $width;
                }
            }
        }

        if ($maxWidth > 0) {
            self::fitWidths($widths, $maxWidth);
        }

        $horizontal = '-';
        $vertical = '|';
        $rule = '+' . implode('+', array_map(static function (int $width) use ($horizontal): string {
            return str_repeat($horizontal, $width + 2);
        }, $widths)) . '+';

        @fwrite($handle, $rule . PHP_EOL);
        self::writeRow($handle, $headers, $widths, $vertical);
        @fwrite($handle, $rule . PHP_EOL);

        foreach ($rows as $row) {
            self::writeRow($handle, array_values($row), $widths, $vertical);
        }

        @fwrite($handle, $rule . PHP_EOL);
    }

    /**
     * Shrink columns until the rendered table fits the width budget.
     *
     * The rule line is sum(width) + 3 * columns + 1 characters long. If the
     * budget cannot hold the minimum column width, the table is left alone
     * rather than rendered incorrectly.
     *
     * @param array<int, int> $widths Column widths, modified in place
     * @param int $maxWidth Total width budget
     * @return void
     */
    private static function fitWidths(array &$widths, int $maxWidth): void
    {
        $columns = count($widths);
        if ($columns === 0) {
            return;
        }

        $available = $maxWidth - (3 * $columns + 1);
        if ($available < self::MIN_WIDTH * $columns) {
            return;
        }

        while (array_sum($widths) > $available) {
            $widest = 0;
            foreach ($widths as $index => $width) {
                if ($width > $widths[$widest]) {
                    $widest = $index;
                }
            }

            if ($widths[$widest] <= self::MIN_WIDTH) {
                return;
            }

            $widths[$widest]--;
        }
    }

    /**
     * Write one aligned row.
     *
     * @param resource $handle Output stream
     * @param array<int, string|int> $cells Cell values
     * @param array<int, int> $widths Column widths
     * @param string $vertical Vertical border character
     * @return void
     */
    private static function writeRow($handle, array $cells, array $widths, string $vertical): void
    {
        $parts = array();

        foreach ($widths as $index => $width) {
            $text = (string) ($cells[$index] ?? '');
            if (mb_strwidth($text, 'UTF-8') > $width) {
                $text = mb_strimwidth($text, 0, $width, '...', 'UTF-8');
            }
            $padding = max(0, $width - mb_strwidth($text, 'UTF-8'));
            $parts[] = ' ' . $text . str_repeat(' ', $padding) . ' ';
        }

        @fwrite($handle, $vertical . implode($vertical, $parts) . $vertical . PHP_EOL);
    }
}
