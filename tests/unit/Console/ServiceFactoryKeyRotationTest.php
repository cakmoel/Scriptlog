<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\ServiceFactory;
use Scriptlog\Core\AppContext;

/**
 * Tests for ServiceFactory configuration resolution used by key rotation.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class ServiceFactoryKeyRotationTest extends TestCase
{
    /** @var string */
    private $dir;

    /** @var array<string, mixed> */
    private $envBackup = array();

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/scriptlog-factory-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $this->envBackup = array(
            'env' => $_ENV['DEFUSE_KEY_PATH'] ?? null,
            'server' => $_SERVER['DEFUSE_KEY_PATH'] ?? null,
            'getenv' => getenv('DEFUSE_KEY_PATH'),
        );
        unset($_ENV['DEFUSE_KEY_PATH'], $_SERVER['DEFUSE_KEY_PATH']);
        putenv('DEFUSE_KEY_PATH');
    }

    protected function tearDown(): void
    {
        if ($this->envBackup['env'] !== null) {
            $_ENV['DEFUSE_KEY_PATH'] = $this->envBackup['env'];
        } else {
            unset($_ENV['DEFUSE_KEY_PATH']);
        }
        if ($this->envBackup['server'] !== null) {
            $_SERVER['DEFUSE_KEY_PATH'] = $this->envBackup['server'];
        } else {
            unset($_SERVER['DEFUSE_KEY_PATH']);
        }
        if (is_string($this->envBackup['getenv']) && $this->envBackup['getenv'] !== '') {
            putenv('DEFUSE_KEY_PATH=' . $this->envBackup['getenv']);
        } else {
            putenv('DEFUSE_KEY_PATH');
        }
        @unlink($this->dir . '/config.php');
        @rmdir($this->dir);
    }

    public function testResolvesAppDefuseKeyFromConfig(): void
    {
        $configPath = $this->dir . '/config.php';
        file_put_contents($configPath, "<?php\nreturn array('app' => array('defuse_key' => '/var/keys/defuse.key'));\n");

        $this->assertSame('/var/keys/defuse.key', $this->resolve($configPath));
    }

    public function testResolvesRelativeKeyPathAgainstAppRoot(): void
    {
        $configPath = $this->dir . '/config.php';
        file_put_contents($configPath, "<?php\nreturn array('app' => array('defuse_key' => 'lib/utility/.lts/key.php'));\n");

        // Production joins the app root with DIRECTORY_SEPARATOR, which is a
        // backslash on Windows; normalise both sides for comparison.
        $expected = str_replace('\\', '/', $this->dir . '/lib/utility/.lts/key.php');
        $actual = str_replace('\\', '/', $this->resolve($configPath));
        $this->assertSame($expected, $actual);
    }

    public function testEnvironmentOverrideWinsOverConfig(): void
    {
        $configPath = $this->dir . '/config.php';
        file_put_contents($configPath, "<?php\nreturn array('app' => array('defuse_key' => '/var/keys/config.key'));\n");
        $_ENV['DEFUSE_KEY_PATH'] = '/var/keys/env.key';

        $this->assertSame('/var/keys/env.key', $this->resolve($configPath));
    }

    private function resolve(string $configPath): string
    {
        $factory = new ServiceFactory(new AppContext(array()));
        $resolver = \Closure::bind(static function (ServiceFactory $target, string $appRoot, string $path): string {
            return $target->resolveDefuseKeyPath($appRoot, $path);
        }, null, ServiceFactory::class);

        return (string) $resolver($factory, $this->dir, $configPath);
    }
}
