<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Plugin\ActivateCommand;
use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class PluginActivateCommandTest extends TestCase
{
    public function testActivateCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:activate', 'Hello World')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Hello World', $gw->activated);
        $this->assertStringContainsString('OK', stream_get_contents($out));
    }

    public function testActivateMissingName(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:activate')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function gateway(): object
    {
        return new class implements PluginGateway {
            public $activated = null;
            public $deactivated = null;
            public function list(): array { return array(); }
            public function activate(string $name): void { $this->activated = $name; }
            public function deactivate(string $name): void { $this->deactivated = $name; }
            public function exists(string $name): bool { return true; }
        };
    }
}
