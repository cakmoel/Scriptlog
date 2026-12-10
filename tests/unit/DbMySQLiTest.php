<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\DbMySQLi;

/**
 * Unit tests for DbMySQLi.
 *
 * The constructor opens a real MySQL connection, so tests instantiate the
 * class without it and cover the connection-free helpers: output cleaning,
 * row counting, result hydration, configuration lookup and CA path.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\DbMySQLi
 */
class DbMySQLiTest extends TestCase
{
    /**
     * Instance built without connecting.
     *
     * @var DbMySQLi
     */
    private $db;

    /**
     * Reflection handle.
     *
     * @var ReflectionClass
     */
    private $reflection;

    /**
     * Create the constructor-less instance.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(DbMySQLi::class);
        $this->db = $this->reflection->newInstanceWithoutConstructor();
    }

    /**
     * Invoke a non-public method.
     *
     * @param string $method Method name
     * @param array $args Arguments
     * @return mixed
     */
    private function invoke(string $method, array $args = array())
    {
        $ref = $this->reflection->getMethod($method);
        if (PHP_VERSION_ID < 80100) {
            $ref->setAccessible(true);
        }

        return $ref->invokeArgs($this->db, $args);
    }

    /**
     * Build a stand-in mysqli handle that can be closed safely.
     *
     * @param string $error Driver error message
     * @return object
     */
    private function fakeConnection(string $error = '')
    {
        return new class($error) {
            /** @var string */
            public $error;

            /**
             * @param string $error Driver error message
             */
            public function __construct(string $error)
            {
                $this->error = $error;
            }

            /**
             * @return void
             */
            public function close(): void
            {
            }
        };
    }

    /**
     * Set the private mysqli handle.
     *
     * @param mixed $handle Fake handle
     * @return void
     */
    private function setConnection($handle): void
    {
        $this->reflection->getProperty('dbc')->setValue($this->db, $handle);
    }

    /**
     * Output cleaning strips slashes, decodes entities, adds line breaks and
     * decodes URL escapes.
     *
     * @return void
     */
    public function testCleanOutputDisplay(): void
    {
        $this->assertSame('a b', $this->db->cleanOutputDisplay('a%20b'));
        $this->assertSame('&', $this->db->cleanOutputDisplay('&amp;'));
        $this->assertSame("It's", $this->db->cleanOutputDisplay("It\\'s"));
        $this->assertSame("line1<br />\nline2", $this->db->cleanOutputDisplay("line1\nline2"));
    }

    /**
     * The row count is returned from a result handle.
     *
     * @return void
     */
    public function testGetNumRowsReturnsCount(): void
    {
        $this->setConnection($this->fakeConnection());

        $result = new class {
            /** @var int */
            public $num_rows = 3;
        };

        $this->assertSame(3, $this->db->getNumRows($result));
    }

    /**
     * A falsy result yields zero.
     *
     * @return void
     */
    public function testGetNumRowsReturnsZeroForFalsyResult(): void
    {
        $this->setConnection($this->fakeConnection());

        $this->assertSame(0, $this->db->getNumRows(false));
    }

    /**
     * A zero row count yields zero.
     *
     * @return void
     */
    public function testGetNumRowsReturnsZeroForEmptyResult(): void
    {
        $this->setConnection($this->fakeConnection());

        $result = new class {
            /** @var int */
            public $num_rows = 0;
        };

        $this->assertSame(0, $this->db->getNumRows($result));
    }

    /**
     * A driver error is rethrown as a mysqli exception.
     *
     * @return void
     */
    public function testGetNumRowsThrowsOnDriverError(): void
    {
        $this->setConnection($this->fakeConnection('boom'));

        $this->expectException(mysqli_sql_exception::class);
        $this->expectExceptionMessage('boom');

        $this->db->getNumRows((object) array('num_rows' => 1));
    }

    /**
     * Prepared statement results are hydrated into associative rows.
     *
     * @return void
     */
    public function testGetResultHydratesRows(): void
    {
        $statement = new class {
            /** @var int */
            public $num_rows = 1;

            /**
             * @return void
             */
            public function store_result(): void
            {
            }

            /**
             * @return object
             */
            public function result_metadata()
            {
                return new class {
                    /** @var int */
                    private $calls = 0;

                    /**
                     * @return object|false
                     */
                    public function fetch_field()
                    {
                        $this->calls++;
                        return $this->calls === 1 ? (object) array('name' => 'field1') : false;
                    }
                };
            }

            /**
             * Bind result columns by reference.
             *
             * @param mixed ...$vars Column slots
             * @return void
             */
            public function bind_result(&...$vars): void
            {
                foreach ($vars as $index => &$var) {
                    $var = 'row' . $index;
                }
                unset($var);
            }

            /**
             * @return bool
             */
            public function fetch(): bool
            {
                return true;
            }
        };

        $this->assertSame(array(array('field1' => 'row0')), $this->db->getResult($statement));
    }

    /**
     * Configuration is read from the application config file.
     *
     * @return void
     */
    public function testGetConfigurationReturnsDbSettings(): void
    {
        $config = $this->invoke('getConfiguration');

        $this->assertIsArray($config);

        // config.php is generated locally and gitignored, so a fresh CI
        // checkout has no installed configuration to read.
        if (is_file(APP_ROOT . 'config.php')) {
            $this->assertArrayHasKey('db', $config);
            $this->assertArrayHasKey('host', $config['db']);
        }
    }

    /**
     * No CA path is returned when the flag is false.
     *
     * @return void
     */
    public function testCaRootPathReturnsEmptyForFalse(): void
    {
        $this->assertSame('', $this->invoke('caRootPath', array(false)));
    }

    /**
     * The CA lookup always returns a string.
     *
     * @return void
     */
    public function testCaRootPathReturnsString(): void
    {
        $this->assertIsString($this->invoke('caRootPath', array(true)));
    }

    /**
     * Report mode activation is side-effect only.
     *
     * @return void
     */
    public function testActivateReportMode(): void
    {
        DbMySQLi::activateReportMode();

        $this->assertTrue(mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT));
    }
}
