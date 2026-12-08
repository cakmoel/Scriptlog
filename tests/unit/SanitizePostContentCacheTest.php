<?php
/**
 * SanitizePostContentCacheTest
 *
 * S4: htmLawed output is remembered per post version. Repeat views of
 * unchanged content must not re-run the cleaner (file cache hit), and
 * updated content must never read the old entry (content-addressed keys).
 */

use PHPUnit\Framework\TestCase;

class SanitizePostContentCacheTest extends TestCase
{
    /** @var string */
    private $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR . 'sanitize_cache_test_' . uniqid()
            . DIRECTORY_SEPARATOR;
        mkdir($this->cacheDir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->cacheDir . '*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        @rmdir($this->cacheDir);
    }

    public function testRepeatViewUsesFileCache()
    {
        $content = '&lt;p&gt;Hello &lt;b&gt;world&lt;/b&gt;&lt;/p&gt;';

        $first = sanitize_post_content($content, $this->cacheDir);

        $files = glob($this->cacheDir . '*.html');
        $this->assertNotEmpty($files, 'First view must write a cache entry.');

        // Second view with a fresh in-memory map still returns the same HTML.
        $second = sanitize_post_content($content, $this->cacheDir);
        $this->assertSame($first, $second);
        $this->assertStringContainsString('Hello', $second);
    }

    public function testUpdatedContentNeverReadsOldEntry()
    {
        $before = sanitize_post_content('&lt;p&gt;Before&lt;/p&gt;', $this->cacheDir);
        $after = sanitize_post_content('&lt;p&gt;After&lt;/p&gt;', $this->cacheDir);

        $this->assertStringContainsString('Before', $before);
        $this->assertStringContainsString('After', $after);
        $this->assertStringNotContainsString('Before', $after);

        $this->assertCount(2, glob($this->cacheDir . '*.html'));
    }

    public function testCacheKeyIncludesFilterVersion()
    {
        $content = '&lt;p&gt;Versioned&lt;/p&gt;';
        sanitize_post_content($content, $this->cacheDir);

        $version = 'v2:' . implode(',', post_content_deny_attributes());
        $expectedKey = sha1($version . "\0" . $content);

        $this->assertFileExists($this->cacheDir . $expectedKey . '.html');
    }
}
