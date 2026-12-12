<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Output;

/**
 * Tests for the CLI presenter using in-memory streams.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class OutputTest extends TestCase
{
    /**
     * @return void
     */
    public function testStatusMessagesCarryPlainTextPrefixes(): void
    {
        list($out, $err, $output) = $this->makeOutput();
        $output->success('done');
        $output->warning('careful');
        $output->error('failed');
        rewind($out);
        rewind($err);

        $errorOutput = stream_get_contents($err);

        $this->assertStringContainsString('OK    done', stream_get_contents($out));
        $this->assertStringContainsString('WARN  careful', $errorOutput);
        $this->assertStringContainsString('ERROR failed', $errorOutput);
    }

    /**
     * @return void
     */
    public function testJsonIsValidAndUsesStdout(): void
    {
        list($out, $err, $output) = $this->makeOutput();
        $output->json(array('schema' => 'scriptlog-cli/1', 'data' => array(1, 2)));
        rewind($out);
        rewind($err);

        $decoded = json_decode(stream_get_contents($out), true);
        $this->assertSame('scriptlog-cli/1', $decoded['schema']);
        $this->assertSame(array(1, 2), $decoded['data']);
        $this->assertSame('', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testQuietModeSuppressesDataOutput(): void
    {
        list($out, $err, $output) = $this->makeOutput(0);
        $output->success('hidden');
        $output->error('visible');
        rewind($out);
        rewind($err);

        $this->assertSame('', stream_get_contents($out));
        $this->assertStringContainsString('ERROR visible', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testJsonErrorUsesStructuredErrors(): void
    {
        list($out, $err, $output) = $this->makeOutput();
        $output->jsonError('post:list', 'usage', 'bad limit');
        rewind($out);
        rewind($err);

        $decoded = json_decode(stream_get_contents($out), true);

        $this->assertSame('usage', $decoded['errors'][0]['type']);
        $this->assertSame('bad limit', $decoded['errors'][0]['message']);
        $this->assertSame('', stream_get_contents($err));
    }

    /**
     * @return void
     */
    public function testTableHonoursConfiguredWidth(): void
    {
        list($out, $err, $output) = $this->makeOutput(1, 40);
        $output->table(
            array('Identifier', 'Description'),
            array(array('1234567890', str_repeat('long description ', 10)))
        );
        rewind($out);

        foreach (explode(PHP_EOL, trim(stream_get_contents($out))) as $line) {
            $this->assertLessThanOrEqual(40, mb_strwidth($line, 'UTF-8'));
        }
    }

    /**
     * @param int $verbosity Verbosity level
     * @param int $width Table width
     * @return array{0:resource,1:resource,2:Output}
     */
    private function makeOutput(int $verbosity = 1, int $width = 0): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');

        return array($out, $err, new Output($out, $err, false, $verbosity, $width));
    }
}
