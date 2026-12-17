<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\ImportCommand;
use Scriptlog\Console\Command\ExportCommand;
use Scriptlog\Console\Contract\ImportGateway;
use Scriptlog\Console\Contract\ExportGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ImportExportCommandTest extends TestCase
{
    public function testImportDryRunUsesPreview(): void
    {
        $gw = $this->importGateway();
        $file = sys_get_temp_dir() . '/sl-import-' . bin2hex(random_bytes(3)) . '.json';
        file_put_contents($file, '{"posts":[]}');
        $out = fopen('php://memory', 'w+'); $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'import', $file, '--source=scriptlog', '--dry-run')), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->previewed);
        $this->assertSame(0, $gw->imported);
    }

    public function testImportForceRunsImport(): void
    {
        $gw = $this->importGateway();
        $file = sys_get_temp_dir() . '/sl-import-' . bin2hex(random_bytes(3)) . '.json';
        file_put_contents($file, '{"posts":[]}');
        $out = fopen('php://memory', 'w+'); $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'import', $file, '--source=scriptlog', '--force')), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->imported);
    }

    public function testExportWritesFile(): void
    {
        $gw = $this->exportGateway();
        $file = sys_get_temp_dir() . '/sl-export-' . bin2hex(random_bytes(3)) . '.json';
        $out = fopen('php://memory', 'w+'); $err = fopen('php://memory', 'w+');
        $code = (new ExportCommand($gw, sys_get_temp_dir()))->execute(Input::fromArgv(array('scriptlog', 'export', '--format=scriptlog', '--output=' . $file)), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertFileExists($file);
        $this->assertSame('scriptlog', $gw->lastFormat);
        @unlink($file);
    }

    public function testExportFormatWordPressIsNotTreatedAsGlobalOutputFormat(): void
    {
        $gw = $this->exportGateway();
        $file = sys_get_temp_dir() . '/sl-export-' . bin2hex(random_bytes(3)) . '.xml';
        $registry = new \Scriptlog\Console\CommandRegistry();
        $registry->register('export', 'Export', static function () use ($gw): \Scriptlog\Console\Command {
            return new ExportCommand($gw, sys_get_temp_dir());
        });
        $out = fopen('php://memory', 'w+'); $err = fopen('php://memory', 'w+');
        $app = new \Scriptlog\Console\Application(new Output($out, $err, false, 1), 'Scriptlog CLI', '1.16.1', $registry);
        $code = $app->run(array('scriptlog', 'export', '--format=wordpress', '--output=' . $file));
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('wordpress', $gw->lastFormat);
        @unlink($file);
    }

    public function testImportRejectsUnsupportedSource(): void
    {
        $gw = $this->importGateway();
        $file = sys_get_temp_dir() . '/sl-import-' . bin2hex(random_bytes(3)) . '.json';
        file_put_contents($file, '{"posts":[]}');
        $out = fopen('php://memory', 'w+'); $err = fopen('php://memory', 'w+');
        $code = (new ImportCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'import', $file, '--source=unknown', '--dry-run')), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::USAGE, $code);
        $this->assertSame(0, $gw->previewed);
    }

    private function importGateway(): object
    {
        return new class implements ImportGateway {
            public $previewed = 0; public $imported = 0;
            public function preview(string $content, string $source): array { $this->previewed++; return array('source' => $source, 'posts' => 1); }
            public function import(string $content, string $source): array { $this->imported++; return array('source' => $source, 'imported' => 1); }
        };
    }

    private function exportGateway(): object
    {
        return new class implements ExportGateway {
            public $lastFormat = '';
            public function export(string $format): string { $this->lastFormat = $format; return '{"format":"' . $format . '"}'; }
        };
    }
}
