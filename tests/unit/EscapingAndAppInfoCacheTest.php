<?php
/**
 * EscapingAndAppInfoCacheTest
 *
 * Covers the two request-scoped caches added for F9
 * (plan/DYNAMIC_PATH_OPTIMIZATION_NOV2026.md):
 * - escape_html() reuses one Laminas Escaper per encoding instead of
 *   constructing a new one on every call.
 * - app_info() memoizes its derived array.
 *
 * Both must be behaviour-preserving, so the escaping assertions run against
 * fixed expected strings rather than against the cache itself.
 */

use PHPUnit\Framework\TestCase;

class EscapingAndAppInfoCacheTest extends TestCase
{
    protected function setUp(): void
    {
        // The unit suite runs without a database. Seed the settings memo with a
        // deterministic map so app_info() never reaches medoo_init()/PDO.
        $settings = &app_settings_cache();
        $settings = array(
            'site_name' => 'Scriptlog Test',
            'site_tagline' => 'Test tagline',
            'site_description' => 'Test description',
            'site_keywords' => 'test',
            'site_email' => 'test@example.com',
            'app_key' => 'test-key',
            'app_url' => 'https://example.test',
            'post_per_page' => '10',
            'post_per_rss' => '10',
            'post_per_archive' => '10',
            'comment_per_post' => '10',
            'permalink_setting' => 'yes',
            'timezone_setting' => '{"timezone_identifier":"UTC"}',
        );

        reset_app_info_cache();

        // Start each test from a clean escaper cache.
        $escapers = &escape_html_escaper_cache();
        $escapers = array();
    }

    protected function tearDown(): void
    {
        reset_app_info_cache();

        $settings = &app_settings_cache();
        $settings = null;

        $escapers = &escape_html_escaper_cache();
        $escapers = array();
    }

    public function testEscapeHtmlProducesExpectedOutput()
    {
        $this->assertSame(
            '&lt;b&gt;&quot;x&quot; &amp; y&lt;/b&gt;',
            escape_html('<b>"x" & y</b>', 'html')
        );
    }

    public function testEscapeHtmlAttributesProducesExpectedOutput()
    {
        $this->assertSame(
            '&quot;quoted&quot;',
            escape_html('"quoted"', 'html_attributes')
        );
    }

    public function testEscapeHtmlReturnsEmptyStringForNull()
    {
        $this->assertSame('', escape_html(null));
    }

    public function testEscapeHtmlReusesOneEscaperPerEncoding()
    {
        escape_html('a', 'html');
        escape_html('b', 'html');
        escape_html('c', 'html_attributes');

        $escapers = &escape_html_escaper_cache();

        $this->assertCount(1, $escapers, 'Repeated calls must reuse the cached Escaper');
        $this->assertArrayHasKey('utf-8', $escapers);
        $this->assertInstanceOf(\Laminas\Escaper\Escaper::class, $escapers['utf-8']);
    }

    public function testEscapeHtmlKeepsSeparateEscaperPerEncoding()
    {
        escape_html('a', 'html', 'utf-8');
        escape_html('b', 'html', 'iso-8859-1');

        $escapers = &escape_html_escaper_cache();

        $this->assertCount(2, $escapers);
        $this->assertArrayHasKey('utf-8', $escapers);
        $this->assertArrayHasKey('iso-8859-1', $escapers);
    }

    public function testEscapeHtmlOutputIsStableAcrossRepeatedCalls()
    {
        $first = escape_html('<script>alert("x")</script>', 'html');
        $second = escape_html('<script>alert("x")</script>', 'html');

        $this->assertSame($first, $second);
        $this->assertStringNotContainsString('<script>', $second);
    }

    public function testAppInfoIsMemoized()
    {
        $first = app_info();
        $second = app_info();

        $this->assertIsArray($first);
        $this->assertSame($first, $second, 'app_info() must return the memoized array');
        $this->assertNotNull(app_info_cache());
    }

    public function testAppInfoHasExpectedKeys()
    {
        $info = app_info();

        foreach ([
            'site_name', 'site_tagline', 'site_description', 'site_keywords',
            'site_email', 'app_key', 'app_url', 'post_per_page', 'post_per_rss',
            'post_per_archive', 'comment_per_post', 'permalink_setting',
            'timezone_setting',
        ] as $key) {
            $this->assertArrayHasKey($key, $info);
        }
    }

    public function testResetAppInfoCacheClearsMemoizedValue()
    {
        app_info();
        $this->assertNotNull(app_info_cache());

        reset_app_info_cache();

        $this->assertNull(app_info_cache());
    }
}
