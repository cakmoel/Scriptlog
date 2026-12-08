<?php
/**
 * RceRemediationTest
 *
 * Regression tests for the RCE audit remediation plan
 * (plan/RCE_REMEDIATION_PLAN.md, follow-up to
 * report/RCE_AUDIT_REPORT_20260816_081632.md).
 *
 * Covers R1 (stored-XSS sanitizer completeness), R2 (CSP nonce builder),
 * R3 (per-form CSRF key separation) and R5 (plugin directory basename).
 * Written red-first: each test fails on the pre-remediation code.
 */

use PHPUnit\Framework\TestCase;

class RceRemediationTest extends TestCase
{
    /**
     * Strip every inline event-handler attribute, not just the 12 names in
     * the legacy deny list (R1).
     *
     * @return void
     */
    public function testSanitizerStripsAllEventHandlerAttributes()
    {
        $payloads = array(
            '&lt;img src=x onerror=alert(1)&gt;',
            '&lt;svg onload=alert(1)&gt;',
            '&lt;div onanimationstart=alert(1)&gt;x&lt;/div&gt;',
            '&lt;img src=x onpointerenter=alert(1)&gt;',
            '&lt;details ontoggle=alert(1)&gt;x&lt;/details&gt;',
            '&lt;img src=x onauxclick=alert(1)&gt;',
            '&lt;body onpointerdown=alert(1)&gt;',
            '&lt;a onclick=alert(1)&gt;x&lt;/a&gt;',
        );

        foreach ($payloads as $payload) {
            $clean = sanitize_post_content_uncached($payload);
            $this->assertDoesNotMatchRegularExpression(
                '/on\w+\s*=/i',
                $clean,
                'Event handler survived sanitization: ' . $clean
            );
        }
    }

    /**
     * Neutralize dangerous URL schemes in link/scriptable attributes (R1).
     *
     * @return void
     */
    public function testSanitizerNeutralizesDangerousSchemes()
    {
        $clean = sanitize_post_content_uncached(
            '&lt;a href=&quot;javascript:alert(1)&quot;&gt;x&lt;/a&gt;'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/javascript\s*:/i',
            $clean,
            'javascript: URL survived sanitization: ' . $clean
        );

        $clean = sanitize_post_content_uncached(
            '&lt;a href=&quot;  JaVaScRiPt:alert(1)&quot;&gt;x&lt;/a&gt;'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/javascript\s*:/i',
            $clean,
            'Mixed-case javascript: URL survived sanitization: ' . $clean
        );
    }

    /**
     * Benign markup must survive the hardened pipeline (no over-stripping).
     *
     * @return void
     */
    public function testSanitizerPreservesBenignMarkup()
    {
        $clean = sanitize_post_content_uncached(
            '&lt;p&gt;Hello &lt;b&gt;world&lt;/b&gt;&lt;/p&gt;'
        );
        $this->assertStringContainsString('Hello', $clean);
        $this->assertStringContainsString('world', $clean);

        $clean = sanitize_post_content_uncached(
            '&lt;a href=&quot;https://example.com&quot;&gt;link&lt;/a&gt;'
        );
        $this->assertStringContainsString('https://example.com', $clean);
    }

    /**
     * The enforced CSP must carry a per-request nonce, block inline
     * event-handler attributes via `script-src-attr 'none'`, and allow no
     * 'unsafe-inline' fallback in script-src (R2).
     *
     * @return void
     */
    public function testCspBuilderEmitsNonce()
    {
        $this->assertTrue(
            function_exists('build_csp_headers'),
            'build_csp_headers() helper must exist.'
        );

        $headers = build_csp_headers('http://example.com', 'dGVzdG5vbmNl');
        $this->assertArrayHasKey('enforced', $headers);
        $this->assertArrayHasKey('reportOnly', $headers);

        $this->assertStringContainsString(
            "'nonce-dGVzdG5vbmNl'",
            $headers['enforced'],
            'Enforced CSP must carry the nonce.'
        );
        $this->assertStringContainsString(
            "script-src-attr 'none'",
            $headers['enforced'],
            'Event-handler attributes must stay blocked.'
        );

        // script-src must be nonce-only: extract the directive and require
        // that it carries the nonce but no 'unsafe-inline' fallback.
        // (style-src legitimately keeps 'unsafe-inline', so match precisely.)
        $this->assertSame(
            1,
            preg_match('/script-src ([^;]+);/', $headers['enforced'], $matches),
            'Enforced CSP must contain a script-src directive.'
        );
        $this->assertStringContainsString(
            "'nonce-dGVzdG5vbmNl'",
            $matches[1],
            'script-src must carry the nonce.'
        );
        $this->assertStringNotContainsString(
            "'unsafe-inline'",
            $matches[1],
            'script-src must not allow unsafe-inline.'
        );
    }

    /**
     * A token minted for the post form must not validate on the theme
     * installer (and vice versa) — the chain's Step 3 is broken (R3).
     *
     * @return void
     */
    public function testCsrfKeysAreSeparatedPerForm()
    {
        $postToken = csrf_generate_token('csrfPostForm');
        $themeToken = csrf_generate_token('csrfThemeInstall');

        $this->assertNotEmpty($postToken);
        $this->assertNotEmpty($themeToken);
        $this->assertNotEquals($postToken, $themeToken);

        // Cross-use must fail: post token presented as theme token.
        $this->assertFalse(
            csrf_check_token('csrfThemeInstall', array('csrfThemeInstall' => $postToken)),
            'Post-form token must not satisfy the theme installer check.'
        );
        $this->assertFalse(
            csrf_check_token('csrfPostForm', array('csrfPostForm' => $themeToken)),
            'Theme-install token must not satisfy the post-form check.'
        );

        // Happy paths still work with matching keys.
        $freshPost = csrf_generate_token('csrfPostForm');
        $this->assertTrue(
            csrf_check_token('csrfPostForm', array('csrfPostForm' => $freshPost)),
            'Matching post-form token must validate.'
        );
    }

    /**
     * Plugin directory values must be reduced to their basename at write
     * time so a crafted plugin.ini cannot escape the plugin dir (R5).
     *
     * @return void
     */
    public function testPluginDirectoryIsReducedToBasename()
    {
        $service = new \Scriptlog\Service\PluginService(
            $this->createMock(\Scriptlog\Dao\PluginDao::class),
            $this->createMock(\Scriptlog\Core\FormValidator::class),
            $this->createMock(\Scriptlog\Core\Sanitize::class)
        );

        $service->setPluginDirectory('../../evil');
        $stored = $this->readPrivateProperty($service, 'directory');
        $this->assertEquals('evil', $stored);

        $service->setPluginDirectory('my-plugin');
        $stored = $this->readPrivateProperty($service, 'directory');
        $this->assertEquals('my-plugin', $stored);
    }

    /**
     * Read a private/protected property value via reflection.
     *
     * @param object $object Object under test
     * @param string $property Property name
     * @return mixed Property value
     */
    private function readPrivateProperty($object, $property)
    {
        $ref = new ReflectionProperty(get_class($object), $property);
        $ref->setAccessible(true);
        return $ref->getValue($object);
    }
}
