<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\ConfigurationController;
use Scriptlog\Core\Db;
use Scriptlog\Core\Registry;
use Scriptlog\Service\ConfigurationService;

/**
 * Unit tests for ConfigurationController.
 *
 * ConfigurationService is injectable, so every settings page is rendered with
 * a mocked service and its output asserted. The session, request method and
 * app-settings cache are snapshotted and restored around each test.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\ConfigurationController
 */
class ConfigurationControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Request-method snapshot.
     *
     * @var string|null
     */
    private $requestMethod;

    /**
     * App settings cache snapshot.
     *
     * @var array|null
     */
    private $settingsSnapshot;

    /**
     * Mocked configuration service.
     *
     * @var ConfigurationService&\PHPUnit\Framework\MockObject\MockObject
     */
    private $configService;

    /**
     * Controller under test.
     *
     * @var ConfigurationController
     */
    private $controller;

    /**
     * Prepare globals and collaborators.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;

        $settings = &app_settings_cache();
        $this->settingsSnapshot = $settings;
        $settings = array(
            'cache_enabled' => '0',
            'cache_lifetime' => '3600',
            'app_url' => 'https://example.test',
        );

        $_SESSION = array();
        $_POST = array();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->configService = $this->createMock(ConfigurationService::class);
        $this->controller = new ConfigurationController($this->configService);
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = $this->sessionSnapshot;

        $settings = &app_settings_cache();
        $settings = $this->settingsSnapshot;

        if ($this->requestMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->requestMethod;
        }
    }

    /**
     * Run a callable and capture its echoed output.
     *
     * @param callable $call Callable to run
     * @return string
     */
    private function capture(callable $call): string
    {
        ob_start();

        try {
            $call();
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }

    /**
     * Build a settings row for grabSettingByName().
     *
     * @param string $name Setting name
     * @param string $value Setting value
     * @return array
     */
    private function settingRow(string $name, string $value): array
    {
        return array('ID' => 1, 'setting_name' => $name, 'setting_value' => $value);
    }

    /**
     * The general settings page renders and consumes all three status
     * messages.
     *
     * @return void
     */
    public function testUpdateGeneralSettingRendersStatuses(): void
    {
        $this->configService->method('grabGeneralSettings')->willReturn(array());

        $statuses = array(
            'generalConfigUpdated' => 'General setting has been updated',
            'cacheCleared' => 'Page cache has been cleared',
            'cacheConfigUpdated' => 'Page cache settings have been updated',
        );

        foreach ($statuses as $status => $message) {
            $_SESSION['status'] = $status;

            $output = $this->capture(function (): void {
                $this->controller->updateGeneralSetting();
            });

            $this->assertStringContainsString($message, $output, $status);
            $this->assertArrayNotHasKey('status', $_SESSION);
        }
    }

    /**
     * The reading settings page renders.
     *
     * @return void
     */
    public function testUpdateReadingSettingRenders(): void
    {
        $_SESSION['status'] = 'readingConfigUpdated';
        $this->configService->method('grabReadingSettings')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->updateReadingSetting();
        });

        $this->assertStringContainsString('Reading Settings', $output);
        $this->assertStringContainsString('Reading setting has been updated', $output);
    }

    /**
     * The permalink settings page renders with decoded server data.
     *
     * @return void
     */
    public function testUpdatePermalinkConfigRenders(): void
    {
        $this->configService->method('grabSettingByName')
            ->with('permalink_setting')
            ->willReturn($this->settingRow('permalink_setting', json_encode(array(
                'rewrite' => 'yes',
                'server_software' => 'Apache',
            ))));
        $_SESSION['status'] = 'permalinkConfigUpdated';

        $output = $this->capture(function (): void {
            $this->controller->updatePermalinkConfig();
        });

        $this->assertStringContainsString('Permalink Setting', $output);
        $this->assertStringContainsString('Permalink setting has been updated', $output);
    }

    /**
     * The timezone settings page renders.
     *
     * @return void
     */
    public function testUpdateTimezoneConfigRenders(): void
    {
        $this->configService->method('grabSettingByName')
            ->with('timezone_setting')
            ->willReturn($this->settingRow('timezone_setting', json_encode(array(
                'timezone_identifier' => 'UTC',
            ))));
        $this->configService->method('timezoneIdentifierDropDown')->willReturn('<select id="tz"></select>');
        $_SESSION['status'] = 'timezoneConfigUpdated';

        $output = $this->capture(function (): void {
            $this->controller->updateTimezoneConfig();
        });

        $this->assertStringContainsString('Timezone Setting', $output);
        $this->assertStringContainsString('Timezone setting has been updated', $output);
        $this->assertStringContainsString('<select id="tz"></select>', $output);
    }

    /**
     * The membership settings page renders.
     *
     * @return void
     */
    public function testUpdateMembershipConfigRenders(): void
    {
        $this->configService->method('grabSettingByName')
            ->with('membership_setting')
            ->willReturn($this->settingRow('membership_setting', json_encode(array(
                'user_can_register' => 1,
                'default_role' => 'author',
            ))));
        $this->configService->method('membershipDefaultRoleDropDown')->willReturn('<select id="role"></select>');
        $_SESSION['status'] = 'membershipConfigUpdated';

        $output = $this->capture(function (): void {
            $this->controller->updateMembershipConfig();
        });

        $this->assertStringContainsString('Membership', $output);
        $this->assertStringContainsString('Membership setting has been updated', $output);
        $this->assertStringContainsString('<select id="role"></select>', $output);
    }

    /**
     * The download settings page renders.
     *
     * @return void
     */
    public function testUpdateDownloadSettingRenders(): void
    {
        $_SESSION['status'] = 'downloadConfigUpdated';

        $output = $this->capture(function (): void {
            $this->controller->updateDownloadSetting();
        });

        $this->assertStringContainsString('Download Settings', $output);
        $this->assertStringContainsString('Download setting has been updated', $output);
    }

    /**
     * The mail settings page renders and collects the SMTP fields.
     *
     * @return void
     */
    public function testUpdateMailSettingRenders(): void
    {
        $this->configService->method('grabSettingByName')->willReturnCallback(function (string $name) {
            return $this->settingRow($name, 'value-' . $name);
        });
        $_SESSION['status'] = 'mailConfigUpdated';

        $output = $this->capture(function (): void {
            $this->controller->updateMailSetting();
        });

        $this->assertStringContainsString('Mail Settings', $output);
        $this->assertStringContainsString('Mail settings have been updated', $output);
        $this->assertStringContainsString('value-smtp_host', $output);
    }

    /**
     * The language settings page renders with active languages.
     *
     * @return void
     */
    public function testUpdateLanguageSettingRenders(): void
    {
        $previousDbc = Registry::isKeySet('dbc') ? Registry::get('dbc') : null;
        $db = $this->createMock(Db::class);
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchAll')->willReturn(array());
        $db->method('dbQuery')->willReturn($stmt);
        Registry::set('dbc', $db);

        try {
            $this->configService->method('grabSettingByName')->willReturnCallback(function (string $name) {
                $value = $name === 'lang_available' ? 'en,ar' : 'en';
                return $this->settingRow($name, $value);
            });
            $_SESSION['status'] = 'languageConfigUpdated';

            $output = $this->capture(function (): void {
                $this->controller->updateLanguageSetting();
            });
        } finally {
            Registry::set('dbc', $previousDbc);
        }

        $this->assertStringContainsString('Language Configuration', $output);
        $this->assertStringContainsString('Language settings have been updated', $output);
    }

    /**
     * The API settings page renders.
     *
     * @return void
     */
    public function testUpdateApiSettingRenders(): void
    {
        $this->configService->method('grabSettingByName')->willReturnCallback(function (string $name) {
            return $this->settingRow($name, '60');
        });

        $output = $this->capture(function (): void {
            $this->controller->updateApiSetting();
        });

        $this->assertStringContainsString('API', $output);
        $this->assertStringContainsString('60', $output);
    }

    /**
     * The writing settings page renders.
     *
     * @return void
     */
    public function testUpdateWritingSettingRenders(): void
    {
        $this->configService->method('grabSettingByName')->willReturnCallback(function (string $name) {
            return $this->settingRow($name, '1');
        });

        $output = $this->capture(function (): void {
            $this->controller->updateWritingSetting();
        });

        $this->assertStringContainsString('Writing Settings', $output);
    }
}
