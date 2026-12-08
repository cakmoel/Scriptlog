<?php
/**
 * PhpRuntimeSecurityGuardTest
 *
 * Unit tests for the PHP core RCE runtime guard (CVE-2026-109618 /
 * CVE-2026-109619 / CVE-2026-115560).
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\PhpRuntimeSecurityGuard;

class PhpRuntimeSecurityGuardTest extends TestCase
{
    /**
     * Build a safe INI snapshot that produces no findings on a patched runtime.
     *
     * @param array<string, string> $overrides Directive overrides
     * @return array<string, string>
     */
    private function safeIni(array $overrides = array()): array
    {
        return array_merge(
            array(
                'session.upload_progress.enabled' => '0',
                'session.serialize_handler' => 'php',
                'fatal_error_backtraces' => '0',
                'display_errors' => '0',
                'memory_limit' => '128M',
                'post_max_size' => '8M',
            ),
            $overrides
        );
    }

    /**
     * The live runtime must be evaluated without throwing.
     */
    public function testEvaluateReturnsRuntimeSnapshot(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate();

        $this->assertSame(PHP_VERSION, $result['version']);
        $this->assertArrayHasKey('branch', $result);
        $this->assertArrayHasKey('patched', $result);
        $this->assertArrayHasKey('severity', $result);
        $this->assertIsArray($result['findings']);
        $this->assertIsArray($result['mitigations']);
    }

    /**
     * Every fixed release and its immediate predecessor.
     *
     * @dataProvider fixedReleaseProvider
     */
    public function testIsPatchedEvaluatesFixedReleases(string $version, bool $expected): void
    {
        $this->assertSame($expected, PhpRuntimeSecurityGuard::isPatched($version));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public function fixedReleaseProvider(): array
    {
        return array(
            '8.5.12 patched' => array('8.5.12', true),
            '8.5.11 affected' => array('8.5.11', false),
            '8.4.27 patched' => array('8.4.27', true),
            '8.4.26 affected' => array('8.4.26', false),
            '8.3.36 patched' => array('8.3.36', true),
            '8.3.35 affected' => array('8.3.35', false),
            '8.2.35 patched' => array('8.2.35', true),
            '8.2.34 affected' => array('8.2.34', false),
        );
    }

    /**
     * End-of-life branches have no upstream fix and must be critical.
     *
     * @dataProvider eolProvider
     */
    public function testEolBranchesAreCritical(string $version): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate($version, $this->safeIni());

        $this->assertFalse($result['patched']);
        $this->assertTrue(PhpRuntimeSecurityGuard::isVulnerable($version));
        $this->assertSame('critical', $result['severity']);
        $this->assertSame('php_runtime_unpatched', $result['findings'][0]['code']);
        $this->assertNotSame(array(), $result['mitigations']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function eolProvider(): array
    {
        return array(
            'php 7.4' => array('7.4.33'),
            'php 8.0' => array('8.0.30'),
            'php 8.1' => array('8.1.31'),
            'php 5.6' => array('5.6.40'),
        );
    }

    /**
     * A branch newer than 8.5 inherits the complete patch.
     */
    public function testFutureBranchInheritsFix(): void
    {
        $this->assertTrue(PhpRuntimeSecurityGuard::isPatched('8.6.0'));
    }

    /**
     * An unparseable version must never be treated as patched.
     */
    public function testUnparseableVersionIsNotPatched(): void
    {
        $this->assertFalse(PhpRuntimeSecurityGuard::isPatched('not-a-version'));
    }

    /**
     * A patched runtime with safe INI values reports no findings.
     */
    public function testSafeRuntimeHasNoFindings(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate('8.4.27', $this->safeIni());

        $this->assertTrue($result['patched']);
        $this->assertSame('ok', $result['severity']);
        $this->assertSame(array(), $result['findings']);
        $this->assertSame(array(), $result['mitigations']);
    }

    /**
     * session.upload_progress.enabled is a confirmed early consumer.
     */
    public function testUploadProgressEnabledIsFlagged(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate(
            '8.5.12',
            $this->safeIni(array('session.upload_progress.enabled' => '1'))
        );

        $this->assertSame('warning', $result['severity']);
        $this->assertSame('upload_progress_enabled', $result['findings'][0]['code']);
    }

    /**
     * fatal_error_backtraces is the confirmed producer path on PHP 8.5.
     */
    public function testFatalErrorBacktracesFlaggedOnPhp85(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate(
            '8.5.12',
            $this->safeIni(array('fatal_error_backtraces' => '1'))
        );

        $codes = array_column($result['findings'], 'code');

        $this->assertContains('fatal_error_backtraces_enabled', $codes);
        $this->assertSame('warning', $result['severity']);
    }

    /**
     * The directive does not exist before PHP 8.5 and must be ignored.
     */
    public function testFatalErrorBacktracesIgnoredBeforePhp85(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate(
            '8.4.27',
            $this->safeIni(array('fatal_error_backtraces' => '1'))
        );

        $this->assertSame(array(), $result['findings']);
    }

    /**
     * A non-default serialize handler maps to CVE-2026-115560.
     */
    public function testNonDefaultSerializeHandlerIsFlagged(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate(
            '8.4.27',
            $this->safeIni(array('session.serialize_handler' => 'php_serialize'))
        );

        $this->assertSame('serialize_handler_non_default', $result['findings'][0]['code']);
    }

    /**
     * display_errors outside development is an information leak.
     */
    public function testDisplayErrorsFlaggedOutsideDevelopment(): void
    {
        if (defined('APP_DEVELOPMENT') && APP_DEVELOPMENT === true) {
            $this->markTestSkipped('APP_DEVELOPMENT is enabled in this test environment.');
        }

        $result = PhpRuntimeSecurityGuard::evaluate(
            '8.4.27',
            $this->safeIni(array('display_errors' => '1'))
        );

        $this->assertSame('info', $result['findings'][0]['severity']);
        $this->assertSame('display_errors_enabled', $result['findings'][0]['code']);
    }

    /**
     * Multiple findings must resolve to the highest severity.
     */
    public function testHighestSeverityWins(): void
    {
        $result = PhpRuntimeSecurityGuard::evaluate(
            '7.4.33',
            $this->safeIni(
                array(
                    'session.upload_progress.enabled' => '1',
                    'display_errors' => '1',
                )
            )
        );

        $this->assertSame('critical', $result['severity']);
        $this->assertGreaterThanOrEqual(2, count($result['findings']));
    }

    /**
     * The fixed-release matrix is exposed for operator tooling.
     */
    public function testFixedReleasesAreExposed(): void
    {
        $fixed = PhpRuntimeSecurityGuard::fixedReleases();

        $this->assertSame('8.5.12', $fixed['8.5']);
        $this->assertSame('8.4.27', $fixed['8.4']);
        $this->assertSame('8.3.36', $fixed['8.3']);
        $this->assertSame('8.2.35', $fixed['8.2']);
    }

    /**
     * report() is safe to call and returns the evaluation result.
     */
    public function testReportReturnsEvaluation(): void
    {
        $result = PhpRuntimeSecurityGuard::report($this->safeIni());

        $this->assertArrayHasKey('patched', $result);
        $this->assertArrayHasKey('severity', $result);
    }

    /**
     * enforce() is a no-op unless strict mode is explicitly enabled.
     */
    public function testEnforceIsNoOpWithoutStrictMode(): void
    {
        $this->assertFalse(
            defined('SCRIPTLOG_STRICT_PHP_SECURITY') && SCRIPTLOG_STRICT_PHP_SECURITY === true
        );

        PhpRuntimeSecurityGuard::enforce($this->safeIni());
        $this->addToAssertionCount(1);
    }
}
