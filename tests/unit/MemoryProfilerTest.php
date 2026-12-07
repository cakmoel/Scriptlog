<?php

defined('SCRIPTLOG') || define('SCRIPTLOG', true);

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\MemoryProfiler;

/**
 * Unit tests for {@see MemoryProfiler}.
 *
 * @category Test
 * @package  Scriptlog\Tests
 * @author   M.Noermoehammad
 * @license  MIT
 */
class MemoryProfilerTest extends TestCase
{
    public function testFormatBytes(): void
    {
        $this->assertSame('0 B', MemoryProfiler::formatBytes(0));
        $this->assertSame('512 B', MemoryProfiler::formatBytes(512));
        $this->assertSame('1.00 KiB', MemoryProfiler::formatBytes(1024));
        $this->assertSame('1.50 KiB', MemoryProfiler::formatBytes(1536));
        $this->assertSame('2.00 MiB', MemoryProfiler::formatBytes(2 * 1024 * 1024));
        $this->assertSame('1.00 GiB', MemoryProfiler::formatBytes(1024 * 1024 * 1024));
        $this->assertSame('1.5 MiB', MemoryProfiler::formatBytes(1572864, 1));
    }

    public function testMemoryLimitBytes(): void
    {
        $this->assertSame(-1, MemoryProfiler::memoryLimitBytes('-1'));
        $this->assertSame(-1, MemoryProfiler::memoryLimitBytes(''));
        $this->assertSame(-1, MemoryProfiler::memoryLimitBytes(null));
        $this->assertSame(128 * 1024 * 1024, MemoryProfiler::memoryLimitBytes('128M'));
        $this->assertSame(512 * 1024, MemoryProfiler::memoryLimitBytes('512K'));
        $this->assertSame(1024 * 1024 * 1024, MemoryProfiler::memoryLimitBytes('1G'));
        $this->assertSame(1048576, MemoryProfiler::memoryLimitBytes('1048576'));
        $this->assertSame(1610612736, MemoryProfiler::memoryLimitBytes('1.5G'));
    }

    public function testClassifyPath(): void
    {
        $root = '/var/www/app';

        $this->assertSame('lib/core', MemoryProfiler::classifyPath('/var/www/app/lib/core/Bootstrap.php', $root));
        $this->assertSame('lib/dao', MemoryProfiler::classifyPath('/var/www/app/lib/dao/PostDao.php', $root));
        $this->assertSame('lib/vendor', MemoryProfiler::classifyPath('/var/www/app/lib/vendor/vendor/autoload.php', $root));
        $this->assertSame('lib/core/HTMLPurifier', MemoryProfiler::classifyPath('/var/www/app/lib/core/HTMLPurifier/Config.php', $root));
        $this->assertSame('lib/core/HTMLPurifier', MemoryProfiler::classifyPath('/var/www/app/lib/core/HTMLPurifier.php', $root));
        $this->assertSame('lib (root)', MemoryProfiler::classifyPath('/var/www/app/lib/main.php', $root));
        $this->assertSame('public/themes/blog', MemoryProfiler::classifyPath('/var/www/app/public/themes/blog/home.php', $root));
        $this->assertSame('public/themes', MemoryProfiler::classifyPath('/var/www/app/public/themes/index.php', $root));
        $this->assertSame('admin', MemoryProfiler::classifyPath('/var/www/app/admin/index.php', $root));
        $this->assertSame('api', MemoryProfiler::classifyPath('/var/www/app/api/index.php', $root));
        $this->assertSame('root', MemoryProfiler::classifyPath('/var/www/app/index.php', $root));
        $this->assertSame('root', MemoryProfiler::classifyPath('', $root));
        $this->assertSame('lib/utility', MemoryProfiler::classifyPath('lib/utility/rate-limiter.php'));
    }

    public function testClassifyPathNormalisesWindowsSeparators(): void
    {
        $this->assertSame(
            'lib/service',
            MemoryProfiler::classifyPath('C:\\app\\lib\\service\\PostService.php', 'C:/app')
        );
    }

    public function testParseStatusText(): void
    {
        $text = "Name:\tphp\n"
            . "VmSize:\t    9304 kB\n"
            . "VmRSS:\t    2356 kB\n"
            . "VmHWM:\t    4096 kB\n"
            . "RssAnon:\t     176 kB\n"
            . "RssFile:\t    2180 kB\n"
            . "VmSwap:\t       0 kB\n"
            . "Threads:\t1\n"
            . "NotAFloat:\t 123 kB\n";

        $metrics = MemoryProfiler::parseStatusText($text);

        $this->assertSame(2356 * 1024, $metrics['rss']);
        $this->assertSame(4096 * 1024, $metrics['peak_rss']);
        $this->assertSame(176 * 1024, $metrics['rss_anon']);
        $this->assertSame(2180 * 1024, $metrics['rss_file']);
        $this->assertSame(0, $metrics['swap']);
        $this->assertSame(1, $metrics['threads']);
        $this->assertSame(9304 * 1024, $metrics['vm_size']);
        $this->assertNull($metrics['data']);
    }

    public function testParseStatusTextWithEmptyInputReturnsNulls(): void
    {
        $metrics = MemoryProfiler::parseStatusText('');

        $this->assertArrayHasKey('rss', $metrics);
        $this->assertNull($metrics['rss']);
        $this->assertNull($metrics['peak_rss']);
    }

    public function testSnapshotHasPhpAndOsSections(): void
    {
        $snapshot = MemoryProfiler::snapshot();

        $this->assertArrayHasKey('timestamp', $snapshot);
        $this->assertArrayHasKey('used', $snapshot['php']);
        $this->assertArrayHasKey('allocated', $snapshot['php']);
        $this->assertArrayHasKey('peak_allocated', $snapshot['php']);
        $this->assertArrayHasKey('limit', $snapshot['php']);
        $this->assertArrayHasKey('rss', $snapshot['os']);
        $this->assertArrayHasKey('peak_rss', $snapshot['os']);
        $this->assertGreaterThan(0, $snapshot['php']['used']);
        $this->assertGreaterThanOrEqual($snapshot['php']['used'], $snapshot['php']['peak']);
    }

    public function testIsCodePath(): void
    {
        $this->assertTrue(MemoryProfiler::isCodePath('lib/core/Bootstrap.php'));
        $this->assertTrue(MemoryProfiler::isCodePath('admin/index.php'));
        $this->assertTrue(MemoryProfiler::isCodePath('api/index.php'));
        $this->assertTrue(MemoryProfiler::isCodePath('install/index.php'));
        $this->assertTrue(MemoryProfiler::isCodePath('public/themes/blog/home.php'));
        $this->assertTrue(MemoryProfiler::isCodePath('index.php'));
        $this->assertFalse(MemoryProfiler::isCodePath('bin/memory-profile.php'));
        $this->assertFalse(MemoryProfiler::isCodePath('public/files/pictures/a.jpg'));
        $this->assertFalse(MemoryProfiler::isCodePath('/var/www/outside.php'));
        $this->assertFalse(MemoryProfiler::isCodePath(''));
    }

    public function testRelativize(): void
    {
        $root = '/var/www/app';

        $this->assertSame('lib/core/App.php', MemoryProfiler::relativize('/var/www/app/lib/core/App.php', $root));
        $this->assertSame('/usr/share/php/Foo.php', MemoryProfiler::relativize('/usr/share/php/Foo.php', $root));
        $this->assertSame('lib/core/App.php', MemoryProfiler::relativize('/var/www/app/lib/core/App.php', $root . '/'));
    }

    public function testTopByBytes(): void
    {
        $items = array('a' => 10, 'b' => 30, 'c' => 20);

        $top = MemoryProfiler::topByBytes($items, 2);

        $this->assertSame(array('b' => 30, 'c' => 20), $top);
        $this->assertCount(3, MemoryProfiler::topByBytes($items, 0));
    }

    public function testSummarizeAreasOrdersKnownAreasFirst(): void
    {
        $summary = MemoryProfiler::summarizeAreas(
            array(
                'lib/dao/PostDao.php' => 100,
                'lib/core/App.php' => 200,
                'admin/index.php' => 50,
            )
        );

        $keys = array_keys($summary);

        $this->assertSame('lib/core', $keys[0]);
        $this->assertSame('lib/dao', $keys[1]);
        $this->assertSame('admin', $keys[2]);
        $this->assertSame(array('bytes' => 200, 'files' => 1), $summary['lib/core']);
    }

    public function testScanInventoryOnTemporaryTree(): void
    {
        $root = sys_get_temp_dir() . '/scriptlog-memory-inventory-' . uniqid('', true);

        mkdir($root . '/lib/core', 0777, true);
        mkdir($root . '/lib/vendor', 0777, true);
        mkdir($root . '/public/themes/blog', 0777, true);

        file_put_contents($root . '/lib/core/App.php', str_repeat('a', 100));
        file_put_contents($root . '/lib/vendor/Vendor.php', str_repeat('b', 50));
        file_put_contents($root . '/public/themes/blog/home.php', str_repeat('c', 25));
        file_put_contents($root . '/public/themes/blog/style.css', str_repeat('d', 10));

        try {
            $inventory = MemoryProfiler::scanInventory($root, array('lib/vendor'));

            $this->assertSame(2, $inventory['total_files']);
            $this->assertSame(125, $inventory['total_bytes']);
            $this->assertArrayHasKey('lib/core', $inventory['by_area']);
            $this->assertArrayNotHasKey('lib/vendor', $inventory['by_area']);
            $this->assertSame(25, $inventory['by_area']['public/themes/blog']);
        } finally {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $file) {
                if ($file->isDir()) {
                    rmdir($file->getPathname());
                } else {
                    unlink($file->getPathname());
                }
            }

            rmdir($root);
        }
    }

    public function testScanInventoryHandlesMissingRoot(): void
    {
        $inventory = MemoryProfiler::scanInventory('/nonexistent/path/' . uniqid('', true));

        $this->assertSame(0, $inventory['total_files']);
        $this->assertSame(0, $inventory['total_bytes']);
        $this->assertSame(array(), $inventory['by_area']);
    }

    public function testOpcacheScriptsShape(): void
    {
        $scripts = MemoryProfiler::opcacheScripts();

        foreach ($scripts as $path => $info) {
            $this->assertIsString($path);
            $this->assertArrayHasKey('memory', $info);
            $this->assertArrayHasKey('hits', $info);
            $this->assertGreaterThanOrEqual(0, $info['memory']);
        }

        $this->assertTrue(true);
    }

    public function testLoadedFilesIncludesThisTestFile(): void
    {
        $files = MemoryProfiler::loadedFiles(dirname(__DIR__, 2));

        $this->assertArrayHasKey('tests/unit/MemoryProfilerTest.php', $files);
    }
}
