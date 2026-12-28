<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

use PDO;

/**
 * Pure-PDO database dump/restore driver.
 *
 * Dumps use explicit column lists and quoted values, stream one INSERT per
 * row, and support gzip output when zlib is available. Restores accept plain
 * or gzipped SQL files and run inside a transaction when the driver supports
 * it (DDL may implicitly commit on MySQL).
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
     * @param bool $gzip Whether to compress output with gzip
     * @return void
     */
    public function dump(array $tables, string $output, bool $gzip = false): void
    {
        $useGzip = $gzip || strtolower((string) pathinfo($output, PATHINFO_EXTENSION)) === 'gz';
        if ($useGzip && !function_exists('gzopen')) {
            throw new \RuntimeException('Gzip output requires the zlib extension.');
        }

        $handle = $useGzip ? @gzopen($output, 'wb9') : @fopen($output, 'wb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open dump output: ' . $output);
        }

        $failure = null;
        try {
            $this->writeChunk($handle, "-- Scriptlog PDO dump\nSET FOREIGN_KEY_CHECKS=0;\n\n", $useGzip);
            foreach ($tables as $table) {
                $safe = $this->safeName($table);
                $create = $this->showCreate($safe);
                if ($create !== '') {
                    $this->writeChunk($handle, "DROP TABLE IF EXISTS `" . $safe . "`;\n" . $create . ";\n\n", $useGzip);
                }
                $this->dumpRows($handle, $safe, $useGzip);
            }
            $this->writeChunk($handle, "SET FOREIGN_KEY_CHECKS=1;\n", $useGzip);
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        $closed = $useGzip ? @gzclose($handle) : @fclose($handle);
        if ($failure !== null) {
            throw $failure;
        }
        if (!$closed) {
            throw new \RuntimeException('Failed to close dump output: ' . $output);
        }
    }

    /**
     * @param string $file SQL or gzipped SQL file path
     * @return void
     */
    public function restore(string $file): void
    {
        $sql = $this->readSqlFile($file);

        try {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        } catch (\Throwable $ignored) {
            // SQLite and other drivers do not implement this MySQL setting.
        }

        $startedTransaction = false;
        try {
            if (!$this->pdo->inTransaction()) {
                $startedTransaction = $this->pdo->beginTransaction();
            }
            foreach ($this->splitStatements($sql) as $statement) {
                $trimmed = trim($statement);
                if ($trimmed === '') {
                    continue;
                }
                if (stripos($trimmed, 'SET FOREIGN_KEY_CHECKS') === 0) {
                    continue;
                }
                $this->pdo->exec($trimmed);
            }
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            try {
                $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            } catch (\Throwable $ignored) {
                // Best effort only.
            }
            throw $exception;
        }

        try {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        } catch (\Throwable $ignored) {
            // SQLite and other drivers do not implement this MySQL setting.
        }
    }

    /**
     * @return string
     */
    public function describe(): string
    {
        return 'pdo';
    }

    /**
     * @param resource $handle Output stream
     * @param string $table Table name
     * @param bool $useGzip Whether writes go through a gzip stream
     * @return void
     */
    private function dumpRows($handle, string $table, bool $useGzip): void
    {
        $columns = $this->tableColumns($table);
        if ($columns === array()) {
            return;
        }

        $quotedColumns = array();
        foreach ($columns as $column) {
            $quotedColumns[] = '`' . $column . '`';
        }

        $stmt = $this->pdo->query('SELECT ' . implode(',', $quotedColumns) . ' FROM `' . $table . '`');
        if ($stmt === false) {
            return;
        }

        $count = 0;
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $vals = array();
            foreach ($columns as $column) {
                $vals[] = $this->quote(isset($row[$column]) ? $row[$column] : null);
            }
            $line = 'INSERT INTO `' . $table . '` (' . implode(',', $quotedColumns) . ') VALUES (' . implode(',', $vals) . ");\n";
            $this->writeChunk($handle, $line, $useGzip);
            $count++;
            if ($count % 500 === 0) {
                gc_collect_cycles();
            }
        }
        if ($count > 0) {
            $this->writeChunk($handle, "\n", $useGzip);
        }
    }

    /**
     * Introspect explicit column names for a table.
     *
     * @param string $table Safe table name
     * @return array<int,string>
     */
    private function tableColumns(string $table): array
    {
        try {
            $stmt = $this->pdo->query('SHOW COLUMNS FROM `' . $table . '`');
            if ($stmt !== false) {
                $columns = array();
                while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                    if (isset($row['Field']) && is_string($row['Field']) && $row['Field'] !== '') {
                        $columns[] = $this->safeName($row['Field']);
                    }
                }
                if ($columns !== array()) {
                    return $columns;
                }
            }
        } catch (\Throwable $ignored) {
            // Fall through to the SQLite PRAGMA introspection.
        }

        try {
            $stmt = $this->pdo->query('PRAGMA table_info(`' . $table . '`)');
            if ($stmt !== false) {
                $columns = array();
                while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                    if (isset($row['name']) && is_string($row['name']) && $row['name'] !== '') {
                        $columns[] = $this->safeName($row['name']);
                    }
                }
                return $columns;
            }
        } catch (\Throwable $ignored) {
            // Return an empty column list below.
        }

        return array();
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
        } catch (\Throwable $ignored) {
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
        $quoted = $this->pdo->quote((string) $value);
        if ($quoted === false) {
            throw new \RuntimeException('Failed to quote a dump value.');
        }
        return $quoted;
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
     * Read a plain or gzipped SQL file into memory.
     *
     * @param string $file File path
     * @return string
     */
    private function readSqlFile(string $file): string
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new \RuntimeException('Cannot read SQL file: ' . $file);
        }

        $extension = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        if ($extension === 'gz') {
            if (!function_exists('gzopen')) {
                throw new \RuntimeException('Gzip restore requires the zlib extension.');
            }
            $handle = @gzopen($file, 'rb');
            if ($handle === false) {
                throw new \RuntimeException('Cannot open SQL file: ' . $file);
            }
            $sql = '';
            while (!gzeof($handle)) {
                $chunk = gzread($handle, 8192);
                if ($chunk === false) {
                    @gzclose($handle);
                    throw new \RuntimeException('Failed to read SQL file: ' . $file);
                }
                $sql .= $chunk;
            }
            if (!@gzclose($handle)) {
                throw new \RuntimeException('Failed to close SQL file: ' . $file);
            }
            return $sql;
        }

        $sql = file_get_contents($file);
        if (!is_string($sql)) {
            throw new \RuntimeException('Cannot read SQL file: ' . $file);
        }
        return $sql;
    }

    /**
     * Write dump content and fail loudly on short or failed writes.
     *
     * @param resource $handle Output stream
     * @param string $data Bytes to write
     * @param bool $useGzip Whether the stream is a gzip handle
     * @return void
     */
    private function writeChunk($handle, string $data, bool $useGzip): void
    {
        if ($data === '') {
            return;
        }
        $expected = strlen($data);
        $written = $useGzip ? @gzwrite($handle, $data) : @fwrite($handle, $data);
        if ($written === false || $written !== $expected) {
            throw new \RuntimeException('Failed to write dump output.');
        }
    }

    /**
     * Split SQL into statements while respecting quotes and comments.
     *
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
