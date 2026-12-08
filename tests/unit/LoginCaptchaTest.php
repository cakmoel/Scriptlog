<?php

/**
 * Login CAPTCHA Tests
 *
 * Security regression coverage for the admin login CAPTCHA endpoint
 * (admin/captcha-login.php):
 *  - CSPRNG-backed captcha code generation (random_bytes, no insecure fallback)
 *  - Explicit exception handling for random_bytes() failures
 *  - Moderate visual obfuscation of the generated GD image
 *
 * @package Scriptlog\Tests
 */

use PHPUnit\Framework\TestCase;

class LoginCaptchaTest extends TestCase
{
    /**
     * Absolute source path of the login captcha image endpoint.
     *
     * @return string
     */
    private function getCaptchaLoginSource(): string
    {
        return file_get_contents(__DIR__ . '/../../admin/captcha-login.php');
    }

    /**
     * The login captcha code must be CSPRNG-backed via random_bytes() and must
     * not fall back to the OpenSSL pseudo-random generator (or any
     * function_exists() ternary) on supported PHP versions.
     *
     * @return void
     */
    public function testLoginCaptchaCodeUsesCsprngWithoutInsecureFallback(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('bin2hex(random_bytes(32))', $source);
        $this->assertStringNotContainsString('openssl_random_pseudo_bytes', $source);
        $this->assertStringNotContainsString("function_exists('random_bytes')", $source);
    }

    /**
     * The captcha code must keep the historical shape: hex bytes from the
     * CSPRNG, truncated to six characters.
     *
     * @return void
     */
    public function testLoginCaptchaCodeIsSixCharFromCsprngHexBytes(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('substr($random_alpha, 0, 6)', $source);
    }

    /**
     * The captcha code generator must let random_bytes() failures propagate to
     * an explicit catch block that handles the error (no silent degradation).
     *
     * @return void
     */
    public function testLoginCaptchaCodeGenerationFailureIsHandledExplicitly(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('catch (\Throwable', $source);
    }

    /**
     * The generated captcha image must use randomized dimensions instead of a
     * fixed canvas size.
     *
     * @return void
     */
    public function testLoginCaptchaImageDimensionsAreRandomized(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('imagecreatetruecolor($width, $height)', $source);
        $this->assertStringNotContainsString('imagecreatetruecolor(70, 30)', $source);
    }

    /**
     * The captcha image background must come from a controlled palette instead
     * of a single hard-coded fill color.
     *
     * @return void
     */
    public function testLoginCaptchaBackgroundUsesControlledPalette(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('$background_palette', $source);
        $this->assertStringNotContainsString('imagecolorallocate($layer, 127, 255, 0)', $source);
    }

    /**
     * The captcha image text color must come from a controlled palette instead
     * of a hard-coded black allocation.
     *
     * @return void
     */
    public function testLoginCaptchaTextColorUsesControlledPalette(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('$text_palette', $source);
        $this->assertStringNotContainsString('imagecolorallocate($layer, 0, 0, 0)', $source);
    }

    /**
     * The captcha text position and font size must be randomized instead of
     * using the hard-coded position and font from the base implementation.
     *
     * @return void
     */
    public function testLoginCaptchaCharacterPositionAndFontAreRandomized(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('imagestring($layer, $font', $source);
        $this->assertStringNotContainsString('imagestring($layer, 5, 5', $source);
    }

    /**
     * The captcha image must include noise pixels and interference lines to
     * raise the difficulty of automated recognition.
     *
     * @return void
     */
    public function testLoginCaptchaAddsNoiseAndInterferenceLines(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('imagesetpixel', $source);
        $this->assertStringContainsString('imageline', $source);
    }

    /**
     * The captcha image must apply a randomized rotation to the text.
     *
     * @return void
     */
    public function testLoginCaptchaAppliesRandomizedRotation(): void
    {
        $source = $this->getCaptchaLoginSource();

        $this->assertStringContainsString('imagerotate', $source);
    }
}
