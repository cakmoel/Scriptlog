<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Adapter\NullAuditLog;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Guard\AuditGuard;
use Scriptlog\Console\Guard\ConfirmationGuard;
use Scriptlog\Console\Guard\DryRunGuard;
use Scriptlog\Console\Guard\EnvironmentGuard;
use Scriptlog\Console\Guard\PermissionGuard;
use Scriptlog\Console\Guard\SapiGuard;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Contract\AuditLog;

/**
 * Tests for CLI guards.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class GuardTest extends TestCase
{
    /**
     * @return void
     */
    public function testSapiGuardPassesInCli(): void
    {
        $guard = new SapiGuard();
        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'about')), $this->output()));
        $this->assertSame(ExitCode::FORBIDDEN, $guard->exitCode());
    }

    /**
     * @return void
     */
    public function testEnvironmentGuardRefusesProductionMutationWithoutAck(): void
    {
        $guard = new EnvironmentGuard(false);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $output = new Output($out, $err, false, 1);

        $this->assertFalse($guard->passes($this->input(array('scriptlog', 'user:delete', '1')), $output));
        rewind($err);
        $this->assertStringContainsString('production', strtolower(stream_get_contents($err)));
    }

    /**
     * @return void
     */
    public function testEnvironmentGuardAllowsProductionMutationWithAck(): void
    {
        $guard = new EnvironmentGuard(false);
        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'user:delete', '1', '--env=production')), $this->output()));
    }

    /**
     * @return void
     */
    public function testPermissionGuardAllowsWhenAllowListEmpty(): void
    {
        $guard = new PermissionGuard(array());
        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'user:list')), $this->output()));
    }

    /**
     * @return void
     */
    public function testPermissionGuardRefusesUnknownOsUser(): void
    {
        $guard = new PermissionGuard(array('root'), 'nobody');
        $this->assertFalse($guard->passes($this->input(array('scriptlog', 'user:list')), $this->output()));
    }

    /**
     * @return void
     */
    public function testDryRunGuardReportsActiveState(): void
    {
        $guard = new DryRunGuard();
        $this->assertTrue($guard->isActive($this->input(array('scriptlog', 'user:delete', '1', '--dry-run'))));
        $this->assertFalse($guard->isActive($this->input(array('scriptlog', 'user:delete', '1'))));
    }

    /**
     * @return void
     */
    public function testDryRunGuardPassesThrough(): void
    {
        $guard = new DryRunGuard();
        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'user:delete', '1', '--dry-run')), $this->output()));
    }

    /**
     * @return void
     */
    public function testConfirmationGuardFailsClosedWithoutInteraction(): void
    {
        $in = fopen('php://memory', 'r');
        $guard = new ConfirmationGuard('Delete user?', $in);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $output = new Output($out, $err, false, 1);

        $this->assertFalse($guard->passes($this->input(array('scriptlog', 'user:delete', '1', '--no-interaction')), $output));
    }

    /**
     * @return void
     */
    public function testConfirmationGuardAcceptsYes(): void
    {
        $in = fopen('php://memory', 'w+');
        fwrite($in, "yes\n");
        rewind($in);
        $guard = new ConfirmationGuard('Delete user?', $in);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $output = new Output($out, $err, false, 1);

        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'user:delete', '1')), $output));
        $this->assertTrue($guard->hasConfirmed());
    }

    public function testConfirmationGuardSkipsDryRunAndResetsConfirmation(): void
    {
        $in = fopen('php://memory', 'r');
        $guard = new ConfirmationGuard('Delete user?', $in);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $output = new Output($out, $err, false, 1);

        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'user:delete', '1', '--dry-run')), $output));
        $this->assertFalse($guard->hasConfirmed());
        $this->assertTrue($guard->passes($this->input(array('scriptlog', 'user:delete', '1', '--force')), $output));
        $this->assertTrue($guard->hasConfirmed());
        $this->assertFalse($guard->passes($this->input(array('scriptlog', 'user:delete', '1', '--no-interaction')), $output));
        $this->assertFalse($guard->hasConfirmed());
    }

    /**
     * @return void
     */
    public function testConfirmedGuardAllowsHandlerWithoutForce(): void
    {
        $in = fopen('php://memory', 'w+');
        fwrite($in, "yes\n");
        rewind($in);
        $command = new class extends AbstractCommand {
            /**
             * @return string
             */
            public function description(): string
            {
                return 'Delete';
            }

            /**
             * @return string
             */
            public function usage(): string
            {
                return 'delete';
            }

            /**
             * @param Input $input Parsed command line
             * @param Output $output Presenter
             * @return int
             */
            protected function handle(Input $input, Output $output): int
            {
                return $this->isConfirmed($input) ? ExitCode::SUCCESS : ExitCode::FORBIDDEN;
            }
        };
        $command->setGuards(new ConfirmationGuard('Delete?', $in));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');

        $code = $command->execute(
            $this->input(array('scriptlog', 'delete')),
            new Output($out, $err, false, 1)
        );

        $this->assertSame(ExitCode::SUCCESS, $code);
    }

    /**
     * @return void
     */
    public function testAuditGuardRecordsExecution(): void
    {
        $events = array();
        $log = new class($events) implements AuditLog {
            /** @var array<int, array<string,mixed>> */
            public $events;

            /**
             * @param array<int, array<string,mixed>> $events
             */
            public function __construct(array &$events)
            {
                $this->events = &$events;
            }

            public function record(string $command, array $arguments, string $osUser, string $cwd, int $exitCode): void
            {
                $this->events[] = array(
                    'command' => $command,
                    'arguments' => $arguments,
                    'os_user' => $osUser,
                    'cwd' => $cwd,
                    'exit_code' => $exitCode,
                );
            }
        };

        $guard = new AuditGuard($log, 'tester');
        $guard->record($this->input(array('scriptlog', 'user:list', '--json')), 0);

        $this->assertCount(1, $log->events);
        $this->assertSame('user:list', $log->events[0]['command']);
        $this->assertSame(0, $log->events[0]['exit_code']);
    }

    /**
     * @param array<int,string> $argv
     * @return Input
     */
    private function input(array $argv): Input
    {
        return Input::fromArgv($argv);
    }

    /**
     * @return Output
     */
    private function output(): Output
    {
        return new Output(fopen('php://memory', 'w+'), fopen('php://memory', 'w+'), false, 1);
    }
}
