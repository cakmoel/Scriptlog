<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Adapter\NullAuditLog;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Guard\AuditGuard;
use Scriptlog\Console\Guard\ConfirmationGuard;
use Scriptlog\Console\Guard\DryRunGuard;
use Scriptlog\Console\Guard\EnvironmentGuard;
use Scriptlog\Console\Guard\GuardFactory;
use Scriptlog\Console\Guard\PermissionGuard;
use Scriptlog\Console\Guard\SapiGuard;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for central CLI guard construction and attachment.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class GuardFactoryTest extends TestCase
{
    /**
     * @return void
     */
    public function testReadOnlyCommandsReceiveOnlySapiAndAuditGuards(): void
    {
        $command = $this->dummyCommand();
        (new GuardFactory(true))->attachReadOnly($command, new NullAuditLog());

        $guards = $this->guardsOf($command);
        $this->assertCount(2, $guards);
        $this->assertInstanceOf(SapiGuard::class, $guards[0]);
        $this->assertInstanceOf(AuditGuard::class, $guards[1]);
    }

    /**
     * @return void
     */
    public function testMutatingCommandsReceiveEnvironmentPermissionDryRunAndAuditGuards(): void
    {
        $command = $this->dummyCommand();
        (new GuardFactory(true))->attachMutation($command, new NullAuditLog());

        $guards = $this->guardsOf($command);
        $this->assertCount(5, $guards);
        $this->assertInstanceOf(SapiGuard::class, $guards[0]);
        $this->assertInstanceOf(EnvironmentGuard::class, $guards[1]);
        $this->assertInstanceOf(PermissionGuard::class, $guards[2]);
        $this->assertInstanceOf(DryRunGuard::class, $guards[3]);
        $this->assertInstanceOf(AuditGuard::class, $guards[4]);
    }

    /**
     * @return void
     */
    public function testDestructiveCommandsAddConfirmationBeforeAudit(): void
    {
        $command = $this->dummyCommand();
        (new GuardFactory(true))->attachMutation($command, new NullAuditLog(), 'Proceed?');

        $guards = $this->guardsOf($command);
        $this->assertCount(6, $guards);
        $this->assertInstanceOf(ConfirmationGuard::class, $guards[4]);
        $this->assertInstanceOf(AuditGuard::class, $guards[5]);
    }

    /**
     * @return void
     */
    public function testEnvironmentAllowListParsesCommaSeparatedUsers(): void
    {
        putenv('CLI_ADMIN_USERS= alice, bob ,alice,,carol ');
        try {
            $factory = GuardFactory::fromEnvironment();
        } finally {
            putenv('CLI_ADMIN_USERS');
        }

        $readAllowedUsers = \Closure::bind(static function (GuardFactory $guards): array {
            return $guards->allowedUsers;
        }, null, GuardFactory::class);
        $this->assertSame(array('alice', 'bob', 'carol'), $readAllowedUsers($factory));
    }

    /**
     * @return void
     */
    public function testEnvironmentGuardRefusesProductionMutationThroughFactory(): void
    {
        $command = $this->dummyCommand();
        (new GuardFactory(false))->attachMutation($command, new NullAuditLog(), 'Proceed?');

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = $command->execute(
            Input::fromArgv(array('scriptlog', 'dummy')),
            new Output($out, $err, false, 1)
        );
        rewind($err);

        $this->assertSame(ExitCode::FORBIDDEN, $code);
        $this->assertStringContainsString('production', strtolower(stream_get_contents($err)));
    }

    /**
     * @return AbstractCommand
     */
    private function dummyCommand(): AbstractCommand
    {
        return new class extends AbstractCommand {
            /**
             * @return string
             */
            public function description(): string
            {
                return 'Dummy';
            }

            /**
             * @return string
             */
            public function usage(): string
            {
                return 'dummy';
            }

            /**
             * @param Input $input Parsed command line
             * @param Output $output Presenter
             * @return int
             */
            protected function handle(Input $input, Output $output): int
            {
                return ExitCode::SUCCESS;
            }
        };
    }

    /**
     * @param AbstractCommand $command Command instance
     * @return array<int, object>
     */
    private function guardsOf(AbstractCommand $command): array
    {
        $readGuards = \Closure::bind(static function (AbstractCommand $target): array {
            return $target->guards;
        }, null, AbstractCommand::class);

        return $readGuards($command);
    }
}
