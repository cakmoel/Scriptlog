<?php
/**
 * Comment Anti-Spam Unit Test
 *
 * Tests for the honeypot and per-IP throttle helpers in
 * lib/utility/comment-submission.php
 *
 * @category   tests
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0.0
 * @since     October 2026
 */

require_once __DIR__ . '/../bootstrap.php';

class CommentAntispamTest extends PHPUnit\Framework\TestCase
{
    public function testHoneypotHelpersExist(): void
    {
        $this->assertTrue(function_exists('is_comment_honeypot_triggered'));
        $this->assertTrue(function_exists('check_comment_throttle'));
    }

    public function testHoneypotMissingFieldCountsAsClean(): void
    {
        $this->assertFalse(is_comment_honeypot_triggered(null));
    }

    public function testHoneypotEmptyValueCountsAsClean(): void
    {
        $this->assertFalse(is_comment_honeypot_triggered(''));
        $this->assertFalse(is_comment_honeypot_triggered('   '));
    }

    public function testHoneypotFilledValueTriggers(): void
    {
        $this->assertTrue(is_comment_honeypot_triggered('http://spam.example.com'));
        $this->assertTrue(is_comment_honeypot_triggered('bot'));
    }

    public function testHoneypotNonStringCountsAsClean(): void
    {
        $this->assertFalse(is_comment_honeypot_triggered(123));
        $this->assertFalse(is_comment_honeypot_triggered(false));
    }

    public function testThrottleAllowsFirstSubmission(): void
    {
        $dir = sys_get_temp_dir() . '/comment-throttle-' . uniqid();
        $result = check_comment_throttle('127.0.0.1', 10, 600, $dir);

        $this->assertTrue($result['allowed']);
        $this->assertSame(10, $result['limit']);
        $this->assertArrayHasKey('retry_after', $result);
        $this->assertArrayHasKey('remaining', $result);
    }

    public function testThrottleBlocksAfterLimitExhausted(): void
    {
        $dir = sys_get_temp_dir() . '/comment-throttle-' . uniqid();
        $ip = '10.9.9.9';

        $this->assertTrue(check_comment_throttle($ip, 2, 60, $dir)['allowed']);
        $this->assertTrue(check_comment_throttle($ip, 2, 60, $dir)['allowed']);

        $blocked = check_comment_throttle($ip, 2, 60, $dir);
        $this->assertFalse($blocked['allowed']);
        $this->assertGreaterThan(0, $blocked['retry_after']);
    }

    public function testThrottleKeysAreIndependentPerIp(): void
    {
        $dir = sys_get_temp_dir() . '/comment-throttle-' . uniqid();

        $this->assertTrue(check_comment_throttle('10.1.1.1', 1, 60, $dir)['allowed']);
        $this->assertFalse(check_comment_throttle('10.1.1.1', 1, 60, $dir)['allowed']);
        $this->assertTrue(check_comment_throttle('10.2.2.2', 1, 60, $dir)['allowed']);
    }
}
