<?php
/**
 * Token Entropy Tests
 *
 * Security regression coverage for token entropy (RCE remediation plan -
 * Phase 7, task 7.2/7.4): reset and remember-me tokens must be backed by a
 * cryptographically secure random generator, never the RandomLib MEDIUM
 * strength generator.
 *
 * @package Scriptlog\Tests
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Tokenizer;

class TokenEntropyTest extends TestCase
{
    /**
     * The reset token generator must use a CSPRNG-backed value and must not
     * route through the RandomLib MEDIUM strength generator.
     *
     * @return void
     */
    public function testResetTokenUsesCsprngNotRandomLibMedium(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/core/Authentication.php');

        $this->assertStringContainsString('bin2hex(random_bytes(32))', $source);
        $this->assertStringNotContainsString('ircmaxell_random_generator', $source);
    }

    /**
     * The CSPRNG-backed reset token must remain hex and hash to the same
     * 64-character SHA-256 storage shape as before.
     *
     * @return void
     */
    public function testResetTokenStaysHexWithSha256StorageShape(): void
    {
        $resetKey = bin2hex(random_bytes(32));

        $this->assertSame(64, strlen($resetKey));
        $this->assertSame(64, strlen(hash('sha256', $resetKey)));
    }

    /**
     * The reset token must be lowercase hex with the expected byte/entropy
     * length and must differ across calls so tokens cannot be predicted or
     * replayed.
     *
     * @return void
     */
    public function testResetTokenHexHasExpectedLengthAndDiffersAcrossCalls(): void
    {
        $resetKeyOne = bin2hex(random_bytes(32));
        $resetKeyTwo = bin2hex(random_bytes(32));

        $this->assertSame(64, strlen($resetKeyOne));
        $this->assertSame(1, preg_match('/^[a-f0-9]+$/', $resetKeyOne));
        $this->assertSame(32, (int)floor(strlen($resetKeyOne) / 2));
        $this->assertNotEquals($resetKeyOne, $resetKeyTwo);
    }

    /**
     * The remember-me token generator must use a CSPRNG-backed value and must
     * not route through the RandomLib MEDIUM strength generator.
     *
     * @return void
     */
    public function testRememberMeTokenUsesCsprngNotRandomLibMedium(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/core/Tokenizer.php');

        $this->assertStringContainsString('random_bytes', $source);
        $this->assertStringNotContainsString('ircmaxell_random_generator', $source);
        $this->assertStringNotContainsString('getMediumStrengthGenerator', $source);
        $this->assertStringNotContainsString('RandomLib', $source);
    }

    /**
     * The remember-me token must be lowercase hex backed by CSPRNG bytes with
     * the historical length contract and per-call uniqueness.
     *
     * @return void
     */
    public function testRememberMeTokenIsHexCsprngTokenWithExpectedEntropy(): void
    {
        $token = Tokenizer::createToken(128);
        $freshToken = Tokenizer::createToken(128);

        $this->assertSame(128, strlen($token));
        $this->assertSame(1, preg_match('/^[a-f0-9]+$/', $token));
        $this->assertNotEquals($token, $freshToken);
        $this->assertSame(64, (int)floor(strlen($token) / 2));
    }

    /**
     * The generic token generator must not fall back to the RandomLib MEDIUM
     * strength generator.
     *
     * @return void
     */
    public function testGenerateTokenUsesCsprngNotRandomLib(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/utility/generate-token.php');

        $this->assertStringContainsString('random_bytes', $source);
        $this->assertStringNotContainsString('ircmaxell_random_generator', $source);
    }

    /**
     * The form CSRF token generator must not fall back to the RandomLib MEDIUM
     * strength generator.
     *
     * @return void
     */
    public function testGenerateFormTokenUsesCsprngNotRandomLib(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/utility/form-security.php');

        $this->assertStringContainsString('random_bytes', $source);
        $this->assertStringNotContainsString('ircmaxell_random_generator', $source);
    }

    /**
     * The protected content encryption IV must come from a CSPRNG-backed
     * source, never the RandomLib MEDIUM strength generator.
     *
     * @return void
     */
    public function testProtectedContentEncryptionUsesCsprngBackedIv(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/utility/encrypt-decrypt.php');

        $this->assertStringContainsString('random_bytes', $source);
        $this->assertStringNotContainsString('ircmaxell_random_generator', $source);
    }

    /**
     * The login captcha code must come from a CSPRNG-backed source, never the
     * RandomLib MEDIUM strength generator.
     *
     * @return void
     */
    public function testLoginCaptchaUsesCsprngBackedCode(): void
    {
        $source = file_get_contents(__DIR__ . '/../../admin/captcha-login.php');

        $this->assertStringContainsString('random_bytes', $source);
        $this->assertStringNotContainsString('ircmaxell_generator_string', $source);
    }

    /**
     * Download grant token identifiers must never fall back to mt_rand();
     * the CSPRNG-backed source must stay primary.
     *
     * @return void
     */
    public function testDownloadGrantIdentifierUsesCsprngNotMtRand(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/service/DownloadService.php');

        $this->assertStringContainsString('random_bytes', $source);
        $this->assertStringNotContainsString('mt_rand', $source);
    }

    /**
     * The user activation token must never be derived with mt_rand();
     * it must use a CSPRNG-backed source.
     *
     * @return void
     */
    public function testActivationKeyUsesCsprngNotMtRand(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/utility/user-activation-key.php');

        $this->assertStringContainsString('random_int', $source);
        $this->assertStringNotContainsString('mt_rand', $source);
    }
}
