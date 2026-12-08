<?php

use PHPUnit\Framework\TestCase;

defined('SCRIPTLOG') || define('SCRIPTLOG', 'test');
defined('SCRIPTLOG_TEST_MODE') || define('SCRIPTLOG_TEST_MODE', true);

/**
 * RCE October 2026 remediation tests
 */
class RceOctober2026Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }
        require_once __DIR__ . '/../../lib/utility/app-environment.php';
    }

    public function testAppIsDevelopmentDefaultsToFalseInProductionEnv()
    {
        putenv('APP_DEVELOPMENT=');
        $_ENV['APP_DEVELOPMENT'] = 'production';
        $_SERVER['APP_DEVELOPMENT'] = 'production';

        if (function_exists('scriptlog_env_get')) {
            // clear static
        }
        $this->assertFalse(scriptlog_app_is_development());
    }

    public function testAppIsDevelopmentTrueOnlyForExplicitDevelopment()
    {
        putenv('APP_DEVELOPMENT=true');
        $_ENV['APP_DEVELOPMENT'] = 'true';
        $_SERVER['APP_DEVELOPMENT'] = 'true';
        $this->assertTrue(scriptlog_app_is_development());

        putenv('APP_DEVELOPMENT=false');
        $_ENV['APP_DEVELOPMENT'] = 'false';
        $_SERVER['APP_DEVELOPMENT'] = 'false';
        $this->assertFalse(scriptlog_app_is_development());

        putenv('APP_DEVELOPMENT=0');
        $_ENV['APP_DEVELOPMENT'] = '0';
        $_SERVER['APP_DEVELOPMENT'] = '0';
        $this->assertFalse(scriptlog_app_is_development());
    }

    public function testAppIsDevelopmentFromAppEnv()
    {
        putenv('APP_DEVELOPMENT=');
        unset($_ENV['APP_DEVELOPMENT']);
        unset($_SERVER['APP_DEVELOPMENT']);

        putenv('APP_ENV=production');
        $_ENV['APP_ENV'] = 'production';
        $_SERVER['APP_ENV'] = 'production';
        $this->assertFalse(scriptlog_app_is_development());

        putenv('APP_ENV=development');
        $_ENV['APP_ENV'] = 'development';
        $_SERVER['APP_ENV'] = 'development';
        $this->assertTrue(scriptlog_app_is_development());
    }

    public function testScrubServerSecretsRemovesKeysButKeepsEnv()
    {
        $_SERVER['DB_PASS'] = 'secret';
        $_SERVER['APP_KEY'] = 'abc123';
        $_SERVER['DEFUSE_KEY_PATH'] = '/tmp/key.php';
        $_ENV['DB_PASS'] = 'secret';
        $_ENV['APP_KEY'] = 'abc123';

        if (function_exists('scriptlog_scrub_server_secrets')) {
            scriptlog_scrub_server_secrets();
        }

        $this->assertArrayNotHasKey('DB_PASS', $_SERVER);
        $this->assertArrayNotHasKey('APP_KEY', $_SERVER);
        $this->assertArrayNotHasKey('DEFUSE_KEY_PATH', $_SERVER);

        $this->assertArrayHasKey('DB_PASS', $_ENV);
        $this->assertArrayHasKey('APP_KEY', $_ENV);
    }

    public function testIsTruthyEnvironmentValue()
    {
        $this->assertTrue(scriptlog_is_truthy_environment_value('1'));
        $this->assertTrue(scriptlog_is_truthy_environment_value('true'));
        $this->assertTrue(scriptlog_is_truthy_environment_value('yes'));
        $this->assertFalse(scriptlog_is_truthy_environment_value('0'));
        $this->assertFalse(scriptlog_is_truthy_environment_value('false'));
        $this->assertFalse(scriptlog_is_truthy_environment_value('no'));
        $this->assertFalse(scriptlog_is_truthy_environment_value('production'));
    }
}
