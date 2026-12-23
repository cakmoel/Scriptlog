<?php
/**
 * LoginAttemptTest
 *
 * Unit tests for lib/utility/login-attempt.php with a mocked Db connection:
 * prepared queries, email-versus-username branches, IP validation and the
 * fetch_assoc result adapter.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class LoginAttemptTest extends TestCase
{
    /**
     * Previous Registry connection.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Install a Db mock returning an assoc row.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;

        $statement = $this->createMock(PDOStatement::class);
        $statement->method('fetch')->willReturn(array('failed_login_attempt' => 2));

        $db = $this->createMock(Db::class);
        $db->method('dbQuery')->willReturn($statement);

        Registry::set('dbc', $db);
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
     * Attempt counters return the fetched assoc row.
     *
     * @return void
     */
    public function testAttemptQueries(): void
    {
        $this->assertSame(array('failed_login_attempt' => 2), get_login_attempt('203.0.113.1'));
        $this->assertSame(array('failed_login_attempt' => 2), alert_login_attempt('203.0.113.1'));

        // An invalid IP is rejected before querying.
        $this->assertSame(array(), alert_login_attempt('not-an-ip'));
    }

    /**
     * Create and delete return the statement from the prepared query.
     *
     * @return void
     */
    public function testCreateAndDeleteAttempt(): void
    {
        $this->assertInstanceOf(PDOStatement::class, create_login_attempt('203.0.113.1'));
        $this->assertInstanceOf(PDOStatement::class, delete_login_attempt('203.0.113.1'));
    }

    /**
     * Sign-in helpers accept either an email or a username.
     *
     * @return void
     */
    public function testUserSigninBranches(): void
    {
        $this->assertSame(array('failed_login_attempt' => 2), get_user_signin('user@example.com'));
        $this->assertSame(array('failed_login_attempt' => 2), get_user_signin('administrator'));

        $this->assertInstanceOf(PDOStatement::class, sign_in_count(3, 'user@example.com'));
        $this->assertInstanceOf(PDOStatement::class, sign_in_count(3, 'administrator'));

        $this->assertInstanceOf(PDOStatement::class, locked_down_until(5, '2026-01-01 00:00:00', 'user@example.com'));
        $this->assertInstanceOf(PDOStatement::class, locked_down_until(5, '2026-01-01 00:00:00', 'administrator'));

        $this->assertInstanceOf(PDOStatement::class, signin_count_to_zero('user@example.com'));
        $this->assertInstanceOf(PDOStatement::class, signin_count_to_zero('administrator'));

        $this->assertInstanceOf(PDOStatement::class, locked_down_to_null('user@example.com'));
        $this->assertInstanceOf(PDOStatement::class, locked_down_to_null('administrator'));
    }

    /**
     * fetch_assoc adapts PDO statements, fetch()-style objects, legacy
     * fetch_assoc() objects and empty results.
     *
     * @return void
     */
    public function testFetchAssocAdapter(): void
    {
        $pdo = $this->createMock(PDOStatement::class);
        $pdo->method('fetch')->willReturn(array('a' => 1));
        $this->assertSame(array('a' => 1), fetch_assoc($pdo));

        $emptyPdo = $this->createMock(PDOStatement::class);
        $emptyPdo->method('fetch')->willReturn(false);
        $this->assertSame(array(), fetch_assoc($emptyPdo));

        $fetchable = new class {
            public function fetch()
            {
                return array('b' => 2);
            }
        };
        $this->assertSame(array('b' => 2), fetch_assoc($fetchable));

        $legacy = new class {
            public function fetch_assoc()
            {
                return array('c' => 3);
            }
        };
        $this->assertSame(array('c' => 3), fetch_assoc($legacy));

        $this->assertSame(array(), fetch_assoc(new stdClass()));
    }
}
