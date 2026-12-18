<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\SchemaConnection;
use Scriptlog\Core\Db;

/**
 * PDO/Db-backed schema connection for migrations.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class DbSchemaConnection implements SchemaConnection
{
    /** @var Db */
    private $db;

    /** @var \PDO */
    private $pdo;

    /**
     * @param Db $db Database wrapper
     * @param \PDO $pdo Raw PDO connection for migration callables
     */
    public function __construct(Db $db, \PDO $pdo)
    {
        $this->db = $db;
        $this->pdo = $pdo;
    }

    /**
     * {@inheritDoc}
     */
    public function execute(string $sql, array $params = array()): void
    {
        $this->db->dbQuery($sql, $params);
    }

    /**
     * {@inheritDoc}
     */
    public function query(string $sql, array $params = array()): array
    {
        $stmt = $this->db->dbQuery($sql, $params);
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return $rows;
    }

    /**
     * {@inheritDoc}
     */
    public function table(string $name): string
    {
        return $this->db->getTablePrefix() . $name;
    }

    /**
     * {@inheritDoc}
     */
    public function prefix(): string
    {
        return $this->db->getTablePrefix();
    }

    /**
     * {@inheritDoc}
     */
    public function pdo(): \PDO
    {
        return $this->pdo;
    }
}
