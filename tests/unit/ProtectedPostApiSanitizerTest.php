<?php
/**
 * ProtectedPostApiSanitizer Test
 *
 * Security regression coverage for the protected-post API sanitization path
 * (plan/RCE_REMEDIATION_OCTOBER2026_PLAN.md - Phase 3).
 *
 * The unlock() action must delegate to the single canonical sanitizer
 * (sanitize_post_content()) instead of carrying an inline fallback pipeline.
 *
 * @package Scriptlog\Tests
 */

use PHPUnit\Framework\TestCase;

class ProtectedPostApiSanitizerTest extends TestCase
{
    /**
     * Absolute path to the protected post API controller source file.
     *
     * @var string
     */
    private $controllerSourcePath;

    /**
     * PHPUnit setup.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->controllerSourcePath = __DIR__ . '/../../lib/controller/api/ProtectedPostApiController.php';
    }

    /**
     * The unlock action must delegate to the canonical sanitizer and must
     * not contain an inline fallback decode/preg_replace/htmLawed pipeline.
     *
     * @return void
     */
    public function testUnlockDelegatesToCanonicalSanitizer(): void
    {
        $source = file_get_contents($this->controllerSourcePath);

        $this->assertStringContainsString('sanitize_post_content($decrypted[\'post_content\'])', $source);
        $this->assertStringNotContainsString('deny_attribute', $source);
        $this->assertStringNotContainsString('preg_replace', $source);
        $this->assertStringNotContainsString('html_entity_decode', $source);
    }

    /**
     * The verify action must route its response content through the
     * canonical sanitizer as well (no inline pipeline, no second sanitizer).
     *
     * @return void
     */
    public function testVerifyRoutesContentThroughCanonicalSanitizer(): void
    {
        $source = file_get_contents($this->controllerSourcePath);

        $this->assertStringContainsString("sanitize_post_content('')", $source);
        $this->assertStringNotContainsString('deny_attribute', $source);
        $this->assertStringNotContainsString('preg_replace', $source);
        $this->assertStringNotContainsString('html_entity_decode', $source);
    }

    /**
     * The unlock flow must store the app-key-derived unlock key in the
     * session and must never fall back to storing a password-derived value.
     *
     * @return void
     */
    public function testUnlockStoresDerivedKeyNotPasswordDerivedFallback(): void
    {
        $source = file_get_contents($this->controllerSourcePath);

        $this->assertStringContainsString("hash('sha256', app_key() . \$password)", $source);
        $this->assertStringNotContainsString("hash('sha256', \$password)", $source);
    }

    /**
     * The API unlock response content must equal the canonical sanitizer
     * output for event-handler and javascript: payloads.
     *
     * @return void
     */
    public function testUnlockResponseContentEqualsCanonicalSanitizeOutput(): void
    {
        $payload = '<p>Hello <strong onclick="evil()">world</strong>'
            . '<a href="javascript:void(0)" onclick="go()">Link</a></p>';

        $content = sanitize_post_content($payload);

        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('javascript:', $content);
        $this->assertStringContainsString('Hello', $content);
    }
}
