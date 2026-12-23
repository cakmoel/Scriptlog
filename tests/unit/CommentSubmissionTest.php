<?php
/**
 * CommentSubmissionTest
 *
 * Unit tests for lib/utility/comment-submission.php: author/email/size
 * validation, CSRF check, honeypot detection, per-IP throttling and comment
 * fetching. The two helpers that terminate the request (wrong HTTP method,
 * oversized payload) are exercised in a child process.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class CommentSubmissionTest extends TestCase
{
    /**
     * Previous Registry connection.
     *
     * @var mixed
     */
    private $previousDbc;

    /**
     * Snapshot of $_POST.
     *
     * @var array
     */
    private $postSnapshot;

    /**
     * Writable rate-limit directory.
     *
     * @var string
     */
    private $rateDir;

    /**
     * Remember globals and create the throttle directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $this->postSnapshot = $_POST;
        $this->rateDir = sys_get_temp_dir() . '/comment_rate_' . uniqid('', true);
        mkdir($this->rateDir, 0777, true);
    }

    /**
     * Restore globals and remove throttle files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Registry::set('dbc', $this->previousDbc);
        $_POST = $this->postSnapshot;
        unset($_SESSION['comment_form_csrf']);

        foreach (scandir($this->rateDir) ?: array() as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $this->rateDir . '/' . $entry;
            if (is_dir($path)) {
                foreach (scandir($path) ?: array() as $file) {
                    if ($file !== '.' && $file !== '..' && is_file($path . '/' . $file)) {
                        unlink($path . '/' . $file);
                    }
                }
                rmdir($path);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }
        if (is_dir($this->rateDir)) {
            rmdir($this->rateDir);
        }
    }

    /**
     * Author names accept letters, spaces, apostrophes, dots and hyphens.
     *
     * @return void
     */
    public function testCheckingAuthorName(): void
    {
        $this->assertSame(1, checking_author_name("John O'Doe-Smith Jr."));
        $this->assertSame(0, checking_author_name('12345'));
        $this->assertSame(0, checking_author_name('A'));
    }

    /**
     * A valid address passes; a malformed one does not.
     *
     * @return void
     */
    public function testCheckingAuthorEmail(): void
    {
        $this->assertTrue(checking_author_email('author@example.com'));
        $this->assertFalse(checking_author_email('not-an-email'));
    }

    /**
     * The size check is false only when a posted field exceeds its limit.
     *
     * @return void
     */
    public function testCheckingCommentSize(): void
    {
        $_POST['name'] = 'short';
        $this->assertTrue(checking_comment_size(array('name' => 90)));

        $_POST['name'] = str_repeat('a', 91);
        $this->assertFalse(checking_comment_size(array('name' => 90)));
    }

    /**
     * CSRF tokens are single use: a valid token passes once, then fails.
     *
     * @return void
     */
    public function testCheckingBlockCsrf(): void
    {
        $this->assertSame(array('error_message' => 'Invalid CSRF token.'), checking_block_csrf('missing'));

        $_SESSION['comment_form_csrf'] = array('token-1' => true);

        $this->assertSame(array(), checking_block_csrf('token-1'));
        $this->assertSame(array('error_message' => 'Invalid CSRF token.'), checking_block_csrf('token-1'));
    }

    /**
     * A complete valid form returns no errors.
     *
     * @return void
     */
    public function testCheckingFormInputValid(): void
    {
        $_POST = array('name' => 'John Doe', 'email' => 'john@example.com', 'comment' => 'Nice post');

        list($errors) = checking_form_input('John Doe', 'john@example.com', 'Nice post');

        $this->assertSame(array(), $errors);
    }

    /**
     * Each invalid field produces its specific error message.
     *
     * @return void
     */
    public function testCheckingFormInputErrors(): void
    {
        $_POST = array('name' => str_repeat('a', 91), 'email' => 'bad', 'comment' => 'x');
        $this->assertSame(array('error_message' => 'Form data is longer than allowed'),
            checking_form_input('John Doe', 'john@example.com', 'x')[0]);

        $_POST = array();
        $this->assertSame(array('error_message' => MESSAGE_INVALID_EMAILADDRESS),
            checking_form_input('John Doe', 'not-an-email', 'x')[0]);

        $this->assertSame(array('error_message' => 'All column required must be filled'),
            checking_form_input('John Doe', 'john@example.com', '')[0]);

        $this->assertSame(array('error_message' => 'Please enter a valid name'),
            checking_form_input('', 'john@example.com', '')[0]);

        $this->assertSame(array('error_message' => 'Please enter a valid name'),
            checking_form_input('123', 'john@example.com', 'x')[0]);
    }

    /**
     * Only a non-empty string honeypot value counts as bot traffic.
     *
     * @return void
     */
    public function testHoneypotDetection(): void
    {
        $this->assertFalse(is_comment_honeypot_triggered(null));
        $this->assertFalse(is_comment_honeypot_triggered(''));
        $this->assertFalse(is_comment_honeypot_triggered('   '));
        $this->assertFalse(is_comment_honeypot_triggered(array('x')));
        $this->assertTrue(is_comment_honeypot_triggered('http://spam.example'));
    }

    /**
     * The per-IP throttle allows the configured number of submissions and
     * then blocks.
     *
     * @return void
     */
    public function testCommentThrottle(): void
    {
        $first = check_comment_throttle('198.51.100.7', 2, 600, $this->rateDir);
        $second = check_comment_throttle('198.51.100.7', 2, 600, $this->rateDir);
        $third = check_comment_throttle('198.51.100.7', 2, 600, $this->rateDir);

        $this->assertTrue($first['allowed']);
        $this->assertSame(1, $first['remaining']);
        $this->assertTrue($second['allowed']);
        $this->assertFalse($third['allowed']);
        $this->assertGreaterThanOrEqual(1, $third['retry_after']);

        // A different IP has its own window.
        $this->assertTrue(check_comment_throttle('198.51.100.8', 2, 600, $this->rateDir)['allowed']);
    }

    /**
     * fetch_comments returns rows, rejects a zero post id and swallows
     * database errors.
     *
     * @return void
     */
    public function testFetchComments(): void
    {
        $db = $this->createMock(Db::class);
        $db->method('dbSelect')->willReturn(array(array('ID' => 1, 'comment_content' => 'Hi')));
        Registry::set('dbc', $db);

        $this->assertSame(array(array('ID' => 1, 'comment_content' => 'Hi')),
            fetch_comments(5, 0, 2));
        $this->assertSame(array(), fetch_comments(0, 0, 2));

        $failing = $this->createMock(Db::class);
        $failing->method('dbSelect')->willThrowException(new \PDOException('down'));
        Registry::set('dbc', $failing);

        $this->assertSame(array(), fetch_comments(5, 0, 2));
    }

    /**
     * Non-POST requests and non-whitelisted payload keys terminate the
     * request in a child process.
     *
     * @return void
     */
    public function testRequestGuardsExit(): void
    {
        $probe = tempnam(sys_get_temp_dir(), 'commentguard');
        file_put_contents($probe, '<?php
define("SCRIPTLOG", "test");
require ' . var_export(dirname(__DIR__) . '/bootstrap.php', true) . ';
$mode = $argv[1];
if ($mode === "method") {
    $_SERVER["REQUEST_METHOD"] = "GET";
    checking_comment_request();
    echo "NOT_REACHED";
} else {
    $_SERVER["REQUEST_METHOD"] = "POST";
    checking_form_payload(array("post_id" => 1, "unexpected" => "x"));
    echo "NOT_REACHED";
}
');

        $methodOutput = array();
        $methodCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' method 2>&1', $methodOutput, $methodCode);
        $this->assertSame(0, $methodCode);
        $this->assertStringNotContainsString('NOT_REACHED', implode("\n", $methodOutput));

        $payloadOutput = array();
        $payloadCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' payload 2>&1', $payloadOutput, $payloadCode);
        $this->assertSame(0, $payloadCode);
        $this->assertStringContainsString('413 Payload Too Large', implode("\n", $payloadOutput));

        unlink($probe);
    }
}
