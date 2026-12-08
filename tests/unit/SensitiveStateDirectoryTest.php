<?php
/**
 * Sensitive State Directory Tests
 *
 * Security regression coverage for web-readable protected state directories
 * (RCE remediation plan - Phase 4, tasks 4.1 and 4.5): the shipped root .htaccess must
 * deny direct access to the runtime log/cache trees, must block the
 * web-readable state file extensions, and must be backed by deny files that
 * the runtime writers keep in place.
 *
 * @package Scriptlog\Tests
 */

use PHPUnit\Framework\TestCase;

class SensitiveStateDirectoryTest extends TestCase
{
    /**
     * Absolute path to the shipped root .htaccess file.
     *
     * @var string
     */
    private $htaccessPath;

    /**
     * PHPUnit setup.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->htaccessPath = __DIR__ . '/../../.htaccess';
    }

    /**
     * The root .htaccess must deny access to the public/log/ tree.

     * @return void
     */
    public function testRootHtaccessDeniesPublicLogDirectory(): void
    {
        $source = file_get_contents($this->htaccessPath);

        $this->assertStringContainsString('RewriteRule ^public/log/', $source);
        $this->assertStringContainsString('Deny from all', $source);
    }

    /**
     * The root .htaccess must deny access to the public/cache/ tree.

     * @return void
     */
    public function testRootHtaccessDeniesPublicCacheDirectory(): void
    {
        $source = file_get_contents($this->htaccessPath);

        $this->assertStringContainsString('RewriteRule ^public/cache/', $source);
        $this->assertStringContainsString('Deny from all', $source);
    }

    /**
     * The root .htaccess must block web-readable state files by extension.

     * @return void
     */
    public function testRootHtaccessBlocksJsonAndRatelimitExtensions(): void
    {
        $source = file_get_contents($this->htaccessPath);

        $this->assertStringContainsString('json|ratelimit', $source);
        $this->assertStringContainsString('<FilesMatch', $source);
    }

    /**
     * The public/log/.htaccess deny file must exist and deny all access.

     * @return void
     */
    public function testPublicLogHtaccessDeniesAllAccess(): void
    {
        $this->assertFileExists(__DIR__ . '/../../public/log/.htaccess');

        $source = file_get_contents(__DIR__ . '/../../public/log/.htaccess');

        $this->assertStringContainsString('Require all denied', $source);
        $this->assertStringContainsString('Deny from all', $source);
    }

    /**
     * The public/cache/rate_limit/.htaccess deny file must exist and deny all access.

     * @return void
     */
    public function testPublicCacheRateLimitHtaccessDeniesAllAccess(): void
    {
        $this->assertFileExists(__DIR__ . '/../../public/cache/rate_limit/.htaccess');

        $source = file_get_contents(__DIR__ . '/../../public/cache/rate_limit/.htaccess');

        $this->assertStringContainsString('Require all denied', $source);
        $this->assertStringContainsString('Deny from all', $source);
    }

    /**
     * The public/log/unlock_attempts/.htaccess deny file must exist and deny all access.

     * @return void
     */
    public function testPublicLogUnlockAttemptsHtaccessDeniesAllAccess(): void
    {
        $this->assertFileExists(__DIR__ . '/../../public/log/unlock_attempts/.htaccess');

        $source = file_get_contents(__DIR__ . '/../../public/log/unlock_attempts/.htaccess');

        $this->assertStringContainsString('Require all denied', $source);
        $this->assertStringContainsString('Deny from all', $source);
    }

    /**
     * The runtime writers must recreate the deny .htaccess when they create
     * the state directories they manage.

     * @return void
     */
    public function testStateWritersRecreateDenyFiles(): void
    {
        $protectedPostSource = file_get_contents(__DIR__ . '/../../lib/utility/protected-post.php');
        $this->assertStringContainsString('function track_failed_unlock_attempt', $protectedPostSource);
        $this->assertStringContainsString('Require all denied', $protectedPostSource);

        $rateLimiterSource = file_get_contents(__DIR__ . '/../../lib/core/RateLimiter.php');
        $this->assertStringContainsString('function ensureCacheDir', $rateLimiterSource);
        $this->assertStringContainsString('Require all denied', $rateLimiterSource);
    }
}
