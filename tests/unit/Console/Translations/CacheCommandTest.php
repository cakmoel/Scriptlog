<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Translations\CacheCommand;
use Scriptlog\Console\Contract\TranslationGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class TranslationsCacheCommandTest extends TestCase
{
    public function testCacheCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new CacheCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:cache', 'en', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('en', $gw->cached);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame('translations:cache', $payload['command']);
    }

    public function testCacheMissingCodeIsUsage(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new CacheCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:cache')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function gateway(): object
    {
        return new class implements TranslationGateway {
            public $cached = null;
            public function export(string $code): array { return array(); }
            public function import(string $code, array $translations): int { return 0; }
            public function cache(string $code): void { $this->cached = $code; }
        };
    }
}
