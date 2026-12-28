<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\InstallCommand;
use Scriptlog\Console\Contract\PasswordSource;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\InstallService;
use Scriptlog\Console\Service\SecretReader;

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

    public function testInteractivePromptsSupplyPasswordsWhenFilesOmitted(): void
    {
        $source = new class implements PasswordSource {
            /** @var array<int, string> */
            public $prompts = array();

            /** @var array<int, string> */
            private $values = array('dbpass', 'adminpass');

            /**
             * @param string $prompt Prompt text
             * @return string
             */
            public function read(string $prompt): string
            {
                $this->prompts[] = $prompt;

                return (string) array_shift($this->values);
            }
        };

        $service = $this->getMockBuilder(InstallService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('install'))
            ->getMock();
        $service->expects($this->once())->method('install')->with($this->callback(static function ($opts) {
            return $opts['db_pass'] === 'dbpass' && $opts['admin_pass'] === 'adminpass';
        }), false)->willReturn(array('dry_run' => false, 'planned' => array(), 'applied' => array()));

        $cmd = new InstallCommand($service, new SecretReader($source));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = $cmd->execute(
            Input::fromArgv(array(
                'scriptlog',
                'install',
                '--db-name=blogware',
                '--db-user=root',
                '--admin-user=admin',
                '--admin-email=admin@example.com',
                '--app-url=http://localhost',
            )),
            new Output($out, $err, false, 1)
        );

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(array('Database password: ', 'Admin password: '), $source->prompts);
    }

    public function testServiceDryRunValidatesWithoutWriting(): void
    {
        $root = $this->makeTempRoot();
        try {
            $service = new InstallService($root);
            $result = $service->install(array(
                'db_host' => 'localhost',
                'db_name' => 'blogware',
                'db_user' => 'root',
                'db_port' => '3307',
                'admin_user' => 'administrator',
                'admin_email' => 'admin@example.com',
                'app_url' => 'https://example.com:8443/blog',
                'prefix' => 'test_',
            ), true);

            $this->assertTrue($result['dry_run']);
            $this->assertSame('https://example.com:8443/blog', $result['planned']['app_url']);
            $this->assertSame('3307', $result['planned']['db_port']);
            $this->assertFileDoesNotExist($root . '/config.php');
        } finally {
            $this->removeTempRoot($root);
        }
    }

    /**
     * @dataProvider invalidInstallOptionsProvider
     */
    public function testServiceRejectsInvalidAppUrlAndPort(array $overrides): void
    {
        $root = $this->makeTempRoot();
        $service = new InstallService($root);
        try {
            $this->expectException(UsageException::class);
            $service->install(array_merge(array(
                'db_host' => 'localhost',
                'db_name' => 'blogware',
                'db_user' => 'root',
                'db_port' => '3306',
                'admin_user' => 'administrator',
                'admin_email' => 'admin@example.com',
                'app_url' => 'http://localhost',
                'prefix' => 'test_',
            ), $overrides), true);
        } finally {
            $this->removeTempRoot($root);
        }
    }

    public function invalidInstallOptionsProvider(): array
    {
        return array(
            'ftp scheme' => array(array('app_url' => 'ftp://example.com')),
            'missing host' => array(array('app_url' => 'http:///no-host')),
            'not a url' => array(array('app_url' => 'not a url')),
            'port zero' => array(array('db_port' => '0')),
            'port too high' => array(array('db_port' => '65536')),
            'port non numeric' => array(array('db_port' => 'abc')),
        );
    }

    public function testServiceRefusesWhenConfigAlreadyExists(): void
    {
        $root = $this->makeTempRoot();
        file_put_contents($root . '/config.php', "<?php\n");
        $service = new InstallService($root);
        try {
            $this->expectException(\Scriptlog\Console\Exception\ConsoleException::class);
            $this->expectExceptionMessage('config.php already exists');
            $service->install(array(), true);
        } finally {
            $this->removeTempRoot($root);
        }
    }

    public function testDryRunDoesNotPromptForPasswords(): void
    {
        $source = new class implements PasswordSource {
            /** @var int */
            public $calls = 0;

            /**
             * @param string $prompt Prompt text
             * @return string
             */
            public function read(string $prompt): string
            {
                $this->calls++;

                return 'unexpected';
            }
        };

        $service = $this->getMockBuilder(InstallService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array('install'))
            ->getMock();
        $service->expects($this->once())->method('install')->with($this->callback(static function ($opts) {
            return $opts['db_pass'] === '' && $opts['admin_pass'] === '';
        }), true)->willReturn(array('dry_run' => true, 'planned' => array(), 'applied' => array()));

        $cmd = new InstallCommand($service, new SecretReader($source));
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = $cmd->execute(
            Input::fromArgv(array(
                'scriptlog',
                'install',
                '--db-name=blogware',
                '--db-user=root',
                '--admin-user=admin',
                '--admin-email=admin@example.com',
                '--app-url=http://localhost',
                '--dry-run',
            )),
            new Output($out, $err, false, 1)
        );

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(0, $source->calls);
    }

    private function makeTempRoot(): string
    {
        $root = sys_get_temp_dir() . '/sl-install-test-' . bin2hex(random_bytes(5));
        mkdir($root, 0777, true);
        symlink(realpath(__DIR__ . '/../../../install'), $root . '/install');
        return $root;
    }

    private function removeTempRoot(string $root): void
    {
        $installLink = $root . '/install';
        if (is_link($installLink)) {
            // Windows cannot unlink() a directory symlink ("Is a directory");
            // rmdir() removes the link/junction itself there, while unlink()
            // removes it on POSIX. Neither follows the link or deletes its
            // target contents.
            if (DIRECTORY_SEPARATOR === '\\' && is_dir($installLink)) {
                @rmdir($installLink);
            }
            clearstatcache(true, $installLink);
            if (is_link($installLink)) {
                @unlink($installLink);
            }
            if (is_link($installLink) && is_dir($installLink)) {
                @rmdir($installLink);
            }
        }
        if (is_file($root . '/config.php')) {
            @unlink($root . '/config.php');
        }
        if (is_dir($root)) {
            @rmdir($root);
        }
    }
}
