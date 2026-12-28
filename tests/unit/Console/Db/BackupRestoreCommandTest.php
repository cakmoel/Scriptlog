<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Db\BackupCommand;
use Scriptlog\Console\Command\Db\RestoreCommand;
use Scriptlog\Console\Contract\DbDumpGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class BackupRestoreCommandTest extends TestCase
{
    public function testBackupDryRunDoesNotWrite(): void
    {
        $gw = $this->gw();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new BackupCommand($gw, sys_get_temp_dir()))->execute(Input::fromArgv(array('scriptlog', 'db:backup', '--dry-run')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(0, $gw->dumped);
    }

    public function testBackupWritesFile(): void
    {
        $gw = $this->gw();
        $dir = sys_get_temp_dir() . '/sl-bak-' . bin2hex(random_bytes(3));
        mkdir($dir, 0700, true);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new BackupCommand($gw, $dir))->execute(Input::fromArgv(array('scriptlog', 'db:backup', '--output=' . $dir . '/dump.sql', '--force')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->dumped);
        @unlink($dir . '/dump.sql'); @rmdir($dir);
    }

    public function testRestoreRequiresForce(): void
    {
        $gw = $this->gw();
        $file = sys_get_temp_dir() . '/sl-restore-' . bin2hex(random_bytes(3)) . '.sql';
        file_put_contents($file, 'SELECT 1;');
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new RestoreCommand($gw, sys_get_temp_dir()))->execute(Input::fromArgv(array('scriptlog', 'db:restore', $file)), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::SUCCESS, $code); // dry-run default
        $this->assertSame(0, $gw->restored);
    }

    public function testRestoreWithForceRuns(): void
    {
        $gw = $this->gw();
        $file = sys_get_temp_dir() . '/sl-restore-' . bin2hex(random_bytes(3)) . '.sql';
        file_put_contents($file, 'SELECT 1;');
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new RestoreCommand($gw, sys_get_temp_dir()))->execute(Input::fromArgv(array('scriptlog', 'db:restore', $file, '--force')), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->restored);
    }

    public function testBackupGzipDefaultOutputUsesGzExtension(): void
    {
        $gw = $this->gw();
        $dir = sys_get_temp_dir() . '/sl-bak-' . bin2hex(random_bytes(3));
        mkdir($dir, 0700, true);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new BackupCommand($gw, $dir))->execute(Input::fromArgv(array('scriptlog', 'db:backup', '--gzip', '--force')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->dumped);
        $this->assertTrue($gw->lastGzip);
        $this->assertStringEndsWith('.sql.gz', (string) $gw->lastOutput);
        @unlink((string) $gw->lastOutput);
        @rmdir($dir);
    }

    public function testRestoreAcceptsGzExtension(): void
    {
        $gw = $this->gw();
        $file = sys_get_temp_dir() . '/sl-restore-' . bin2hex(random_bytes(3)) . '.sql.gz';
        file_put_contents($file, 'not-gzip-but-extension-is-validated-first');
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new RestoreCommand($gw, sys_get_temp_dir()))->execute(Input::fromArgv(array('scriptlog', 'db:restore', $file, '--force')), new Output($out, $err, false, 1));
        @unlink($file);

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->restored);
    }

    private function gw(): object
    {
        return new class implements DbDumpGateway {
            public $dumped = 0;
            public $restored = 0;
            public $lastOutput = null;
            public $lastGzip = false;
            public function dump(string $output, bool $gzip = false): array { $this->dumped++; $this->lastOutput = $output; $this->lastGzip = $gzip; @file_put_contents($output, "-- dump\n"); return array('output' => $output, 'tables' => 1, 'driver' => 'pdo'); }
            public function restore(string $file): array { $this->restored++; return array('file' => $file, 'driver' => 'pdo'); }
            public function describe(): string { return 'pdo'; }
        };
    }
}
