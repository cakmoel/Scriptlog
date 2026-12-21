<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Adapter\PosixPasswordSource;

/**
 * Tests for the POSIX password source and its non-TTY stdin fallback.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class PosixPasswordSourceTest extends TestCase
{
    /**
     * @return void
     */
    public function testNonTtyStdinFallbackReadsAndTrimsCrLf(): void
    {
        $input = fopen('php://memory', 'w+');
        $output = fopen('php://memory', 'w+');
        fwrite($input, "secret-value\r\n");
        rewind($input);

        $source = new PosixPasswordSource($input, $output, 'Linux', false);
        $password = $source->read('Password: ');

        rewind($output);
        $this->assertSame('secret-value', $password);
        $this->assertSame('Password: ', stream_get_contents($output));
    }

    /**
     * @return void
     */
    public function testPosixTtyDisablesAndRestoresEcho(): void
    {
        $input = fopen('php://memory', 'w+');
        $output = fopen('php://memory', 'w+');
        fwrite($input, "hidden\n");
        rewind($input);

        $calls = array();
        $controller = static function (bool $enable) use (&$calls): bool {
            $calls[] = $enable;

            return true;
        };

        $source = new PosixPasswordSource($input, $output, 'Linux', true, $controller);
        $password = $source->read('Password: ');

        rewind($output);
        $this->assertSame('hidden', $password);
        $this->assertSame(array(false, true), $calls);
        $this->assertSame('Password: ' . PHP_EOL, stream_get_contents($output));
    }

    /**
     * @return void
     */
    public function testWindowsTtyRefusesInsteadOfEchoingSecrets(): void
    {
        $input = fopen('php://memory', 'w+');
        $output = fopen('php://memory', 'w+');
        fwrite($input, "would-be-echoed\n");
        rewind($input);

        $source = new PosixPasswordSource($input, $output, 'Windows', true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('--password-file');
        try {
            $source->read('Password: ');
        } finally {
            rewind($output);
            $this->assertSame('', stream_get_contents($output));
        }
    }

    /**
     * @return void
     */
    public function testEchoFailureRefusesPrompt(): void
    {
        $input = fopen('php://memory', 'w+');
        $output = fopen('php://memory', 'w+');
        fwrite($input, "secret\n");
        rewind($input);

        $controller = static function (bool $enable): bool {
            return false;
        };

        $source = new PosixPasswordSource($input, $output, 'Linux', true, $controller);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hidden password input');
        $source->read('Password: ');
    }
}
