<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Application;
use Scriptlog\Console\Command;
use Scriptlog\Console\CommandRegistry;
use Scriptlog\Console\Exception\PermissionException;
use Scriptlog\Console\Exception\UnavailableException;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for the CLI kernel.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class ApplicationTest extends TestCase
{
    /**
     * @return void
     */
    public function testVersionFlagPrintsVersion(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(0, $app->run(array('scriptlog', '--version')));
        rewind($out);
        rewind($err);
        $this->assertStringContainsString('Scriptlog CLI 1.15.1', stream_get_contents($out));
    }

    /**
     * @return void
     */
    public function testHelpListsRegisteredCommands(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(0, $app->run(array('scriptlog', 'help')));
        rewind($out);
        rewind($err);
        $this->assertStringContainsString('about', stream_get_contents($out));
    }

    /**
     * @return void
     */
    public function testUnknownCommandReturnsUsageCodeAndSuggests(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(2, $app->run(array('scriptlog', 'abou')));
        rewind($out);
        rewind($err);
        $this->assertStringContainsString('Unknown command', stream_get_contents($err));
        $this->assertStringContainsString('Did you mean', stream_get_contents($out));
    }

    /**
     * @return void
     */
    public function testHelpForOneCommandShowsUsage(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(0, $app->run(array('scriptlog', 'help', 'about')));
        rewind($out);
        $this->assertStringContainsString('Usage: about', stream_get_contents($out));
    }

    /**
     * @return void
     */
    public function testListAliasShowsCommandList(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(0, $app->run(array('scriptlog', 'list')));
        rewind($out);
        $this->assertStringContainsString('about', stream_get_contents($out));
    }

    /**
     * @return void
     */
    public function testFormatJsonAliasProducesJson(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(0, $app->run(array('scriptlog', 'about', '--format=json')));
        rewind($out);
        $decoded = json_decode(stream_get_contents($out), true);

        $this->assertSame('scriptlog-cli/1', $decoded['schema']);
        $this->assertSame('about', $decoded['command']);
    }

    /**
     * @return void
     */
    public function testInvalidFormatReturnsUsageCode(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(2, $app->run(array('scriptlog', 'about', '--format=xml')));
        rewind($err);
        $this->assertStringContainsString('--format', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testConflictingFormatReturnsUsageCode(): void
    {
        list($out, $err, $app) = $this->makeApp();

        $this->assertSame(2, $app->run(array('scriptlog', 'about', '--json', '--format=plain')));
        rewind($out);
        rewind($err);
        $decoded = json_decode(stream_get_contents($out), true);

        $this->assertSame('usage', $decoded['errors'][0]['type']);
        $this->assertStringContainsString('conflicts', $decoded['errors'][0]['message']);
        $this->assertSame('', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testCommandPermissionExceptionMapsToForbiddenCode(): void
    {
        list($out, $err, $app) = $this->makeAppWithCommand('deny', function (): Command {
            return $this->permissionCommand();
        });

        $this->assertSame(3, $app->run(array('scriptlog', 'deny')));
        rewind($err);
        $this->assertStringContainsString('denied by policy', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testCommandFailureAsJsonStaysOnStdout(): void
    {
        list($out, $err, $app) = $this->makeAppWithCommand('deny', function (): Command {
            return $this->permissionCommand();
        });

        $this->assertSame(3, $app->run(array('scriptlog', 'deny', '--json')));
        rewind($out);
        rewind($err);
        $decoded = json_decode(stream_get_contents($out), true);

        $this->assertSame('permission', $decoded['errors'][0]['type']);
        $this->assertSame('denied by policy', $decoded['errors'][0]['message']);
        $this->assertSame('', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testCommandUnavailableExceptionMapsToUnavailableCode(): void
    {
        list($out, $err, $app) = $this->makeAppWithCommand('gone', static function (): Command {
            return new class implements Command {
                /**
                 * @return string
                 */
                public function description(): string
                {
                    return 'Gone';
                }

                /**
                 * @return string
                 */
                public function usage(): string
                {
                    return 'gone';
                }

                /**
                 * @param Input $input Parsed command line
                 * @param Output $output Presenter
                 * @return int
                 */
                public function execute(Input $input, Output $output): int
                {
                    throw new UnavailableException('database missing');
                }
            };
        });

        $this->assertSame(69, $app->run(array('scriptlog', 'gone')));
    }

    /**
     * @return Command
     */
    private function permissionCommand(): Command
    {
        return new class implements Command {
            /**
             * @return string
             */
            public function description(): string
            {
                return 'Deny';
            }

            /**
             * @return string
             */
            public function usage(): string
            {
                return 'deny';
            }

            /**
             * @param Input $input Parsed command line
             * @param Output $output Presenter
             * @return int
             */
            public function execute(Input $input, Output $output): int
            {
                throw new PermissionException('denied by policy');
            }
        };
    }

    /**
     * @return array{0:resource,1:resource,2:Application}
     */
    private function makeApp(): array
    {
        $registry = new CommandRegistry();
        $registry->register('about', 'Show version and runtime information', static function () {
            return new \Scriptlog\Console\Command\AboutCommand();
        });

        return $this->makeAppWithRegistry($registry);
    }

    /**
     * @param string $name Command name
     * @param callable $factory Command factory
     * @return array{0:resource,1:resource,2:Application}
     */
    private function makeAppWithCommand(string $name, callable $factory): array
    {
        $registry = new CommandRegistry();
        $registry->register($name, 'Test command', $factory);

        return $this->makeAppWithRegistry($registry);
    }

    /**
     * @param CommandRegistry $registry Command registry
     * @return array{0:resource,1:resource,2:Application}
     */
    private function makeAppWithRegistry(CommandRegistry $registry): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');

        return array($out, $err, new Application(new Output($out, $err, false, 1), 'Scriptlog CLI', '1.15.1', $registry));
    }
}
