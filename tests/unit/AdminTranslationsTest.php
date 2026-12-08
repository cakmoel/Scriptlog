<?php
/**
 * Admin Translations Test
 *
 * Pure-function unit tests for the admin panel translation layer
 * (lib/utility/admin-translations.php).
 *
 * Covers the hardcoded fallback translation chain (per-locale overrides,
 * English fallback, unknown key passthrough) and the admin_t() placeholder
 * interpolation. The database-backed lookup path is intentionally not
 * exercised here (no DB in unit tests); failures there fall through to the
 * same fallback chain.
 *
 * @category Tests
 * @version 1.0
 * @since 1.0
 */

use PHPUnit\Framework\TestCase;

class AdminTranslationsTest extends TestCase
{
    /**
     * Test admin_translate returns the hardcoded fallback for a known key
     */
    public function testAdminTranslateReturnsFallbackTranslationForKnownKey(): void
    {
        $this->assertSame('Save', admin_translate('form.save'));
    }

    /**
     * Test admin_translate returns the key itself when no translation exists
     */
    public function testAdminTranslateReturnsKeyWhenNoFallbackExists(): void
    {
        $this->assertSame('nav.unknown_key', admin_translate('nav.unknown_key'));
    }

    /**
     * Test admin_translate with an explicit locale returns that locale value
     */
    public function testAdminTranslateAppliesExplicitLocaleOverride(): void
    {
        $this->assertSame('حفظ', admin_translate('form.save', 'ar'));
    }

    /**
     * Test admin_translate falls back to English when the locale has no entry
     */
    public function testAdminTranslateFallsBackToEnglishWhenLocaleKeyMissing(): void
    {
        // 'nav.widgets' exists in English but not in the French fallback map
        $this->assertSame('Widgets', admin_translate('nav.widgets', 'fr'));
    }

    /**
     * Test admin_translate falls back to English for an unsupported locale
     */
    public function testAdminTranslateFallsBackToEnglishForUnsupportedLocale(): void
    {
        $this->assertSame('Save', admin_translate('form.save', 'xx'));
    }

    /**
     * Test admin_translate falls back to English when resolved via admin locale
     */
    public function testAdminTranslateFallsBackToEnglishViaAdminLocale(): void
    {
        $_SESSION['admin_locale'] = 'fr';

        // 'nav.widgets' is missing from the French fallback map
        $this->assertSame('Widgets', admin_translate('nav.widgets'));

        unset($_SESSION['admin_locale']);
    }

    /**
     * Test admin_t returns the translation unchanged when no params are given
     */
    public function testAdminTReturnsTranslationWhenNoParamsAreGiven(): void
    {
        $this->assertSame('Save', admin_t('form.save', array(), 'en'));
    }

    /**
     * Test admin_t replaces :placeholder tokens with the provided values
     */
    public function testAdminTInterpolateNamedParams(): void
    {
        $this->assertSame('Welcome John!', admin_t('Welcome :name!', array('name' => 'John'), 'en'));
    }

    /**
     * Test admin_t returns the English translation when no params are given
     */
    public function testAdminTReturnsTranslationUnmodifiedWithoutParams(): void
    {
        $this->assertSame('Save Draft', admin_t('button.draft', array(), 'en'));
    }

    /**
     * Test admin_is_rtl returns false for the default English locale
     */
    public function testAdminIsRtlFalseForEnglishLocale(): void
    {
        unset($_SESSION['admin_locale'], $_COOKIE['admin_locale']);

        $this->assertFalse(admin_is_rtl());
    }

    /**
     * Test admin_is_rtl returns true for Arabic locale
     */
    public function testAdminIsRtlTrueForArabicLocale(): void
    {
        $_SESSION['admin_locale'] = 'ar';

        $this->assertTrue(admin_is_rtl());

        unset($_SESSION['admin_locale']);
    }

    /**
     * Test admin_get_available_locales returns all supported admin locales
     */
    public function testAdminGetAvailableLocalesContainsSupportedLocales(): void
    {
        $locales = admin_get_available_locales();

        $this->assertIsArray($locales);
        $this->assertArrayHasKey('en', $locales);
        $this->assertArrayHasKey('ar', $locales);
        $this->assertArrayHasKey('zh', $locales);
        $this->assertArrayHasKey('fr', $locales);
        $this->assertArrayHasKey('ru', $locales);
        $this->assertArrayHasKey('es', $locales);
        $this->assertArrayHasKey('id', $locales);
    }
}
