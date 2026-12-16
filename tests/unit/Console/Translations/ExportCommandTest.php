<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Translations\ExportCommand;
use Scriptlog\Console\Contract\TranslationGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ExportCommandTest extends TestCase
{
    public function testExportCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ExportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:export', 'en', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('en', $gw->exported);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame('translations:export', $payload['command']);
    }

    public function testExportMissingCodeIsUsage(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ExportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:export')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function gateway(): object
    {
        return new class implements TranslationGateway {
            public $exported = null;
            public $imported = null;
            public $cached = null;
            public function export(string $code): array { $this->exported = $code; return array('key' => 'value'); }
            public function import(string $code, array $translations): int { $this->imported = $code; return count($translations); }
            public function cache(string $code): void { $this->cached = $code; }
        };
    }
}
