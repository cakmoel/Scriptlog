<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use PDO;
use Scriptlog\Console\Contract\AuditLog;

/**
 * @psalm-api
 * PDO-backed CLI audit log.
 *
 * Writes one row per command execution. Sensitive argument values are redacted
 * before persistence.
 *
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class DatabaseAuditLog implements AuditLog
{
    /** @var PDO */
    private $pdo;

    /** @var string */
    private $tableName;

    /**
     * @param PDO $pdo Database connection
     * @param string $tableName Fully qualified table name
     */
    public function __construct(PDO $pdo, string $tableName)
    {
        $this->pdo = $pdo;
        $this->tableName = $this->safeTableName($tableName);
    }

    /**
     * @param string $command Command name
     * @param array<int, string> $arguments Redacted argument list
     * @param string $osUser Operating-system user name
     * @param string $cwd Current working directory
     * @param int $exitCode Command exit code
     * @return void
     */
    public function record(string $command, array $arguments, string $osUser, string $cwd, int $exitCode): void
    {
        $sql = 'INSERT INTO ' . $this->tableName
            . ' (command, arguments, os_user, cwd, exit_code, created_at) VALUES (:command, :arguments, :os_user, :cwd, :exit_code, :created_at)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array(
            ':command' => $command,
            ':arguments' => json_encode($this->redactArguments($arguments), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':os_user' => $osUser,
            ':cwd' => $cwd,
            ':exit_code' => $exitCode,
            ':created_at' => gmdate('Y-m-d H:i:s'),
        ));
    }

    /**
     * @param array<int, string> $arguments Argument list
     * @return array<int, string>
     */
    private function redactArguments(array $arguments): array
    {
        $redacted = array();
        $count = count($arguments);
        for ($i = 0; $i < $count; $i++) {
            $arg = (string) $arguments[$i];
            $lower = strtolower($arg);

            if ($this->isSensitiveName($lower)) {
                $redacted[] = $arg;
                if ($i + 1 < $count && strpos((string) $arguments[$i + 1], '-') !== 0) {
                    $redacted[] = '[REDACTED]';
                    $i++;
                }
                continue;
            }

            if (strpos($arg, '=') !== false) {
                list($name, $value) = explode('=', $arg, 2);
                if ($this->isSensitiveName(strtolower($name)) || $this->isSensitiveName(strtolower($value))) {
                    $redacted[] = $name . '=[REDACTED]';
                    continue;
                }
            }

            $redacted[] = $arg;
        }

        return $redacted;
    }

    /**
     * @param string $value Lowercased token
     * @return bool
     */
    private function isSensitiveName(string $value): bool
    {
        foreach (array('password', 'passphrase', 'secret', 'token', 'api_key', 'apikey', 'db_pass', 'smtp_password', 'defuse', 'app_key') as $needle) {
            if (strpos($value, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $name Table name
     * @return string
     */
    private function safeTableName(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid audit log table name.');
        }

        return $name;
    }
}
