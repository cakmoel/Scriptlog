<?php
/**
 * Theme Meta Test
 *
 * Pure-function unit tests for the frontend meta tag utilities
 * (lib/utility/theme-meta.php).
 *
 * Covers the branches that do not require a database-backed content lookup:
 * the empty-result path of metatag_by_path() when no RequestPath is
 * available, the fallback branch of metatag_by_query() for unknown query
 * keys (with preset site settings), and the memoization cache holder.
 *
 * The memoization of theme_meta() itself is covered by
 * ThemeMetaMemoizationTest; the content-driven branches of metatag_by_path()
 * and metatag_by_query() require a FrontService/DB and are out of scope here.
 *
 * @category Tests
 * @version 1.0
 * @since 1.0
 */

use PHPUnit\Framework\TestCase;

class ThemeMetaTest extends TestCase
{
    /**
     * Reset the memoization holders before each test to avoid cross-test pollution
     */
    protected function setUp(): void
    {
        if (function_exists('reset_theme_meta_cache')) {
            reset_theme_meta_cache();
        }
        if (function_exists('reset_app_settings_cache')) {
            reset_app_settings_cache();
        }
    }

    /**
     * Reset the memoization holders after each test to avoid cross-test pollution
     */
    protected function tearDown(): void
    {
        if (function_exists('reset_theme_meta_cache')) {
            reset_theme_meta_cache();
        }
        if (function_exists('reset_app_settings_cache')) {
            reset_app_settings_cache();
        }
    }

    /**
     * Preset the request-scoped settings map to avoid database lookups
     *
     * @param array $map Settings key => value map
     * @return void
     */
    private function presetSettings(array $map): void
    {
        $cache = &app_settings_cache();
        $cache = $map;
    }

    /**
     * Test metatag_by_path returns empty meta strings when no RequestPath is given
     */
    public function testMetatagByPathReturnsEmptyMetaWhenUriIsNull(): void
    {
        $result = metatag_by_path('/image/scriptlog-1200x630.jpg', '/image/scriptlog-612x221.jpg', null);

        $this->assertSame(array('site_schema' => '', 'site_meta_tags' => ''), $result);
    }

    /**
     * Test metatag_by_query returns meta tags for an unknown query key
     */
    public function testMetatagByQueryReturnsMetaTagsForUnknownKey(): void
    {
        $this->presetSettings(array('site_name' => 'Blog', 'app_url' => 'https://example.com'));

        $result = metatag_by_query(
            'unknownkey',
            '',
            '/image/scriptlog-1200x630.jpg',
            '/image/scriptlog-612x221.jpg'
        );

        $this->assertIsArray($result);
        $this->assertArrayHasKey('site_schema', $result);
        $this->assertArrayHasKey('site_meta_tags', $result);
    }

    /**
     * Test theme meta cache holder is null before the memoized result is computed
     */
    public function testThemeMetaCacheHolderIsNullBeforeMemoizedResult(): void
    {
        if (function_exists('reset_theme_meta_cache')) {
            reset_theme_meta_cache();
        }

        $this->assertNull(theme_meta_cache_holder());
    }
}
