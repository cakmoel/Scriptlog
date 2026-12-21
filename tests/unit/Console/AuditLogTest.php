<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Adapter\DatabaseAuditLog;
use Scriptlog\Console\Adapter\LazyAuditLog;
use Scriptlog\Console\Adapter\NullAuditLog;
use Scriptlog\Console\Contract\AuditLog;

/**
 * Tests for CLI audit log contracts and adapters.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class AuditLogTest extends TestCase
{
    /**
     * @return void
     */
    public function testNullAuditLogImplementsContract(): void
    {
        $log = new NullAuditLog();

        $this->assertInstanceOf(AuditLog::class, $log);
        $log->record('user:list', array('--json'), 'tester', '/tmp', 0);
        $this->addToAssertionCount(1);
    }

    /**
     * @return void
     */
    public function testDatabaseAuditLogInsertsRow(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE tbl_cli_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, command TEXT, arguments TEXT, os_user TEXT, cwd TEXT, exit_code INTEGER, created_at TEXT)');

        $log = new DatabaseAuditLog($pdo, 'tbl_cli_audit_log');
        $log->record('post:list', array('--limit=10', '--json'), 'alice', '/srv/app', 0);

        $stmt = $pdo->query('SELECT command, arguments, os_user, cwd, exit_code FROM tbl_cli_audit_log');
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertSame('post:list', $row['command']);
        $this->assertSame('["--limit=10","--json"]', $row['arguments']);
        $this->assertSame('alice', $row['os_user']);
        $this->assertSame('/srv/app', $row['cwd']);
        $this->assertSame(0, (int) $row['exit_code']);
    }

    /**
     * @return void
     */
    public function testDatabaseAuditLogRedactsSecretLikeValues(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE tbl_cli_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, command TEXT, arguments TEXT, os_user TEXT, cwd TEXT, exit_code INTEGER, created_at TEXT)');

        $log = new DatabaseAuditLog($pdo, 'tbl_cli_audit_log');
        $log->record('config:set', array('smtp_password', 'secret-value', '--db-pass-file=/tmp/pass'), 'alice', '/srv/app', 0);

        $stmt = $pdo->query('SELECT arguments FROM tbl_cli_audit_log');
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertStringNotContainsString('secret-value', (string) $row['arguments']);
        $this->assertStringContainsString('[REDACTED]', (string) $row['arguments']);
    }

    /**
     * @return void
     */
    public function testLazyAuditLogDefersResolutionUntilRecord(): void
    {
        $calls = 0;
        $inner = new NullAuditLog();
        $log = new LazyAuditLog(static function () use (&$calls, $inner): AuditLog {
            $calls++;

            return $inner;
        });

        $this->assertSame(0, $calls);
        $log->record('about', array(), 'tester', '/tmp', 0);
        $log->record('about', array(), 'tester', '/tmp', 0);
        $this->assertSame(1, $calls);
    }
}
