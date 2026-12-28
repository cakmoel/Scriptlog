<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Adapter\FileCacheGateway;
use Scriptlog\Console\Command\Cache\ClearCommand;
use Scriptlog\Console\Contract\CacheGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

final class ClearCommandTest extends TestCase
{
    public function testClearAllDryRunListsFiles(): void
    {
        $gw = $this->gateway(array('public/cache/index.html', 'public/files/cache/translations/en.json'));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--dry-run')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('dry-run', $gw->mode);
        $this->assertSame('all', $gw->family);
        $this->assertStringContainsString('index.html', stream_get_contents($out));
    }

    public function testClearSpecificFamily(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--cache=page', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('page', $gw->family);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame('cache:clear', $payload['command']);
    }

    public function testUnknownFamilyIsUsage(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--cache=bogus')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testAcceptsRateLimitFamily(): void
    {
        $gw = $this->gateway(array());
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ClearCommand($gw))->execute(Input::fromArgv(array('scriptlog', 'cache:clear', '--cache=rate-limit')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('rate-limit', $gw->family);
    }

    public function testFileCacheGatewayOnlyClearsRateLimitWhenRequested(): void
    {
        $root = sys_get_temp_dir() . '/sl-cache-' . bin2hex(random_bytes(4));
        mkdir($root . '/public/cache/rate_limit', 0777, true);
        mkdir($root . '/public/files/cache/translations', 0777, true);
        file_put_contents($root . '/public/cache/page.html', 'page');
        file_put_contents($root . '/public/cache/rate_limit/ip.ratelimit', '[]');
        file_put_contents($root . '/public/files/cache/translations/en.json', '{}');

        $gateway = new FileCacheGateway($root);
        $all = $gateway->dryRun('all');
        $this->assertNotContains($root . '/public/cache/rate_limit/ip.ratelimit', $this->normalizePaths($all));

        $rate = $gateway->clear('rate-limit');
        $this->assertSame($this->normalizePaths(array($root . '/public/cache/rate_limit/ip.ratelimit')), $this->normalizePaths($rate));
        $this->assertFileExists($root . '/public/cache/page.html');
        $this->assertFileExists($root . '/public/files/cache/translations/en.json');

        @unlink($root . '/public/cache/page.html');
        @unlink($root . '/public/files/cache/translations/en.json');
        @rmdir($root . '/public/cache/rate_limit');
        @rmdir($root . '/public/files/cache/translations');
        @rmdir($root . '/public/files/cache');
        @rmdir($root . '/public/files');
        @rmdir($root . '/public/cache');
        @rmdir($root . '/public');
        @rmdir($root);
    }

    public function testFileCacheGatewayProtectsDotfilesAndIndexFiles(): void
    {
        $root = sys_get_temp_dir() . '/sl-cache-protected-' . bin2hex(random_bytes(4));
        mkdir($root . '/public/cache', 0777, true);
        mkdir($root . '/public/files/cache/translations', 0777, true);
        $protected = array(
            $root . '/public/cache/.htaccess',
            $root . '/public/cache/index.php',
            $root . '/public/cache/index.html',
            $root . '/public/files/cache/translations/.htaccess',
        );
        foreach ($protected as $path) {
            file_put_contents($path, 'protected');
        }
        $page = $root . '/public/cache/page.html';
        $translation = $root . '/public/files/cache/translations/en.json';
        file_put_contents($page, 'page');
        file_put_contents($translation, '{}');

        $gateway = new FileCacheGateway($root);
        $dryRun = $this->normalizePaths($gateway->dryRun('all'));
        sort($dryRun);
        $this->assertSame($this->normalizePaths(array($page, $translation)), $dryRun);

        $cleared = $this->normalizePaths($gateway->clear('all'));
        sort($cleared);
        $this->assertSame($this->normalizePaths(array($page, $translation)), $cleared);
        foreach ($protected as $path) {
            $this->assertFileExists($path);
            @unlink($path);
        }
        $this->assertFileDoesNotExist($page);
        $this->assertFileDoesNotExist($translation);
        @rmdir($root . '/public/files/cache/translations');
        @rmdir($root . '/public/files/cache');
        @rmdir($root . '/public/files');
        @rmdir($root . '/public/cache');
        @rmdir($root . '/public');
        @rmdir($root);
    }

    /**
     * Normalise directory separators so assertions are platform independent.
     *
     * DirectoryIterator returns native separators (backslashes on Windows),
     * while expected paths in this test are built with forward slashes.
     *
     * @param array<int, string> $paths Paths to normalise
     * @return array<int, string>
     */
    private function normalizePaths(array $paths): array
    {
        return array_map(static function (string $path): string {
            return str_replace('\\', '/', $path);
        }, $paths);
    }

    private function gateway(array $cleared): object
    {
        return new class($cleared) implements CacheGateway {
            public $cleared;
            public $mode = null;
            public $family = null;
            public function __construct(array $cleared) { $this->cleared = $cleared; }
            public function clear(string $cache = 'all'): array { $this->mode = 'clear'; $this->family = $cache; return $this->cleared; }
            public function dryRun(string $cache = 'all'): array { $this->mode = 'dry-run'; $this->family = $cache; return $this->cleared; }
        };
    }
}
