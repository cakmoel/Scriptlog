<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Port for schema migration database operations.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface SchemaConnection
{
    /**
     * Execute a SQL statement.
     *
     * @param string $sql SQL statement
     * @param array<string, mixed> $params Bound parameters
     * @return void
     */
    public function execute(string $sql, array $params = array()): void;

    /**
     * Execute a SQL query and return rows.
     *
     * @param string $sql SQL statement
     * @param array<string, mixed> $params Bound parameters
     * @return array<int, array<string, mixed>>
     */
    public function query(string $sql, array $params = array()): array;

    /**
     * Return a prefixed table name.
     *
     * @param string $name Unprefixed table name
     * @return string
     */
    public function table(string $name): string;

    /**
     * Return the configured table prefix.
     *
     * @return string
     */
    public function prefix(): string;

    /**
     * Return the underlying PDO connection for migration callables.
     *
     * @return \PDO
     */
    public function pdo(): \PDO;
}
