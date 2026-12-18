<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Adapter\DbSchemaConnection;
use Scriptlog\Core\Db;

final class DbSchemaConnectionTest extends TestCase
{
    public function testDelegatesToDbAndExposesPdo(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE tpglkl_items (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO tpglkl_items (name) VALUES ('a')");

        $db = $this->getMockBuilder(Db::class)->disableOriginalConstructor()->onlyMethods(array('dbQuery', 'getTablePrefix'))->getMock();
        $db->method('getTablePrefix')->willReturn('tpglkl_');
        $db->method('dbQuery')->willReturnCallback(static function (string $sql, array $args = array()) use ($pdo) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($args);
            return $stmt;
        });

        $conn = new DbSchemaConnection($db, $pdo);

        $this->assertSame('tpglkl_', $conn->prefix());
        $this->assertSame('tpglkl_tbl_posts', $conn->table('tbl_posts'));
        $rows = $conn->query('SELECT name FROM tpglkl_items', array());
        $this->assertSame('a', $rows[0]['name']);
        $this->assertSame($pdo, $conn->pdo());
    }
}
