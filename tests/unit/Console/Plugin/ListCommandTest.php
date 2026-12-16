<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Plugin\ListCommand;
use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class PluginListCommandTest extends TestCase
{
    public function testListRendersTable(): void
    {
        $gw = $this->gateway(array(
            array(
                'id' => 1,
                'name' => 'Hello World',
                'directory' => 'hello-world',
                'status' => 'Y',
                'level' => 'administrator',
            ),
        ));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:list')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertStringContainsString('Hello World', stream_get_contents($out));
    }

    public function testListEmpty(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:list')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertStringContainsString('ID', stream_get_contents($out));
    }

    public function testListJson(): void
    {
        $gw = $this->gateway(array(
            array(
                'id' => 2,
                'name' => 'Contact Form',
                'directory' => 'contact-form',
                'status' => 'N',
                'level' => 'editor',
            ),
        ));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'plugin:list', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('scriptlog-cli/1', $payload['schema']);
        $this->assertSame('plugin:list', $payload['command']);
        $this->assertSame(array(), $payload['errors']);
        $this->assertCount(1, $payload['data']['items']);
        $this->assertSame('Contact Form', $payload['data']['items'][0]['name']);
    }

    private function gateway(array $items): object
    {
        return new class($items) implements PluginGateway {
            public $items;
            public function __construct(array $items) { $this->items = $items; }
            public function list(): array { return $this->items; }
            public function activate(string $name): void { }
            public function deactivate(string $name): void { }
            public function exists(string $name): bool { return false; }
        };
    }
}
