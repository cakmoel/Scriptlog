<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Db\SeedCommand;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\SeedService;

final class SeedCommandTest extends TestCase
{
    public function testDryRunDoesNotSeed(): void
    {
        $service = $this->getMockBuilder(SeedService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('seed'))
            ->getMock();
        $service->expects($this->once())->method('seed')->with(true)->willReturn(array(
            'dry_run' => true,
            'applied' => array(),
            'skipped' => array(),
            'planned' => array('i18n', 'privacy_policy', 'default_settings'),
        ));

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new SeedCommand($service))->execute(Input::fromArgv(array('scriptlog', 'db:seed', '--dry-run')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        rewind($out);
        $this->assertStringContainsString('Dry run', stream_get_contents($out));
    }

    public function testSeedReportsApplied(): void
    {
        $service = $this->getMockBuilder(SeedService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('seed'))
            ->getMock();
        $service->expects($this->once())->method('seed')->with(false)->willReturn(array(
            'dry_run' => false,
            'applied' => array('i18n'),
            'skipped' => array('privacy_policy'),
            'planned' => array(),
        ));

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new SeedCommand($service))->execute(Input::fromArgv(array('scriptlog', 'db:seed', '--json')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        rewind($out);
        $json = json_decode(stream_get_contents($out), true);
        $this->assertSame(array('i18n'), $json['data']['applied']);
    }
}
