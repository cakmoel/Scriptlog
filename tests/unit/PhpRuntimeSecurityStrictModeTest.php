<?php
/**
 * PhpRuntimeSecurityStrictModeTest
 *
 * TDD coverage for SCRIPTLOG_STRICT_PHP_SECURITY resolution. The switch must be
 * resolvable from three sources, in this order:
 *
 * 1. a PHP constant defined before lib/common.php is loaded;
 * 2. the process environment (getenv) or the Dotenv-populated $_ENV/$_SERVER;
 * 3. the project .env file (read directly, because lib/common.php runs before
 *    Dotenv in lib/main.php).
 *
 * Regression targets:
 * - the guard used to pass the constant *name* to isEnabled(), so a defined
 *   constant never enabled strict mode;
 * - the guard only consulted getenv(), so a .env value was ignored on the
 *   first request after an .env change (Dotenv immutable does not putenv()).
 *
 * @category Test
 * @license  MIT
 * @version  1.0.0
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\PhpRuntimeSecurityGuard;

/**
 * Class PhpRuntimeSecurityStrictModeTest
 */
class PhpRuntimeSecurityStrictModeTest extends TestCase
{
    /**
     * Environment variable / constant name under test.
     *
     * @var string
     */
    private const ENV_KEY = 'SCRIPTLOG_STRICT_PHP_SECURITY';

    /**
     * Temporary files created by a test, removed on tearDown.
     *
     * @var array<int, string>
     */
    private $tempFiles = array();

    /**
     * Remove temporary files and reset the strict-mode environment.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->clearStrictModeEnvironment();

        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }

        $this->tempFiles = array();

        parent::tearDown();
    }

    /**
     * Remove SCRIPTLOG_STRICT_PHP_SECURITY from every environment source.
     *
     * @return void
     */
    private function clearStrictModeEnvironment(): void
    {
        if (function_exists('putenv')) {
            @putenv(self::ENV_KEY);
        }

        unset($_ENV[self::ENV_KEY], $_SERVER[self::ENV_KEY]);
    }

    /**
     * Read the guard's private isStrictMode() predicate.
     *
     * @return bool
     */
    private function guardStrictMode(): bool
    {
        $probe = Closure::bind(static function () {
            return self::isStrictMode();
        }, null, PhpRuntimeSecurityGuard::class);

        return (bool) $probe();
    }

    /**
     * Create a temporary .env style file.
     *
     * @param string $contents File contents
     * @return string Absolute path
     */
    private function writeEnvFile(string $contents): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scriptlog_env_' . bin2hex(random_bytes(8)) . '.env';
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    /**
     * Run a PHP snippet in a separate process and return its combined output.
     *
     * A separate process is required to observe the constant path: lib/common.php
     * already defined the constant as false inside the PHPUnit process.
     *
     * @param string $body PHP body (without the opening tag)
     * @param array<string, string> $env Environment assignments for the child
     * @return string Combined stdout/stderr
     */
    private function runProbe(string $body, array $env = array()): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'scriptlog_probe_' . bin2hex(random_bytes(8)) . '.php';
        file_put_contents($path, "<?php\n" . $body . "\n");
        $this->tempFiles[] = $path;

        $assignments = '';

        foreach ($env as $key => $value) {
            $assignments .= $key . '=' . escapeshellarg($value) . ' ';
        }

        $output = array();
        $exitCode = 0;

        exec(
            $assignments . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path) . ' 2>&1',
            $output,
            $exitCode
        );

        return implode("\n", $output);
    }

    /**
     * PHP source that clears the strict-mode environment inside the child.
     *
     * @return string
     */
    private function childEnvReset(): string
    {
        return "putenv('" . self::ENV_KEY . "');\n"
            . "unset(\$_ENV['" . self::ENV_KEY . "'], \$_SERVER['" . self::ENV_KEY . "']);\n";
    }

    /**
     * PHP source that prints the guard's strict-mode verdict.
     *
     * @return string
     */
    private function childGuardProbe(): string
    {
        $class = var_export(PhpRuntimeSecurityGuard::class, true);

        return '$probe = Closure::bind(static function () { return self::isStrictMode(); }, null, '
            . $class . ");\n"
            . "echo 'constant=' . var_export(defined('" . self::ENV_KEY . "') ? " . self::ENV_KEY . " : null, true) . PHP_EOL;\n"
            . "echo 'strict=' . (\$probe() ? 'on' : 'off') . PHP_EOL;\n";
    }

    /**
     * PHP source that requires lib/common.php and the guard class.
     *
     * @param string $root Repository root
     * @return string
     */
    private function childBootstrap(string $root): string
    {
        return 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'common.php', true) . ";\n"
            . 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'PhpRuntimeSecurityGuard.php', true) . ";\n";
    }

    /**
     * The resolver helper must exist before any of the other tests can run.
     *
     * @return void
     */
    public function testResolverFunctionIsAvailable(): void
    {
        $this->assertTrue(
            function_exists('scriptlog_php_security_is_strict'),
            'scriptlog_php_security_is_strict() must be declared in lib/utility/app-environment.php'
        );
    }

    /**
     * lib/common.php must declare the constant so every entry point sees it.
     *
     * @return void
     */
    public function testCommonPhpDeclaresStrictSecurityConstant(): void
    {
        $this->assertTrue(
            defined(self::ENV_KEY),
            'lib/common.php must define SCRIPTLOG_STRICT_PHP_SECURITY'
        );
        $this->assertIsBool(constant(self::ENV_KEY));
    }

    /**
     * With no opt-in present, the constant must resolve to false (fail-open).
     *
     * @return void
     */
    public function testConstantDefaultsToFalse(): void
    {
        if (scriptlog_php_security_is_strict()) {
            $this->markTestSkipped('Strict mode is enabled in this environment; default cannot be observed.');
        }

        $this->assertFalse(constant(self::ENV_KEY));
    }

    /**
     * The resolver must always return a boolean and default to false.
     *
     * @return void
     */
    public function testResolverDefaultsToFalse(): void
    {
        $this->clearStrictModeEnvironment();

        $this->assertFalse(
            scriptlog_php_security_is_strict($this->writeEnvFile("APP_ENV=production\n"))
        );
    }

    /**
     * Truthy environment values enable strict mode, everything else does not.
     *
     * @dataProvider strictValueProvider
     *
     * @param string $value Environment value
     * @param bool $expected Expected verdict
     * @return void
     */
    public function testResolverHonorsEnvironmentValue(string $value, bool $expected): void
    {
        $this->clearStrictModeEnvironment();
        putenv(self::ENV_KEY . '=' . $value);

        $this->assertSame($expected, scriptlog_php_security_is_strict());
    }

    /**
     * Values accepted by the resolver.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public function strictValueProvider(): array
    {
        return array(
            'one' => array('1', true),
            'true' => array('true', true),
            'on' => array('on', true),
            'yes' => array('yes', true),
            'enabled' => array('enabled', true),
            'uppercase ON' => array('ON', true),
            'zero' => array('0', false),
            'false' => array('false', false),
            'off' => array('off', false),
            'no' => array('no', false),
            'empty' => array('', false),
            'garbage' => array('maybe', false),
        );
    }

    /**
     * The resolver must fall back to the project .env file.
     *
     * @dataProvider envFileProvider
     *
     * @param string $contents .env contents
     * @param bool $expected Expected verdict
     * @return void
     */
    public function testResolverFallsBackToEnvFile(string $contents, bool $expected): void
    {
        $this->clearStrictModeEnvironment();

        $this->assertSame($expected, scriptlog_php_security_is_strict($this->writeEnvFile($contents)));
    }

    /**
     * .env file variants the resolver must understand.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public function envFileProvider(): array
    {
        return array(
            'plain one' => array("SCRIPTLOG_STRICT_PHP_SECURITY=1\n", true),
            'quoted one' => array("SCRIPTLOG_STRICT_PHP_SECURITY=\"1\"\n", true),
            'single quoted one' => array("SCRIPTLOG_STRICT_PHP_SECURITY='1'\n", true),
            'inline comment' => array("SCRIPTLOG_STRICT_PHP_SECURITY=1 # fail closed\n", true),
            'zero' => array("SCRIPTLOG_STRICT_PHP_SECURITY=0\n", false),
            'empty value' => array("SCRIPTLOG_STRICT_PHP_SECURITY=\n", false),
            'missing key' => array("APP_ENV=production\n", false),
            'commented out' => array("# SCRIPTLOG_STRICT_PHP_SECURITY=1\n", false),
            'surrounded by other keys' => array(
                "APP_ENV=production\nSCRIPTLOG_STRICT_PHP_SECURITY=on\nDB_HOST=localhost\n",
                true
            ),
        );
    }

    /**
     * An unreadable .env path must not enable strict mode and must not warn.
     *
     * @return void
     */
    public function testResolverIgnoresUnreadableEnvFile(): void
    {
        $this->clearStrictModeEnvironment();

        $this->assertFalse(scriptlog_php_security_is_strict('/nonexistent/scriptlog/' . bin2hex(random_bytes(4)) . '.env'));
    }

    /**
     * A real environment value wins over the .env file.
     *
     * @return void
     */
    public function testResolverPrefersEnvironmentOverEnvFile(): void
    {
        $this->clearStrictModeEnvironment();
        putenv(self::ENV_KEY . '=0');

        $this->assertFalse(scriptlog_php_security_is_strict($this->writeEnvFile("SCRIPTLOG_STRICT_PHP_SECURITY=1\n")));
    }

    /**
     * The guard must be off when no source enables it.
     *
     * @return void
     */
    public function testGuardStrictModeDefaultsToOff(): void
    {
        $this->clearStrictModeEnvironment();

        if (scriptlog_php_security_is_strict()) {
            $this->markTestSkipped('Strict mode is enabled in this environment; default cannot be observed.');
        }

        $this->assertFalse($this->guardStrictMode());
    }

    /**
     * The guard must honour a process environment value.
     *
     * @return void
     */
    public function testGuardStrictModeHonorsEnvironmentVariable(): void
    {
        $this->clearStrictModeEnvironment();
        putenv(self::ENV_KEY . '=1');

        $this->assertTrue($this->guardStrictMode());
    }

    /**
     * Regression: Dotenv populates $_ENV/$_SERVER without putenv(), so the guard
     * must read those superglobals too (cold .env cache path).
     *
     * @return void
     */
    public function testGuardStrictModeHonorsDotenvSuperglobals(): void
    {
        $this->clearStrictModeEnvironment();
        $_ENV[self::ENV_KEY] = '1';

        $this->assertTrue($this->guardStrictMode());
    }

    /**
     * Regression: a defined constant must actually enable strict mode.
     *
     * Runs in a child process because lib/common.php already defined the
     * constant as false inside the PHPUnit process.
     *
     * @return void
     */
    public function testGuardStrictModeHonorsDefinedConstant(): void
    {
        $root = dirname(__DIR__, 2);

        $output = $this->runProbe(
            $this->childEnvReset()
            . "define('" . self::ENV_KEY . "', true);\n"
            . $this->childBootstrap($root)
            . $this->childGuardProbe()
        );

        $this->assertStringContainsString('constant=true', $output);
        $this->assertStringContainsString('strict=on', $output);
    }

    /**
     * Regression: an explicitly defined false constant must keep strict mode off.
     *
     * @return void
     */
    public function testGuardStrictModeHonorsFalseConstant(): void
    {
        $root = dirname(__DIR__, 2);

        $output = $this->runProbe(
            $this->childEnvReset()
            . "define('" . self::ENV_KEY . "', false);\n"
            . $this->childBootstrap($root)
            . $this->childGuardProbe()
        );

        $this->assertStringContainsString('constant=false', $output);
        $this->assertStringContainsString('strict=off', $output);
    }

    /**
     * lib/common.php must not redefine a constant a caller already set.
     *
     * @return void
     */
    public function testCommonPhpHonorsPreDefinedConstant(): void
    {
        $root = dirname(__DIR__, 2);

        $output = $this->runProbe(
            $this->childEnvReset()
            . "define('" . self::ENV_KEY . "', true);\n"
            . 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'common.php', true) . ";\n"
            . "echo 'constant=' . var_export(" . self::ENV_KEY . ", true) . PHP_EOL;\n"
        );

        $this->assertStringContainsString('constant=true', $output);
    }

    /**
     * lib/common.php must resolve the constant from the process environment.
     *
     * @return void
     */
    public function testCommonPhpResolvesFromProcessEnvironment(): void
    {
        $root = dirname(__DIR__, 2);

        $output = $this->runProbe(
            'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'common.php', true) . ";\n"
            . "echo 'constant=' . var_export(defined('" . self::ENV_KEY . "') ? " . self::ENV_KEY . " : null, true) . PHP_EOL;\n",
            array(self::ENV_KEY => '1')
        );

        $this->assertStringContainsString('constant=true', $output);
    }

    /**
     * End-to-end cold Dotenv path: common.php resolves false, Dotenv then
     * populates $_ENV, and the guard must still fail closed.
     *
     * @return void
     */
    public function testGuardStrictModeHonorsEnvPopulatedAfterCommonPhp(): void
    {
        $root = dirname(__DIR__, 2);

        $output = $this->runProbe(
            $this->childEnvReset()
            . 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'common.php', true) . ";\n"
            . "\$_ENV['" . self::ENV_KEY . "'] = '1';\n"
            . 'require ' . var_export($root . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'PhpRuntimeSecurityGuard.php', true) . ";\n"
            . $this->childGuardProbe()
        );

        $this->assertStringContainsString('constant=false', $output);
        $this->assertStringContainsString('strict=on', $output);
    }
}
