<?php

defined('SCRIPTLOG') || define('SCRIPTLOG', true);

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\XdebugMemoryTrace;

/**
 * Unit tests for {@see XdebugMemoryTrace}.
 *
 * @category Test
 * @package  Scriptlog\Tests
 * @author   M.Noermoehammad
 * @license  MIT
 */
class XdebugMemoryTraceTest extends TestCase
{
    /**
     * Builds a minimal Xdebug trace in format 1.
     *
     * @return string[]
     */
    private function traceLines(): array
    {
        return array(
            'Version: 3.5.3',
            'File format: 4',
            'TRACE START [2026-12-05 14:02:32.968040]',
            "1\t0\t0\t0.000439\t400000\t{main}\t1\t\t/var/www/app/index.php\t0",
            "2\t1\t0\t0.000482\t410000\touter\t1\t\t/var/www/app/index.php\t4",
            "3\t2\t0\t0.000504\t420000\tstr_repeat\t0\t\t/var/www/app/index.php\t3",
            "3\t2\t1\t0.000702\t600000",
            "3\t3\t0\t0.000725\t610000\tinner\t1\t\t/var/www/app/index.php\t3",
            "4\t4\t0\t0.000743\t620000\trequire_once\t1\t/var/www/app/lib/core/Big.php\t/var/www/app/index.php\t2",
            "4\t4\t1\t0.000859\t900000",
            "3\t3\t1\t0.000879\t910000",
            "2\t1\t1\t0.000892\t700000",
            "1\t0\t1\t0.000915\t500000",
            "\t\t\t0.001019\t475592",
            'TRACE END   [2026-12-05 14:02:32.968699]',
        );
    }

    public function testParseLinesAggregatesFunctionsAndFiles(): void
    {
        $result = XdebugMemoryTrace::parseLines($this->traceLines(), '/var/www/app');

        $this->assertTrue($result['traced']);
        $this->assertSame(5, $result['samples']);
        $this->assertSame(4, $result['max_depth']);

        $this->assertArrayHasKey('lib/core/Big.php', $result['files']);
        $this->assertSame(280000, $result['files']['lib/core/Big.php']['peak']);
        $this->assertSame(1, $result['files']['lib/core/Big.php']['calls']);

        $this->assertArrayHasKey('outer', $result['functions']);
        $this->assertArrayHasKey('inner', $result['functions']);
        $this->assertArrayHasKey('require_once', $result['functions']);

        $this->assertSame(500000, $result['functions']['outer']['peak']);
        $this->assertSame(300000, $result['functions']['inner']['peak']);
    }

    public function testParseLinesIgnoresNonTraceInput(): void
    {
        $result = XdebugMemoryTrace::parseLines(array('hello', '', '1 2 3'), '/var/www/app');

        $this->assertFalse($result['traced']);
        $this->assertSame(0, $result['samples']);
        $this->assertSame(array(), $result['files']);
        $this->assertSame(array(), $result['functions']);
    }

    public function testParseFileOnMissingFileReturnsEmptyResult(): void
    {
        $result = XdebugMemoryTrace::parseFile('/nonexistent/trace.xt.gz');

        $this->assertFalse($result['traced']);
        $this->assertSame(array(), $result['files']);
    }

    public function testReadLinesFromPlainFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xt');
        file_put_contents($path, "line one\nline two\n");

        try {
            $lines = iterator_to_array(XdebugMemoryTrace::readLines($path));

            $this->assertSame(array("line one\n", "line two\n"), $lines);
        } finally {
            unlink($path);
        }
    }

    public function testReadLinesFromGzipFile(): void
    {
        if (!function_exists('gzencode')) {
            $this->markTestSkipped('zlib is not available');
        }

        $path = tempnam(sys_get_temp_dir(), 'xtgz') . '.gz';
        file_put_contents($path, gzencode("compressed line\n"));

        try {
            $lines = iterator_to_array(XdebugMemoryTrace::readLines($path));

            $this->assertSame(array("compressed line\n"), $lines);
        } finally {
            unlink($path);
        }
    }

    public function testParseSymbolSourceFindsClassesAndFunctions(): void
    {
        $code = <<<'PHP'
<?php
namespace Scriptlog\Core;

class Foo
{
    public function bar()
    {
        return 1;
    }

    public static function baz()
    {
        return 2;
    }
}

interface Contract
{
    public function run();
}

trait Helper
{
    public function help()
    {
    }
}

function standalone()
{
}
PHP;

        $map = XdebugMemoryTrace::parseSymbolSource($code, 'lib/core/Foo.php');

        $this->assertSame('lib/core/Foo.php', $map['Scriptlog\Core\Foo::bar']);
        $this->assertSame('lib/core/Foo.php', $map['Scriptlog\Core\Foo::baz']);
        $this->assertSame('lib/core/Foo.php', $map['Scriptlog\Core\Contract::run']);
        $this->assertSame('lib/core/Foo.php', $map['Scriptlog\Core\Helper::help']);
        $this->assertSame('lib/core/Foo.php', $map['Scriptlog\Core\standalone']);
    }

    public function testParseSymbolSourceHandlesAnonymousClassesAndClosures(): void
    {
        $code = <<<'PHP'
<?php
$object = new class {
    public function hidden()
    {
    }
};

$closure = function () {
    return 1;
};
PHP;

        $map = XdebugMemoryTrace::parseSymbolSource($code, 'lib/x.php');

        $this->assertSame(array(), $map);
    }

    public function testBuildSymbolMapFromFiles(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sym');
        file_put_contents($path, "<?php\nnamespace Demo;\nclass A { public function b() {} }\n");

        try {
            $map = XdebugMemoryTrace::buildSymbolMap(array($path, '/nonexistent.php'), dirname($path));

            $this->assertArrayHasKey('Demo\A::b', $map);
            $this->assertSame(basename($path), $map['Demo\A::b']);
        } finally {
            unlink($path);
        }
    }

    public function testResolveFunctionFile(): void
    {
        $symbols = array('Demo\A::b' => 'lib/a.php');
        $root = '/var/www/app';

        $this->assertSame('lib/a.php', XdebugMemoryTrace::resolveFunctionFile('Demo\A::b', $symbols, $root));
        $this->assertSame('lib/a.php', XdebugMemoryTrace::resolveFunctionFile('Demo\A->b', $symbols, $root));
        $this->assertSame(
            'lib/core/C.php',
            XdebugMemoryTrace::resolveFunctionFile('{closure:/var/www/app/lib/core/C.php:12-15}', $symbols, $root)
        );
        $this->assertNull(XdebugMemoryTrace::resolveFunctionFile('strlen', $symbols, $root));
        $this->assertNull(XdebugMemoryTrace::resolveFunctionFile('{main}', $symbols, $root));
    }
}
