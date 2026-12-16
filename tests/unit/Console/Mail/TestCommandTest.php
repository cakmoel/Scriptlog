<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Mail\TestCommand;
use Scriptlog\Console\Contract\MailGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class TestCommandTest extends TestCase
{
    public function testTestSendsMail(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new TestCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'mail:test', '--to=admin@example.com')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('admin@example.com', $gw->to);
    }

    public function testTestMissingToIsUsage(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new TestCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'mail:test')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testTestInvalidToIsUsage(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new TestCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'mail:test', '--to=not-an-email')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function gateway(): object
    {
        return new class implements MailGateway {
            public $to = null;
            public function test(string $to): bool { $this->to = $to; return true; }
        };
    }
}
