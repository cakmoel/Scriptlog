<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use PDO;

/**
 * Pure-PDO database dump/restore driver.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
final class PdoDumpDriver implements DatabaseDumpDriver
{
    /** @var PDO */
    private $pdo;

    /**
     * @param PDO $pdo Database connection
     */
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @param array<int,string> $tables Table names
     * @param string $output Output path
     * @return void
     */
    public function dump(array $tables, string $output): void
    {
        $fh = fopen($output, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Cannot open dump output: ' . $output);
        }
        try {
            fwrite($fh, "-- Scriptlog PDO dump\nSET FOREIGN_KEY_CHECKS=0;\n\n");
            foreach ($tables as $table) {
                $safe = $this->safeName($table);
                $create = $this->showCreate($safe);
                if ($create !== '') {
                    fwrite($fh, "DROP TABLE IF EXISTS `" . $safe . "`;\n" . $create . ";\n\n");
                }
                $this->dumpRows($fh, $safe);
            }
            fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($fh);
        }
    }

    /**
     * @param string $file SQL file path
     * @return void
     */
    public function restore(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new \RuntimeException('Cannot read SQL file: ' . $file);
        }
        if (strtolower((string) pathinfo($file, PATHINFO_EXTENSION)) === 'gz') {
            $sql = $this->readGzip($file);
        } else {
            $sql = file_get_contents($file);
            if (!is_string($sql)) {
                throw new \RuntimeException('Cannot read SQL file: ' . $file);
            }
        }
        try { $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0'); } catch (\Throwable $e) { /* sqlite/test */ }
        foreach ($this->splitStatements($sql) as $statement) {
            $trim = trim($statement);
            if ($trim === '') {
                continue;
            }
            try {
                $this->pdo->exec($trim);
            } catch (\Throwable $e) {
                // SQLite and other test drivers do not support MySQL's
                // session-level foreign key toggle.
                if (stripos($trim, 'SET FOREIGN_KEY_CHECKS') === 0) {
                    continue;
                }
                throw $e;
            }
        }
        try { $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1'); } catch (\Throwable $e) { /* sqlite/test */ }
    }

    /**
     * @param string $file Gzip SQL file path
     * @return string
     */
    private function readGzip(string $file): string
    {
        if (!function_exists('gzopen')) {
            throw new \RuntimeException('Gzip support is not available in this PHP build.');
        }
        $handle = @gzopen($file, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open gzip SQL file: ' . $file);
        }
        $sql = '';
        try {
            while (!gzeof($handle)) {
                $chunk = gzread($handle, 8192);
                if ($chunk === false) {
                    throw new \RuntimeException('Failed to read gzip SQL file: ' . $file);
                }
                $sql .= $chunk;
            }
        } finally {
            gzclose($handle);
        }
        return $sql;
    }

    /**
     * @return string
     */
    public function describe(): string
    {
        return 'pdo';
    }

    /**
     * @param resource $fh File handle
     * @param string $table Table name
     * @return void
     */
    private function dumpRows($fh, string $table): void
    {
        $stmt = $this->pdo->query('SELECT * FROM `' . $table . '`');
        if ($stmt === false) {
            return;
        }
        $count = 0;
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $cols = array();
            $vals = array();
            foreach ($row as $col => $val) {
                $cols[] = '`' . $this->safeName($col) . '`';
                $vals[] = $this->quote($val);
            }
            fwrite($fh, 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n");
            $count++;
            if ($count % 500 === 0) {
                gc_collect_cycles();
            }
        }
        if ($count > 0) {
            fwrite($fh, "\n");
        }
    }

    /**
     * @param string $table Table name
     * @return string
     */
    private function showCreate(string $table): string
    {
        try {
            $stmt = $this->pdo->query('SHOW CREATE TABLE `' . $table . '`');
            if ($stmt === false) {
                return '';
            }
            $row = $stmt->fetch(PDO::FETCH_NUM);
            if (is_array($row) && isset($row[1])) {
                return (string) $row[1];
            }
        } catch (\Throwable $e) {
            // SQLite fallback for tests.
            try {
                $stmt = $this->pdo->prepare("SELECT sql FROM sqlite_master WHERE type='table' AND name = :n");
                $stmt->execute(array(':n' => $table));
                $sql = $stmt->fetchColumn();
                return is_string($sql) ? $sql : '';
            } catch (\Throwable $inner) {
                return '';
            }
        }
        return '';
    }

    /**
     * @param mixed $value Value
     * @return string
     */
    private function quote($value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return $this->pdo->quote((string) $value);
    }

    /**
     * @param string $name Identifier
     * @return string
     */
    private function safeName(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new \InvalidArgumentException('Unsafe SQL identifier: ' . $name);
        }
        return $name;
    }

    /**
     * @param string $sql SQL content
     * @return array<int,string>
     */
    private function splitStatements(string $sql): array
    {
        $statements = array();
        $buffer = '';
        $length = strlen($sql);
        $quote = '';
        $i = 0;

        while ($i < $length) {
            $char = $sql[$i];

            if ($quote !== '') {
                $buffer .= $char;
                if ($char === '\\' && $quote !== '`' && $i + 1 < $length) {
                    $buffer .= $sql[$i + 1];
                    $i += 2;
                    continue;
                }
                if ($char === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                        $buffer .= $sql[$i + 1];
                        $i += 2;
                        continue;
                    }
                    $quote = '';
                }
                $i++;
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
                $i++;
                continue;
            }

            if ($char === '-' && $i + 1 < $length && $sql[$i + 1] === '-'
                && ($i + 2 >= $length || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t"
                    || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                if ($i < $length) {
                    $buffer .= "\n";
                    $i++;
                }
                continue;
            }

            if ($char === '#') {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                if ($i < $length) {
                    $buffer .= "\n";
                    $i++;
                }
                continue;
            }

            if ($char === '/' && $i + 1 < $length && $sql[$i + 1] === '*') {
                $executable = $i + 2 < $length && $sql[$i + 2] === '!';
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    if ($executable) {
                        $buffer .= substr($sql, $i);
                    }
                    $i = $length;
                    continue;
                }
                if ($executable) {
                    $buffer .= substr($sql, $i, $end + 2 - $i);
                } else {
                    $buffer .= ' ';
                }
                $i = $end + 2;
                continue;
            }

            if ($char === ';') {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                $i++;
                continue;
            }

            $buffer .= $char;
            $i++;
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }
}
