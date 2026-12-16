<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Theme\ActivateCommand;
use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ThemeActivateCommandTest extends TestCase
{
    public function testActivateCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:activate', 'Blog Theme')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Blog Theme', $gw->activated);
        $this->assertStringContainsString('OK', stream_get_contents($out));
    }

    public function testActivateMissingTitle(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:activate')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function gateway(): object
    {
        return new class implements ThemeGateway {
            public $activated = null;
            public $deactivated = null;
            public function list(): array { return array(); }
            public function activate(string $title): array { $this->activated = $title; return array('success' => true, 'message' => 'activated'); }
            public function deactivate(string $title): bool { $this->deactivated = $title; return true; }
        };
    }
}
