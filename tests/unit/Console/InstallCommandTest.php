<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\InstallCommand;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\InstallService;

final class InstallCommandTest extends TestCase
{
    public function testDryRunValidatesAndReportsPlan(): void
    {
        $dbPass = tempnam(sys_get_temp_dir(), 'slpw');
        $adminPass = tempnam(sys_get_temp_dir(), 'slap');
        file_put_contents($dbPass, "dbpass\n");
        file_put_contents($adminPass, "adminpass\n");

        $service = $this->getMockBuilder(InstallService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('install'))
            ->getMock();
        $service->expects($this->once())->method('install')->with($this->callback(static function ($opts) {
            return $opts['db_name'] === 'blogware' && $opts['db_pass'] === 'dbpass' && $opts['admin_pass'] === 'adminpass';
        }), true)->willReturn(array('dry_run' => true, 'planned' => array('db_name' => 'blogware'), 'applied' => array()));

        $cmd = new InstallCommand($service);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'install', '--db-name=blogware', '--db-user=root', '--db-pass-file=' . $dbPass, '--admin-user=admin', '--admin-email=admin@example.com', '--admin-pass-file=' . $adminPass, '--app-url=http://localhost', '--dry-run')), new Output($out, $err, false, 1));

        @unlink($dbPass);
        @unlink($adminPass);

        $this->assertSame(ExitCode::SUCCESS, $code);
    }

    public function testMissingRequiredOptionFails(): void
    {
        $service = $this->getMockBuilder(InstallService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('install'))
            ->getMock();
        $service->method('install')->willThrowException(new UsageException('Missing required option: --db-name'));

        $cmd = new InstallCommand($service);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');

        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'install')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::USAGE, $code);
    }
}
