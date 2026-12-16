<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Lang\ListCommand;
use Scriptlog\Console\Contract\LanguageGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class LangListCommandTest extends TestCase
{
    public function testListRendersTable(): void
    {
        $gw = $this->gateway(array(
            array(
                'code' => 'en',
                'name' => 'English',
                'native' => 'English',
                'direction' => 'ltr',
                'is_default' => 1,
                'is_active' => 1,
            ),
            array(
                'code' => 'ar',
                'name' => 'Arabic',
                'native' => 'العربية',
                'direction' => 'rtl',
                'is_default' => 0,
                'is_active' => 1,
            ),
        ));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'lang:list')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $content = stream_get_contents($out);
        $this->assertStringContainsString('English', $content);
        $this->assertStringContainsString('Arabic', $content);
    }

    public function testListJson(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ListCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'lang:list', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('lang:list', $payload['command']);
        $this->assertSame(array(), $payload['data']['items']);
    }

    private function gateway(array $items): object
    {
        return new class($items) implements LanguageGateway {
            public $items;
            public function __construct(array $items) { $this->items = $items; }
            public function list(): array { return $this->items; }
        };
    }
}
