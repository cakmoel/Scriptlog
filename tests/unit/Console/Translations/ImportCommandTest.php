<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Translations\ImportCommand;
use Scriptlog\Console\Contract\TranslationGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ImportCommandTest extends TestCase
{
    public function testImportCallsGateway(): void
    {
        $gw = $this->gateway();
        $file = tempnam(sys_get_temp_dir(), 'trans');
        file_put_contents($file, json_encode(array('greeting' => 'Hello')));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:import', 'en', $file)), new Output($out, $err, false, 1));
        @unlink($file);
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('en', $gw->imported);
        $this->assertSame(1, $gw->importedCount);
    }

    public function testImportMissingArgsIsUsage(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:import', 'en')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testImportMissingFileIsUsage(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:import', 'en', '/nonexistent/file.json')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testImportRejectsListShape(): void
    {
        $this->assertImportJsonIsUsage(array('Just a string'));
    }

    public function testImportRejectsNonStringValue(): void
    {
        $this->assertImportJsonIsUsage(array('greeting' => array('nested')));
    }

    public function testImportRejectsEmptyValue(): void
    {
        $this->assertImportJsonIsUsage(array('greeting' => '   '));
    }

    public function testImportRejectsInvalidKey(): void
    {
        $this->assertImportJsonIsUsage(array('bad key!' => 'Hello'));
    }

    private function assertImportJsonIsUsage(array $payload): void
    {
        $gw = $this->gateway();
        $file = tempnam(sys_get_temp_dir(), 'trans');
        file_put_contents($file, json_encode($payload));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'translations:import', 'en', $file)), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::USAGE, $code);
        $this->assertNull($gw->imported);
    }

    private function gateway(): object
    {
        return new class implements TranslationGateway {
            public $imported = null;
            public $importedCount = 0;
            public function export(string $code): array { return array(); }
            public function import(string $code, array $translations): int { $this->imported = $code; $this->importedCount = count($translations); return count($translations); }
            public function cache(string $code): void { }
        };
    }
}
