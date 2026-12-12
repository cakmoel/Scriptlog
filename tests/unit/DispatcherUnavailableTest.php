<?php

use PHPUnit\Framework\TestCase;

/**
 * DispatcherUnavailableTest
 *
 * Verifies the self-contained 503 page shown when the application dispatcher
 * cannot be initialized (for example missing/mismatched DB schema or config).
 *
 * @category   UnitTests
 * @package    Scriptlog
 * @author     M.Noermoehammad
 * @license    MIT
 * @version    1.0.0
 * @since      2026-12-09
 */
class DispatcherUnavailableTest extends TestCase
{
    /**
     * @test
     *
     * Ensures the utility file exists and exposes the expected functions.
     *
     * @return void
     */
    public function testDispatcherUnavailableUtilityFunctionsExist()
    {
        $this->assertTrue(function_exists('scriptlog_dispatcher_unavailable_html'));
        $this->assertTrue(function_exists('scriptlog_render_dispatcher_unavailable'));
    }

    /**
     * @test
     *
     * Ensures the unavailable page is a complete, accessible HTML document.
     *
     * @return void
     */
    public function testDispatcherUnavailableHtmlIsAccessibleDocument()
    {
        $html = scriptlog_dispatcher_unavailable_html();

        $this->assertIsString($html);
        $this->assertStringContainsString('<!doctype html>', strtolower($html));
        $this->assertStringContainsString('lang="en"', $html);
        $this->assertStringContainsString('<main role="main" aria-labelledby="service-unavailable-title">', $html);
        $this->assertStringContainsString('id="service-unavailable-title"', $html);
        $this->assertStringContainsString('503 Service Unavailable', $html);
        $this->assertStringContainsString('name="robots" content="noindex,nofollow"', $html);
        $this->assertStringContainsString('name="viewport"', $html);
    }

    /**
     * @test
     *
     * Ensures the page explains the problem and gives actionable next steps
     * without leaking internal secrets.
     *
     * @return void
     */
    public function testDispatcherUnavailableHtmlContainsActionableGuidance()
    {
        $html = scriptlog_dispatcher_unavailable_html();

        $this->assertStringContainsString('request dispatcher was not initialized', $html);
        $this->assertStringContainsString('config.php', $html);
        $this->assertStringContainsString('.env', $html);
        $this->assertStringContainsString('table prefix', $html);
        $this->assertStringContainsString('tbl_settings', $html);
        $this->assertStringContainsString('tbl_themes', $html);
        $this->assertStringContainsString('tbl_users', $html);

        // Must not leak credentials, DSNs, hostnames, or file paths.
        $this->assertStringNotContainsString('blogwaredb', $html);
        $this->assertStringNotContainsString('tpglkl_', $html);
        $this->assertStringNotContainsString('DB_PASS', $html);
        $this->assertStringNotContainsString('password', strtolower($html));
        $this->assertStringNotContainsString('/var/www', $html);
    }

    /**
     * @test
     *
     * Ensures the page includes basic responsive/usable styling.
     *
     * @return void
     */
    public function testDispatcherUnavailableHtmlIncludesResponsiveStyling()
    {
        $html = scriptlog_dispatcher_unavailable_html();

        $this->assertStringContainsString('<style>', $html);
        $this->assertStringContainsString('max-width', $html);
        $this->assertStringContainsString('@media (max-width: 640px)', $html);
        $this->assertStringContainsString('prefers-reduced-motion', $html);
    }

    /**
     * @test
     *
     * Ensures the render helper emits the 503 HTML body.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function testDispatcherUnavailableRenderOutputsHtmlAndStatus()
    {
        require_once dirname(dirname(__DIR__)) . '/lib/common.php';
        require_once dirname(dirname(__DIR__)) . '/lib/utility/dispatcher-unavailable.php';

        http_response_code(200);
        ob_start();
        scriptlog_render_dispatcher_unavailable();
        $output = ob_get_clean();

        $this->assertSame(503, http_response_code());
        $this->assertStringContainsString('503 Service Unavailable', $output);
        $this->assertStringContainsString('service-unavailable-title', $output);
    }
}
