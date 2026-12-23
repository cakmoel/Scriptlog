<?php
/**
 * ProtectedPostUnlockTest
 *
 * Unit tests for the unlock-side helpers in lib/utility/protected-post.php:
 * database reads, password verification, decryption (with password, session
 * key and admin bypass) and the file-backed failed-attempt rate limiter.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class ProtectedPostUnlockTest extends TestCase
{
    /**
     * Previous Registry connection.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Snapshot of $_SERVER.
     *
     * @var array
     */
    private $serverSnapshot;

    /**
     * Post IDs whose attempt files must be removed.
     *
     * @var array
     */
    private $postIds = array();

    /**
     * Previous DbMySQLi singleton used by sanitizer().
     *
     * @var mixed
     */
    private $previousMysqli;

    /**
     * Install the mocked database and a fixed client IP.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $this->serverSnapshot = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        // sanitizer() escapes through the shared DbMySQLi singleton, which
        // would open a real connection. Stub it so the unit test needs no DB.
        $this->previousMysqli = DbMySQLi::$inst;
        $mysqli = $this->createMock(DbMySQLi::class);
        $mysqli->method('filterData')->willReturnArgument(0);
        DbMySQLi::$inst = $mysqli;
    }

    /**
     * Restore state and remove attempt files created by the tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        DbMySQLi::$inst = $this->previousMysqli;
        $_SERVER = $this->serverSnapshot;

        foreach ($this->postIds as $postId) {
            $file = APP_ROOT . '/public/log/unlock_attempts/' . md5('203.0.113.9_' . $postId) . '.json';
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Install a Db whose select results depend on the query.
     *
     * @param string      $content    Stored post content
     * @param string      $visibility Stored visibility
     * @param string      $passphrase Stored passphrase
     * @param string|null $password   Bcrypt hash returned for the password query
     * @return void
     */
    private function installPostDb($content, $visibility, $passphrase, $password)
    {
        $db = $this->createMock(Db::class);
        $db->method('dbSelect')->willReturnCallback(function ($sql) use ($content, $visibility, $passphrase, $password) {
            if (strpos($sql, 'post_password') !== false) {
                return array(array('ID' => 42, 'post_password' => $password));
            }

            return array(array(
                'ID' => 42,
                'post_content' => $content,
                'post_visibility' => $visibility,
                'passphrase' => $passphrase,
            ));
        });
        Registry::set('dbc', $db);
    }

    /**
     * grab_post_protected maps the first row onto the documented keys.
     *
     * @return void
     */
    public function testGrabPostProtectedMapsRow(): void
    {
        $this->installPostDb('content', 'protected', 'passphrase', null);

        $result = grab_post_protected(42);

        $this->assertSame(42, $result['post_id']);
        $this->assertSame('content', $result['post_content']);
        $this->assertSame('protected', $result['visibility']);
        $this->assertSame('passphrase', $result['passphrase']);
    }

    /**
     * checking_post_password verifies against the stored bcrypt hash.
     *
     * @return void
     */
    public function testCheckingPostPassword(): void
    {
        $hash = password_hash('correct horse', PASSWORD_DEFAULT);
        $this->installPostDb('content', 'protected', 'passphrase', $hash);

        $this->assertTrue(checking_post_password(42, 'correct horse'));
        $this->assertFalse(checking_post_password(42, 'wrong'));

        $this->installPostDb('content', 'protected', 'passphrase', '');

        $this->assertFalse(checking_post_password(42, 'correct horse'));
    }

    /**
     * decrypt_post returns empty content for the wrong password and the
     * decrypted content for the right one.
     *
     * @return void
     */
    public function testDecryptPost(): void
    {
        $passphrase = hash('sha256', 'unlock-secret');
        $cipher = encrypt('<p>Secret body</p>', $passphrase);
        $hash = password_hash('right-password', PASSWORD_DEFAULT);

        $this->installPostDb($cipher, 'protected', $passphrase, $hash);

        $this->assertSame(array('post_content' => ''),
            decrypt_post(42, 'wrong-password'));
        $this->assertSame('<p>Secret body</p>', decrypt_post(42, 'right-password')['post_content']);
    }

    /**
     * decrypt_post_with_key rejects malformed keys and decrypts with a valid
     * 64-character hex key.
     *
     * @return void
     */
    public function testDecryptPostWithKey(): void
    {
        $passphrase = hash('sha256', 'unlock-secret');
        $cipher = encrypt('<p>Secret body</p>', $passphrase);
        $this->installPostDb($cipher, 'protected', $passphrase, null);

        $this->assertSame(array('post_content' => ''), decrypt_post_with_key(42, 'not-a-key'));
        $this->assertSame(array('post_content' => ''), decrypt_post_with_key(42, str_repeat('z', 64)));
        $this->assertSame('<p>Secret body</p>', decrypt_post_with_key(42, $passphrase)['post_content']);
    }

    /**
     * decrypt_post_admin bypasses the password: protected rows are decrypted,
     * public rows are returned as stored.
     *
     * @return void
     */
    public function testDecryptPostAdmin(): void
    {
        $passphrase = hash('sha256', 'unlock-secret');
        $cipher = encrypt('<p>Secret body</p>', $passphrase);
        $this->installPostDb($cipher, 'protected', $passphrase, null);

        $this->assertSame('<p>Secret body</p>', decrypt_post_admin(42)['post_content']);

        $this->installPostDb('plain content', 'public', '', null);

        $this->assertSame('plain content', decrypt_post_admin(42)['post_content']);
    }

    /**
     * The limiter counts attempts, blocks at five, ignores expired entries
     * and resets after a clear.
     *
     * @return void
     */
    public function testFailedAttemptRateLimiter(): void
    {
        $postId = 900001;
        $this->postIds[] = $postId;

        $this->assertSame(0, get_failed_unlock_attempts($postId));
        $this->assertFalse(is_unlock_rate_limited($postId));

        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue(track_failed_unlock_attempt($postId));
        }

        $this->assertSame(5, get_failed_unlock_attempts($postId));
        $this->assertTrue(is_unlock_rate_limited($postId));

        // An attempt older than the 15-minute window is ignored.
        $file = APP_ROOT . '/public/log/unlock_attempts/' . md5('203.0.113.9_' . $postId) . '.json';
        file_put_contents($file, json_encode(array(time() - 901, time() - 902)));

        $this->assertSame(0, get_failed_unlock_attempts($postId));
        $this->assertFalse(is_unlock_rate_limited($postId));

        $this->assertTrue(clear_failed_unlock_attempts($postId));
        $this->assertSame(0, get_failed_unlock_attempts($postId));
    }

    /**
     * Password strength requires length and all four character classes.
     *
     * @return void
     */
    public function testPasswordStrength(): void
    {
        $this->assertFalse(check_post_password_strength('short'));
        $this->assertFalse(check_post_password_strength('alllowercase1!'));
        $this->assertFalse(check_post_password_strength('ALLUPPERCASE1!'));
        $this->assertFalse(check_post_password_strength('NoDigitsHere!'));
        $this->assertFalse(check_post_password_strength('NoSpecials123'));
        $this->assertTrue(check_post_password_strength('Str0ng!Pass'));
    }
}
