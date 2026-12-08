<?php
/**
 * ThemeMetaMemoizationTest
 *
 * Unit tests for the S9 request-scoped memoization of theme_meta():
 * the meta-tag result only depends on the current request, so repeat
 * calls within one request must return the memoized array without
 * recomputing metatag_by_path()/metatag_by_query().
 */

use PHPUnit\Framework\TestCase;

class ThemeMetaMemoizationTest extends TestCase
{
    protected function setUp(): void
    {
        if (function_exists('reset_theme_meta_cache')) {
            reset_theme_meta_cache();
        }
    }

    protected function tearDown(): void
    {
        if (function_exists('reset_theme_meta_cache')) {
            reset_theme_meta_cache();
        }
    }

    public function testThemeMetaReturnsPresetHolderWithoutRecompute()
    {
        $preset = array('site_schema' => 'S', 'site_meta_tags' => 'M');
        $holder = &theme_meta_cache_holder();
        $holder = $preset;

        $this->assertSame($preset, theme_meta());
        $this->assertSame($preset, theme_meta());
    }

    public function testResetThemeMetaCacheClearsHolder()
    {
        $holder = &theme_meta_cache_holder();
        $holder = array('site_schema' => 'S', 'site_meta_tags' => 'M');

        reset_theme_meta_cache();

        $this->assertNull(theme_meta_cache_holder());
    }
}
