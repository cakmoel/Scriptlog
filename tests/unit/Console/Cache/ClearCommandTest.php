<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Cache\ClearCommand;
use Scriptlog\Console\Contract\CacheGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ClearCommandTest extends TestCase
{
    public function testClearAllDryRunListsFiles(): void
    {
        $gw = $this->gateway(array('public/cache/index.html', 'public/files/cache/translations/en.json'));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--dry-run')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('dry-run', $gw->mode);
        $this->assertSame('all', $gw->family);
        $this->assertStringContainsString('index.html', stream_get_contents($out));
    }

    public function testClearSpecificFamily(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--cache=page', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('page', $gw->family);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame('cache:clear', $payload['command']);
    }

    public function testUnknownFamilyIsUsage(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--cache=bogus')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function gateway(array $cleared): object
    {
        return new class($cleared) implements CacheGateway {
            public $cleared;
            public $mode = null;
            public $family = null;
            public function __construct(array $cleared) { $this->cleared = $cleared; }
            public function clear(string $cache = 'all'): array { $this->mode = 'clear'; $this->family = $cache; return $this->cleared; }
            public function dryRun(string $cache = 'all'): array { $this->mode = 'dry-run'; $this->family = $cache; return $this->cleared; }
        };
    }
}
