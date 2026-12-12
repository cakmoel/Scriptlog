<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Config\GetCommand;
use Scriptlog\Console\Command\Config\ListCommand;
use Scriptlog\Console\Command\Config\SetCommand;
use Scriptlog\Console\Contract\ConfigGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ConfigCommandTest extends TestCase
{
    public function testGetRedactsSecretsByDefault(): void
    {
        $gw = $this->gw(array('smtp_password' => 'secret'));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new GetCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'config:get', 'smtp_password')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertStringContainsString('[REDACTED]', stream_get_contents($out));
    }

    public function testGetCanReveal(): void
    {
        $gw = $this->gw(array('smtp_password' => 'secret'));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new GetCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'config:get', 'smtp_password', '--reveal')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertStringContainsString('secret', stream_get_contents($out));
    }

    public function testSetCallsGateway(): void
    {
        $gw = $this->gw(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new SetCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'config:set', 'site_name', 'Blog')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Blog', $gw->store['site_name']);
    }

    public function testListRedactsSecrets(): void
    {
        $gw = $this->gw(array('site_name' => 'Blog', 'smtp_password' => 'secret'));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'config:list', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('[REDACTED]', $payload['data']['items'][1]['value']);
    }

    private function gw(array $data): object
    {
        return new class($data) implements ConfigGateway {
            public $store;
            public function __construct(array $data) { $this->store = $data; }
            public function listAll(): array { $items = array(); foreach ($this->store as $k => $v) { $items[] = array('name' => $k, 'value' => $v); } return $items; }
            public function get(string $name): ?string { return $this->store[$name] ?? null; }
            public function set(string $name, string $value): void { $this->store[$name] = $value; }
        };
    }
}
