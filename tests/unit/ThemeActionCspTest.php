<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Regression tests for the theme action controls on the admin appearance page.
 *
 * The page runs under a nonce-based Content Security Policy, so state-changing
 * controls must be wired from the nonced inline script rather than through
 * javascript: URLs (which CSP blocks before the click handler can run).
 */
final class ThemeActionCspTest extends TestCase
{
    /**
     * Source of the admin theme list view.
     *
     * @var string
     */
    private $themeListView;

    /**
     * Load the theme list view source.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->themeListView = (string)file_get_contents(
            __DIR__ . '/../../admin/ui/appearance/all-templates.php'
        );
    }

    /**
     * Theme actions must not use javascript: URLs; CSP blocks those clicks.
     *
     * @return void
     */
    public function testThemeActionsDoNotUseJavaScriptUrls(): void
    {
        $this->assertStringNotContainsString(
            'javascript:activateTheme',
            $this->themeListView,
            'Free theme activation must not be a javascript: URL.'
        );

        $this->assertStringNotContainsString(
            'javascript:activatePremiumTheme',
            $this->themeListView,
            'Premium theme activation must not be a javascript: URL.'
        );

        $this->assertStringNotContainsString(
            'javascript:deactivateTheme',
            $this->themeListView,
            'Theme deactivation must not be a javascript: URL.'
        );
    }

    /**
     * All three theme actions must be represented by data attributes so the
     * nonced script can attach click listeners.
     *
     * @return void
     */
    public function testThemeActionsExposeDataAttributes(): void
    {
        $this->assertStringContainsString(
            'data-theme-action="activate"',
            $this->themeListView
        );

        $this->assertStringContainsString(
            'data-theme-action="activate-premium"',
            $this->themeListView
        );

        $this->assertStringContainsString(
            'data-theme-action="deactivate"',
            $this->themeListView
        );

        $this->assertStringContainsString(
            'data-theme-id=',
            $this->themeListView
        );

        $this->assertStringContainsString(
            'data-theme-title=',
            $this->themeListView
        );
    }

    /**
     * The click listeners must live in the nonced inline script so they are
     * allowed by the enforced script-src CSP.
     *
     * @return void
     */
    public function testThemeActionListenersAreRegisteredFromNoncedScript(): void
    {
        $this->assertStringContainsString(
            'nonce="<?= defined(\'CSP_NONCE\') ? CSP_NONCE : \'\'; ?>"',
            $this->themeListView
        );

        $this->assertStringContainsString(
            "addEventListener('click'",
            $this->themeListView
        );

        $this->assertStringContainsString(
            "querySelectorAll('[data-theme-action]'",
            $this->themeListView
        );
    }
}
