<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Theme\DeactivateCommand;
use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ThemeDeactivateCommandTest extends TestCase
{
    public function testDeactivateCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeactivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:deactivate', 'Blog Theme')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Blog Theme', $gw->deactivated);
    }

    public function testDeactivateMissingTitle(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeactivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:deactivate')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testDeactivateFailureReturnsFailure(): void
    {
        $gw = $this->gateway(false);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeactivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:deactivate', 'Blog Theme')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::FAILURE, $code);
    }

    private function gateway(bool $succeeds = true): object
    {
        return new class($succeeds) implements ThemeGateway {
            public $succeeds;
            public $activated = null;
            public $deactivated = null;
            public function __construct(bool $succeeds) { $this->succeeds = $succeeds; }
            public function list(): array { return array(); }
            public function activate(string $title): array { $this->activated = $title; return array('success' => true, 'message' => 'activated'); }
            public function deactivate(string $title): bool { $this->deactivated = $title; return $this->succeeds; }
        };
    }
}
