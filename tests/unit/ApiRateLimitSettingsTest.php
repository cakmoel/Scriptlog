<?php

/**
 * API Rate-Limit Settings Tests
 *
 * Covers the configuration boundary used by api/index.php: stored settings
 * are normalized once, missing values keep safe defaults, and the entry point
 * no longer owns raw SQL or a silent fallback.
 *
 * @package Scriptlog\Tests
 */

use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ConfigurationDao;
use Scriptlog\Service\ConfigurationService;

class ApiRateLimitSettingsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Stored values are normalized into rate-limit settings.
     *
     * @return void
     */
    public function testStoredSettingsAreNormalized(): void
    {
        $dao = $this->createMock(ConfigurationDao::class);
        $dao->expects($this->once())
            ->method('findSettingsByNames')
            ->with(
                ['api_rate_limit_enabled', 'api_rate_limit_read', 'api_rate_limit_write'],
                $this->isInstanceOf(Sanitize::class)
            )
            ->willReturn([
                'api_rate_limit_enabled' => '0',
                'api_rate_limit_read' => '7',
                'api_rate_limit_write' => '3',
            ]);

        $service = new ConfigurationService(
            $dao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );

        $settings = $service->getApiRateLimitSettings([
            'enabled' => true,
            'read' => 60,
            'write' => 20,
        ]);

        $this->assertSame([
            'enabled' => false,
            'read' => 7,
            'write' => 3,
        ], $settings);
    }

    /**
     * Missing rows keep the defaults supplied by the entry point.
     *
     * @return void
     */
    public function testMissingSettingsKeepDefaults(): void
    {
        $dao = $this->createMock(ConfigurationDao::class);
        $dao->expects($this->once())
            ->method('findSettingsByNames')
            ->willReturn([]);

        $service = new ConfigurationService(
            $dao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );

        $settings = $service->getApiRateLimitSettings([
            'enabled' => true,
            'read' => 60,
            'write' => 20,
        ]);

        $this->assertSame([
            'enabled' => true,
            'read' => 60,
            'write' => 20,
        ], $settings);
    }

    /**
     * The API entry point delegates settings loading and logs fallbacks.
     *
     * @return void
     */
    public function testEntryPointDelegatesSettingsLoadingAndLogsFallback(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/api/index.php');

        $this->assertStringNotContainsString(
            "SELECT setting_value FROM tbl_settings WHERE setting_name = 'api_rate_limit_enabled'",
            $source,
            'api/index.php still reads rate-limit settings with raw SQL'
        );
        $this->assertStringContainsString('getApiRateLimitSettings(', $source);
        $this->assertStringContainsString("'RATE_LIMIT_SETTINGS_FALLBACK'", $source);
        $this->assertStringContainsString(
            '$app = isset($app) ? $app : null;',
            $source,
            'api/index.php must normalize the optional bootstrap $app'
        );
        $this->assertSame(
            0,
            preg_match('#catch \(\\\\Throwable \$e\) \{\s*// Fall back to defaults#', $source),
            'api/index.php still contains a silent fallback catch'
        );
    }
}
