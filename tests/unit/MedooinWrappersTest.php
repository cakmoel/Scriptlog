<?php
/**
 * MedooinWrappersTest
 *
 * Unit tests for the medoo_* compatibility wrappers in
 * lib/utility/medooin.php: with a Db connection they must build parameterized
 * SQL (or delegate to the Db CRUD methods), and with a Medoo-style object they
 * must delegate to Medoo's own methods. A connection that is neither yields
 * the documented empty fallbacks.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class MedooinWrappersTest extends TestCase
{
    /**
     * Previous Registry connection, restored after each test.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Remember the current connection.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
    }

    /**
     * Restore the connection.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
    }

    /**
     * A stdClass connection is neither a Db nor a Medoo database.
     *
     * @return void
     */
    public function testNonDatabaseObjectFallsBack(): void
    {
        Registry::set('dbc', new stdClass());

        $this->assertSame(array(), medoo_column('tbl_test', 'ID'));
        $this->assertSame(array(), medoo_column_where('tbl_test', 'ID', array('ID' => 1)));
        $this->assertSame(array(), medoo_join('tbl_test', array('>' => 'b:id'), 'ID', array()));
        $this->assertSame(array(), medoo_fetch_callback('tbl_test', 'ID', array()));
        $this->assertSame('', medoo_get_where('tbl_test', 'ID', array('ID' => 1)));
        $this->assertNull(medoo_get_join('tbl_test', array('>' => 'b:id'), 'ID', array()));
        $this->assertFalse(medoo_insert('tbl_test', array('ID' => 1)));
        $this->assertFalse(medoo_update('tbl_test', array('ID' => 2), array('ID' => 1)));
        $this->assertFalse(medoo_replace('tbl_test', array('ID' => 1), array('ID' => 1)));
        $this->assertFalse(medoo_delete('tbl_test', array('ID' => 1)));
    }

    /**
     * With a Db connection, selects are parameterized and rows flow through.
     *
     * @return void
     */
    public function testDbSelectWrappers(): void
    {
        $calls = array();
        $db = $this->createMock(Db::class);
        $db->method('dbSelect')->willReturnCallback(function ($sql, $params = array(), $mode = PDO::FETCH_OBJ) use (&$calls) {
            $calls[] = array($sql, $params);
            // A non-empty result lets the "get" wrappers return the first row.
            return array(array('ID' => 5, 'name' => 'row'));
        });
        Registry::set('dbc', $db);

        $this->assertSame(array(array('ID' => 5, 'name' => 'row')), medoo_column('tbl_test', array('ID', 'name')));
        $this->assertSame('SELECT ID, name FROM tbl_test', $calls[0][0]);

        medoo_column_where('tbl_test', 'ID', array('ID' => 5, 'status' => array('a', 'b')));
        $this->assertSame('SELECT ID FROM tbl_test WHERE `ID` = ? AND `status` IN (?, ?)', $calls[1][0]);
        $this->assertSame(array(5, 'a', 'b'), $calls[1][1]);

        medoo_join('tbl_test', array('>' => 'tbl_b:tbl_test.b_id'), array('tbl_test.ID'),
            array('tbl_test.ID' => 5));
        $this->assertStringContainsString('LEFT JOIN tbl_b ON tbl_b = tbl_test.b_id', $calls[2][0]);
        $this->assertStringContainsString('WHERE `tbl_test.ID` = ?', $calls[2][0]);

        $this->assertSame(array(array('ID' => 5, 'name' => 'row')), medoo_fetch_callback('tbl_test', 'ID', array('ID' => 5)));
        $this->assertSame(array('ID' => 5, 'name' => 'row'), medoo_get_where('tbl_test', 'ID', array('ID' => 5)));
        $this->assertSame(array('ID' => 5, 'name' => 'row'), medoo_get_join('tbl_test', array('>' => 'b:id'), 'ID', array('ID' => 5)));
    }

    /**
     * An empty select result makes the "get" wrappers return null.
     *
     * @return void
     */
    public function testDbGetWrappersReturnNullOnEmptyResult(): void
    {
        $db = $this->createMock(Db::class);
        $db->method('dbSelect')->willReturn(array());
        Registry::set('dbc', $db);

        $this->assertNull(medoo_get_where('tbl_test', 'ID', array('ID' => 1)));
        $this->assertNull(medoo_get_join('tbl_test', array('>' => 'b:id'), 'ID', array('ID' => 1)));
    }

    /**
     * With a Db connection, writes delegate to the Db CRUD methods.
     *
     * @return void
     */
    public function testDbWriteWrappers(): void
    {
        $db = $this->createMock(Db::class);
        $db->expects($this->once())->method('dbInsert')->with('tbl_test', array('name' => 'x'))->willReturn(true);
        $db->expects($this->once())->method('dbUpdate')->with('tbl_test', array('name' => 'y'), array('ID' => 1))->willReturn(1);
        $db->expects($this->once())->method('dbReplace')->with('tbl_test', array('ID' => 1, 'name' => 'z'), array('ID' => 1, 'name' => 'z'))->willReturn(true);
        $db->expects($this->once())->method('dbDelete')->with('tbl_test', array('ID' => 1))->willReturn(1);
        Registry::set('dbc', $db);

        $this->assertTrue(medoo_insert('tbl_test', array('name' => 'x')));
        $this->assertSame(1, medoo_update('tbl_test', array('name' => 'y'), array('ID' => 1)));
        $this->assertTrue(medoo_replace('tbl_test', array('ID' => 1, 'name' => 'z'), array('ID' => 1, 'name' => 'z')));
        $this->assertSame(1, medoo_delete('tbl_test', array('ID' => 1)));
    }

    /**
     * With a Medoo-style object the wrappers delegate to Medoo's methods.
     *
     * @return void
     */
    public function testMedooStyleDelegation(): void
    {
        $medoo = new class {
            /** @var array Recorded calls */
            public $calls = array();

            public function select(...$args)
            {
                $this->calls[] = array('select', $args);
                return array(array('ID' => 1));
            }

            public function get(...$args)
            {
                $this->calls[] = array('get', $args);
                return array('ID' => 1);
            }

            public function insert(...$args)
            {
                $this->calls[] = array('insert', $args);
                return true;
            }

            public function update(...$args)
            {
                $this->calls[] = array('update', $args);
                return 2;
            }

            public function replace(...$args)
            {
                $this->calls[] = array('replace', $args);
                return true;
            }

            public function delete(...$args)
            {
                $this->calls[] = array('delete', $args);
                return 3;
            }
        };
        Registry::set('dbc', $medoo);

        $this->assertSame(array(array('ID' => 1)), medoo_column('tbl_test', 'ID'));
        $this->assertSame(array(array('ID' => 1)), medoo_column_where('tbl_test', 'ID', array('ID' => 1)));
        $this->assertSame(array(array('ID' => 1)), medoo_join('tbl_test', array('>' => 'b:id'), 'ID', array()));
        $this->assertSame(array(array('ID' => 1)), medoo_fetch_callback('tbl_test', 'ID', array()));
        $this->assertSame(array('ID' => 1), medoo_get_where('tbl_test', 'ID', array('ID' => 1)));
        $this->assertSame(array('ID' => 1), medoo_get_join('tbl_test', array('>' => 'b:id'), 'ID', array()));
        $this->assertTrue(medoo_insert('tbl_test', array('ID' => 1)));
        $this->assertSame(2, medoo_update('tbl_test', array('ID' => 2), array('ID' => 1)));
        $this->assertTrue(medoo_replace('tbl_test', array('ID' => 1), array('ID' => 1)));
        $this->assertSame(3, medoo_delete('tbl_test', array('ID' => 1)));

        $methods = array_map(static function ($call) {
            return $call[0];
        }, $medoo->calls);
        $this->assertSame(array('select', 'select', 'select', 'select', 'get', 'get',
            'insert', 'update', 'replace', 'delete'), $methods);
    }

    /**
     * medoo_init returns the shared Registry connection when it is an object.
     *
     * @return void
     */
    public function testMedooInitReturnsRegistryConnection(): void
    {
        $db = $this->createMock(Db::class);
        Registry::set('dbc', $db);

        $this->assertSame($db, medoo_init());
    }
}
