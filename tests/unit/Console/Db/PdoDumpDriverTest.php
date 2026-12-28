<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Service\PdoDumpDriver;

/**
 * Tests for pure-PDO dump driver.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class PdoDumpDriverTest extends TestCase
{
    public function testDumpWritesSql(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE tbl_demo (ID INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO tbl_demo (ID,name) VALUES (1,'alice')");
        $pdo->exec("INSERT INTO tbl_demo (ID,name) VALUES (2,'bob')");

        $out = sys_get_temp_dir() . '/scriptlog-dump-' . bin2hex(random_bytes(4)) . '.sql';
        $driver = new PdoDumpDriver($pdo);
        $driver->dump(array('tbl_demo'), $out);

        $this->assertFileExists($out);
        $sql = (string) file_get_contents($out);
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString("INSERT INTO", $sql);
        $this->assertStringContainsString('alice', $sql);
        @unlink($out);
    }

    public function testRestoreExecutesStatements(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $file = sys_get_temp_dir() . '/scriptlog-restore-' . bin2hex(random_bytes(4)) . '.sql';
        file_put_contents(
            $file,
            "-- header comment\n# hash comment\nCREATE TABLE tbl_demo (ID INTEGER PRIMARY KEY, name TEXT);\n"
            . "INSERT INTO tbl_demo (ID,name) VALUES (1,'alice;\n-- still data');\n"
        );

        $driver = new PdoDumpDriver($pdo);
        $driver->restore($file);

        $this->assertSame("alice;\n-- still data", (string) $pdo->query('SELECT name FROM tbl_demo WHERE ID = 1')->fetchColumn());
        @unlink($file);
    }

    public function testDumpRestoreRoundTripsQuotedSemicolonAndNewline(): void
    {
        $source = new PDO('sqlite::memory:');
        $source->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $source->exec('CREATE TABLE tbl_demo (ID INTEGER PRIMARY KEY, name TEXT)');
        $value = "first;\nsecond -- not a comment;\nINSERT INTO nope VALUES (1);";
        $stmt = $source->prepare('INSERT INTO tbl_demo (ID, name) VALUES (1, :name)');
        $stmt->execute(array(':name' => $value));

        $out = sys_get_temp_dir() . '/scriptlog-roundtrip-' . bin2hex(random_bytes(4)) . '.sql';
        (new PdoDumpDriver($source))->dump(array('tbl_demo'), $out);

        $target = new PDO('sqlite::memory:');
        $target->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        (new PdoDumpDriver($target))->restore($out);

        $this->assertSame($value, (string) $target->query('SELECT name FROM tbl_demo WHERE ID = 1')->fetchColumn());
        @unlink($out);
    }

    public function testGatewayDumpsAndRestoresGzip(): void
    {
        $source = new PDO('sqlite::memory:');
        $source->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $source->exec('CREATE TABLE tbl_demo (ID INTEGER PRIMARY KEY, name TEXT)');
        $source->exec("INSERT INTO tbl_demo (ID, name) VALUES (1, 'compressed')");

        $out = sys_get_temp_dir() . '/scriptlog-gzip-' . bin2hex(random_bytes(4)) . '.sql.gz';
        $gateway = new \Scriptlog\Console\Adapter\PdoDumpGateway(new PdoDumpDriver($source), array('tbl_demo'));
        $result = $gateway->dump($out, true);

        $this->assertSame(1, $result['tables']);
        $this->assertSame("\x1f\x8b", substr((string) file_get_contents($out), 0, 2));

        $target = new PDO('sqlite::memory:');
        $target->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        (new PdoDumpDriver($target))->restore($out);

        $this->assertSame('compressed', (string) $target->query('SELECT name FROM tbl_demo WHERE ID = 1')->fetchColumn());
        @unlink($out);

    }

    public function testDumpAndRestoreGzipRoundTrip(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE tbl_demo (ID INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO tbl_demo (ID,name) VALUES (1,'alice')");

        $out = sys_get_temp_dir() . '/scriptlog-dump-' . bin2hex(random_bytes(4)) . '.sql.gz';
        $driver = new PdoDumpDriver($pdo);
        $driver->dump(array('tbl_demo'), $out);

        $sql = gzdecode((string) file_get_contents($out));
        $this->assertIsString($sql);
        $this->assertStringContainsString("INSERT INTO `tbl_demo` (`ID`,`name`) VALUES (1,'alice');", $sql);

        $target = new PDO('sqlite::memory:');
        $target->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $driver2 = new PdoDumpDriver($target);
        $driver2->restore($out);

        $this->assertSame('alice', (string) $target->query('SELECT name FROM tbl_demo WHERE ID = 1')->fetchColumn());
        @unlink($out);
    }

    public function testRestoreRollsBackOnFailure(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $file = sys_get_temp_dir() . '/scriptlog-restore-' . bin2hex(random_bytes(4)) . '.sql';
        file_put_contents($file, "CREATE TABLE tbl_tx (ID INTEGER PRIMARY KEY, name TEXT);\nINSERT INTO tbl_tx (ID,name) VALUES (1,'a');\nINSERT INTO tbl_missing (x) VALUES (1);\n");

        $driver = new PdoDumpDriver($pdo);
        try {
            $driver->restore($file);
            $this->fail('Expected restore failure.');
        } catch (PDOException $exception) {
            $this->assertStringContainsString('tbl_missing', $exception->getMessage());
        }

        $found = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='tbl_tx'")->fetchColumn();
        $this->assertFalse($found);
        @unlink($file);
    }

    public function testRestoreKeepsSemicolonsInsideStrings(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $file = sys_get_temp_dir() . '/scriptlog-restore-' . bin2hex(random_bytes(4)) . '.sql';
        file_put_contents($file, "-- comment; ignored\nCREATE TABLE tbl_quote (ID INTEGER PRIMARY KEY, note TEXT);\nINSERT INTO tbl_quote (ID,note) VALUES (1,'hello; world');\n");

        $driver = new PdoDumpDriver($pdo);
        $driver->restore($file);

        $this->assertSame('hello; world', (string) $pdo->query('SELECT note FROM tbl_quote WHERE ID = 1')->fetchColumn());
        @unlink($file);
    }
}
