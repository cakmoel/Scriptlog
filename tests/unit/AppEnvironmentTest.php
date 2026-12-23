<?php
/**
 * AppEnvironmentTest
 *
 * Unit tests for the untested helpers in lib/utility/app-environment.php:
 * truthy value parsing, environment lookup, direct .env parsing, the strict
 * PHP-security switch, the production error-display policy and server-secret
 * scrubbing.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class AppEnvironmentTest extends TestCase
{
    /**
     * Snapshot of $_SERVER and $_ENV.
     *
     * @var array
     */
    private $serverSnapshot;

    /**
     * @var array
     */
    private $envSnapshot;

    /**
     * Temporary .env files.
     *
     * @var array
     */
    private $files = array();

    /**
     * Snapshot superglobals.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->serverSnapshot = $_SERVER;
        $this->envSnapshot = $_ENV;
    }

    /**
     * Restore superglobals and remove temporary files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SERVER = $this->serverSnapshot;
        $_ENV = $this->envSnapshot;

        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Write a temporary .env file.
     *
     * @param string $contents Contents
     * @return string Path
     */
    private function writeEnv($contents)
    {
        $path = sys_get_temp_dir() . '/' . uniqid('env_', true) . '.env';
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    /**
     * Truthy parsing covers booleans, integers and the documented strings.
     *
     * @return void
     */
    public function testTruthyEnvironmentValues(): void
    {
        foreach (array('1', 'true', 'on', 'yes', 'y', 'enabled', ' TRUE ', 'On') as $value) {
            $this->assertTrue(scriptlog_is_truthy_environment_value($value), $value);
        }

        foreach (array('0', 'false', 'off', 'no', 'n', 'disabled', '', '  ', 'maybe') as $value) {
            $this->assertFalse(scriptlog_is_truthy_environment_value($value), $value);
        }

        $this->assertTrue(scriptlog_is_truthy_environment_value(true));
        $this->assertFalse(scriptlog_is_truthy_environment_value(false));
        $this->assertTrue(scriptlog_is_truthy_environment_value(1));
        $this->assertFalse(scriptlog_is_truthy_environment_value(0));
        $this->assertFalse(scriptlog_is_truthy_environment_value(array('1')));
    }

    /**
     * Lookup order is getenv, then $_ENV, then $_SERVER.
     *
     * @return void
     */
    public function testEnvironmentLookupOrder(): void
    {
        $name = 'STAGE1_ENV_LOOKUP_' . strtoupper(uniqid());

        $this->assertNull(scriptlog_env_get($name));
        $this->assertNull(scriptlog_env_get(''));

        $_SERVER[$name] = 'from-server';
        $this->assertSame('from-server', scriptlog_env_get($name));

        $_ENV[$name] = 'from-env';
        $this->assertSame('from-env', scriptlog_env_get($name));

        putenv($name . '=from-process');
        $this->assertSame('from-process', scriptlog_env_get($name));
        putenv($name);
    }

    /**
     * The .env parser honours comments, quotes, inline comments, duplicates
     * and malformed lines.
     *
     * @return void
     */
    public function testEnvFileParsing(): void
    {
        $path = $this->writeEnv(implode("\n", array(
            '# a comment',
            '',
            'PLAIN=value',
            'QUOTED="quoted value"',
            'SINGLE=\'single value\'',
            'INLINE=value # trailing comment',
            'DUPLICATE=first',
            'DUPLICATE=second',
            'NO_EQUALS_LINE',
            'EMPTY=',
        )));

        $this->assertSame('value', scriptlog_env_file_value('PLAIN', $path));
        $this->assertSame('quoted value', scriptlog_env_file_value('QUOTED', $path));
        $this->assertSame('single value', scriptlog_env_file_value('SINGLE', $path));
        $this->assertSame('value', scriptlog_env_file_value('INLINE', $path));
        $this->assertSame('first', scriptlog_env_file_value('DUPLICATE', $path));
        $this->assertSame('', scriptlog_env_file_value('EMPTY', $path));
        $this->assertNull(scriptlog_env_file_value('MISSING', $path));
        $this->assertNull(scriptlog_env_file_value('', $path));
        $this->assertNull(scriptlog_env_file_value('PLAIN', $path . '.missing'));
    }

    /**
     * The strict PHP-security switch is opt-in and reads process values
     * before the .env file.
     *
     * @return void
     */
    public function testPhpSecurityIsStrict(): void
    {
        $path = $this->writeEnv("SCRIPTLOG_STRICT_PHP_SECURITY=yes\n");

        $this->assertTrue(scriptlog_php_security_is_strict($path));

        $empty = $this->writeEnv("# nothing here\n");
        $this->assertFalse(scriptlog_php_security_is_strict($empty));
    }

    /**
     * Production hides errors; development leaves display_errors alone.
     *
     * @return void
     */
    public function testErrorDisplayPolicy(): void
    {
        $original = ini_get('display_errors');

        $this->assertTrue(scriptlog_apply_error_display_policy(true));

        $this->assertFalse(scriptlog_apply_error_display_policy(false));
        $this->assertSame('0', ini_get('display_errors'));
        $this->assertSame('1', ini_get('log_errors'));

        ini_set('display_errors', $original);
    }

    /**
     * Default and custom scrub lists remove credential keys only.
     *
     * @return void
     */
    public function testScrubServerSecrets(): void
    {
        $_SERVER['DB_PASS'] = 'secret';
        $_SERVER['DB_PASSWORD_ALT'] = 'secret';
        $_SERVER['APP_KEY'] = 'secret';
        $_SERVER['DEFUSE_KEY_PATH'] = '/secret';
        $_SERVER['GITHUB_TOKEN'] = 'kept-token';
        $_SERVER['MY_SECRET_TOKEN'] = 'secret';
        $_SERVER['PUBLIC_KEY'] = 'keep-me';
        $_SERVER['REQUEST_URI'] = '/keep';

        scriptlog_scrub_server_secrets();

        $this->assertArrayNotHasKey('DB_PASS', $_SERVER);
        $this->assertArrayNotHasKey('DB_PASSWORD_ALT', $_SERVER);
        $this->assertArrayNotHasKey('APP_KEY', $_SERVER);
        $this->assertArrayNotHasKey('DEFUSE_KEY_PATH', $_SERVER);
        $this->assertArrayNotHasKey('MY_SECRET_TOKEN', $_SERVER);
        $this->assertSame('kept-token', $_SERVER['GITHUB_TOKEN']);
        $this->assertSame('keep-me', $_SERVER['PUBLIC_KEY']);
        $this->assertSame('/keep', $_SERVER['REQUEST_URI']);

        $_SERVER['CUSTOM_SECRET'] = 'x';
        $_SERVER['OTHER'] = 'y';
        scriptlog_scrub_server_secrets(array('CUSTOM_SECRET'));

        $this->assertArrayNotHasKey('CUSTOM_SECRET', $_SERVER);
        $this->assertSame('y', $_SERVER['OTHER']);
    }
}
