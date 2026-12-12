<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Post\ListCommand;
use Scriptlog\Console\Contract\PostReader;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for post:list validation and output modes.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class ListCommandTest extends TestCase
{
    /**
     * @return void
     */
    public function testInvalidLimitReturnsUsageCode(): void
    {
        list($out, $err, $code) = $this->executeCommand(array('scriptlog', 'post:list', '--limit=0'));

        $this->assertSame(2, $code);
        rewind($err);
        $this->assertStringContainsString('--limit', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testInvalidLimitAsJsonStaysOnStdout(): void
    {
        list($out, $err, $code) = $this->executeCommand(array('scriptlog', 'post:list', '--limit=0', '--json'));

        $this->assertSame(2, $code);
        rewind($out);
        rewind($err);
        $decoded = json_decode(stream_get_contents($out), true);

        $this->assertSame('usage', $decoded['errors'][0]['type']);
        $this->assertSame('', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testReadsOnePageThroughThePort(): void
    {
        list($out, $err, $code) = $this->executeCommand(array('scriptlog', 'post:list', '--limit=2'));

        $this->assertSame(0, $code);
        rewind($out);
        $this->assertStringContainsString('First', stream_get_contents($out));
    }

    /**
     * @param array<int, string> $argv Raw argv
     * @return array{0:resource,1:resource,2:int}
     */
    private function executeCommand(array $argv): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new ListCommand($this->reader());
        $code = $command->execute(Input::fromArgv($argv), new Output($out, $err, false, 1));

        return array($out, $err, $code);
    }

    /**
     * @return PostReader
     */
    private function reader(): PostReader
    {
        return new class implements PostReader {
            /**
             * @param int $limit Items per page
             * @param int $page One-based page number
             * @param int|null $author Optional author filter
             * @return array{items:array<int, array{id:int,title:string,status:string,slug:string}>,total:int}
             */
            public function page(int $limit, int $page, ?int $author = null): array
            {
                return array(
                    'items' => array(
                        array('id' => 1, 'title' => 'First', 'status' => 'publish', 'slug' => 'first'),
                    ),
                    'total' => 1,
                );
            }
        };
    }
}
