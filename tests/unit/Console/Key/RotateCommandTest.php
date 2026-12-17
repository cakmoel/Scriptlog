<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Key\RotateCommand;
use Scriptlog\Console\Contract\KeyRotationGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for key rotation command.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class RotateCommandTest extends TestCase
{
    /**
     * @return void
     */
    public function testDryRunDoesNotRotate(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $cmd = new RotateCommand($gw);
        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'key:rotate', '--dry-run')), new Output($out, $err, false, 1));
        rewind($out);
        $text = stream_get_contents($out);

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(0, $gw->rotated);
        $this->assertStringContainsString('Dry run', $text);
        $this->assertStringNotContainsString('SECRET', $text);
    }

    /**
     * @return void
     */
    public function testForcePerformsRotation(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $cmd = new RotateCommand($gw);
        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'key:rotate', '--force')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(1, $gw->rotated);
    }

    /**
     * @return void
     */
    public function testJsonOutputContainsNoKeyMaterial(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $cmd = new RotateCommand($gw);
        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'key:rotate', '--dry-run', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $raw = stream_get_contents($out);
        $payload = json_decode($raw, true);

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('key:rotate', $payload['command']);
        $this->assertTrue($payload['data']['dry_run']);
        $this->assertStringNotContainsString('SECRET', $raw);
        $this->assertStringNotContainsString('key_material', $raw);
    }

    /**
     * @return void
     */
    public function testWithoutForceIsDryRun(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $cmd = new RotateCommand($gw);
        $code = $cmd->execute(Input::fromArgv(array('scriptlog', 'key:rotate')), new Output($out, $err, false, 1));
        rewind($out);

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(0, $gw->rotated);
        $this->assertStringContainsString('Dry run', stream_get_contents($out));
    }

    /**
     * @return object
     */
    private function gateway(): object
    {
        return new class implements KeyRotationGateway {
            /** @var int */
            public $rotated = 0;
            /** @var int */
            public $previewed = 0;

            public function preview(): array
            {
                $this->previewed++;
                return array('protected_posts' => 2, 'key_path_configured' => true);
            }

            public function rotate(): array
            {
                $this->rotated++;
                return array('protected_posts' => 2, 're_encrypted' => 2);
            }
        };
    }
}
