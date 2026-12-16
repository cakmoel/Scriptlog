<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Plugin\DeactivateCommand;
use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class PluginDeactivateCommandTest extends TestCase
{
    public function testDeactivateCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeactivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:deactivate', 'Hello World')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Hello World', $gw->deactivated);
    }

    public function testDeactivateMissingName(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeactivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:deactivate')), new Output($out, $err, false, 1));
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
