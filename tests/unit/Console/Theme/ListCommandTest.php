<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Theme\ListCommand;
use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ThemeListCommandTest extends TestCase
{
    public function testListRendersTable(): void
    {
        $gw = $this->gateway(array(
            array(
                'id' => 1,
                'title' => 'Blog Theme',
                'directory' => 'blog',
                'type' => 'free',
                'status' => 'Y',
            ),
        ));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:list')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertStringContainsString('Blog Theme', stream_get_contents($out));
    }

    public function testListJson(): void
    {
        $gw = $this->gateway(array(
            array(
                'id' => 2,
                'title' => 'Restoblog',
                'directory' => 'restoblog',
                'type' => 'premium',
                'status' => 'N',
            ),
        ));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:list', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('theme:list', $payload['command']);
        $this->assertCount(1, $payload['data']['items']);
        $this->assertSame('Restoblog', $payload['data']['items'][0]['title']);
    }

    private function gateway(array $items): object
    {
        return new class($items) implements ThemeGateway {
            public $items;
            public function __construct(array $items) { $this->items = $items; }
            public function list(): array { return $this->items; }
            public function activate(string $title): array { return array('success' => true, 'message' => 'activated'); }
            public function deactivate(string $title): bool { return true; }
        };
    }
}
