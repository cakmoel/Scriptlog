<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Contract\PasswordSource;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\Input;
use Scriptlog\Console\Service\SecretReader;

/**
 * Tests for file and interactive secret resolution.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class SecretReaderTest extends TestCase
{
    /**
     * @return void
     */
    public function testFileOptionWinsOverInteractiveSource(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sl-secret');
        file_put_contents($file, "from-file\r\n");

        $source = $this->fakeSource('from-prompt');
        $reader = new SecretReader($source);
        $value = $reader->read(
            Input::fromArgv(array('scriptlog', 'user:create', '--password-file=' . $file)),
            'password-file',
            'Password: '
        );

        @unlink($file);
        $this->assertSame('from-file', $value);
        $this->assertSame(array(), $source->prompts);
    }

    /**
     * @return void
     */
    public function testInteractivePromptUsedWhenFileAbsent(): void
    {
        $source = $this->fakeSource('prompt-value');
        $reader = new SecretReader($source);
        $value = $reader->read(
            Input::fromArgv(array('scriptlog', 'user:create')),
            'password-file',
            'Password: '
        );

        $this->assertSame('prompt-value', $value);
        $this->assertSame(array('Password: '), $source->prompts);
    }

    /**
     * @return void
     */
    public function testNonInteractiveModeRequiresFileOption(): void
    {
        $source = $this->fakeSource('prompt-value');
        $reader = new SecretReader($source);

        $this->expectException(UsageException::class);
        $this->expectExceptionMessage('non-interactive');
        $reader->read(
            Input::fromArgv(array('scriptlog', 'user:create', '--no-interaction')),
            'password-file',
            'Password: '
        );
    }

    /**
     * @return void
     */
    public function testOptionalSecretReturnsEmptyStringWhenAbsent(): void
    {
        $reader = new SecretReader();

        $value = $reader->read(
            Input::fromArgv(array('scriptlog', 'install', '--no-interaction')),
            'db-pass-file',
            'Database password: ',
            false
        );

        $this->assertSame('', $value);
    }

    /**
     * @param string $value Value returned by the fake source
     * @return object
     */
    private function fakeSource(string $value): object
    {
        return new class($value) implements PasswordSource {
            /** @var string */
            private $value;

            /** @var array<int, string> */
            public $prompts = array();

            /**
             * @param string $value Value to return
             */
            public function __construct(string $value)
            {
                $this->value = $value;
            }

            /**
             * @param string $prompt Prompt text
             * @return string
             */
            public function read(string $prompt): string
            {
                $this->prompts[] = $prompt;

                return $this->value;
            }
        };
    }
}
