<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Theme\ActivateCommand;
use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ThemeActivateCommandTest extends TestCase
{
    public function testActivateCallsGateway(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:activate', 'Blog Theme')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Blog Theme', $gw->activated);
        $this->assertStringContainsString('OK', stream_get_contents($out));
    }

    public function testActivateMissingTitle(): void
    {
        $gw = $this->gateway();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:activate')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testActivateFailureReturnsFailure(): void
    {
        $gw = $this->gateway(false);
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ActivateCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'theme:activate', 'Premium Theme')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::FAILURE, $code);
        $this->assertSame('Premium Theme', $gw->activated);
    }

    public function testGatewayRejectsPremiumThemeWithoutLicense(): void
    {
        $themeDao = $this->createMock(\Scriptlog\Dao\ThemeDao::class);
        $themeDao->method('findThemes')->willReturn(array(
            array('ID' => 7, 'theme_title' => 'Premium', 'theme_directory' => 'premium-missing', 'theme_type' => 'premium', 'theme_status' => 'N'),
        ));
        $themeDao->method('findTheme')->with(7, $this->isInstanceOf(\Scriptlog\Core\Sanitize::class))->willReturn(array(
            'ID' => 7, 'theme_title' => 'Premium', 'theme_directory' => 'premium-missing', 'theme_type' => 'premium', 'theme_status' => 'N',
        ));
        $themeDao->expects($this->never())->method('activateTheme');
        $service = new \Scriptlog\Service\ThemeService(
            $themeDao,
            $this->createMock(\Scriptlog\Core\FormValidator::class),
            $this->createMock(\Scriptlog\Core\Sanitize::class),
            $this->cacheVersion()
        );
        $gateway = new \Scriptlog\Console\Adapter\ServiceThemeGateway($service);
        $result = $gateway->activate('Premium');
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('license key', $result['message']);
    }

    private function cacheVersion(): object
    {
        $cacheVersion = $this->createMock(\Scriptlog\Service\CacheVersionInterface::class);
        $cacheVersion->method('bumpWithin')->willReturnCallback(function (callable $work) {
            return $work();
        });
        return $cacheVersion;
    }

    private function gateway(bool $succeeds = true): object
    {
        return new class($succeeds) implements ThemeGateway {
            public $succeeds;
            public $activated = null;
            public $deactivated = null;
            public function __construct(bool $succeeds) { $this->succeeds = $succeeds; }
            public function list(): array { return array(); }
            public function activate(string $title): array {
                $this->activated = $title;
                return $this->succeeds
                    ? array('success' => true, 'message' => 'activated')
                    : array('success' => false, 'message' => 'requires license');
            }
            public function deactivate(string $title): bool { $this->deactivated = $title; return $this->succeeds; }
        };
    }
}
