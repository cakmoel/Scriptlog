<?php
/**
 * MemoryProfileCliTest
 *
 * Black-box contract tests for `bin/memory-profile.php`. The script is a CLI
 * program that measures the real application, so it is exercised as a child
 * process exactly like a user would run it:
 *
 * 1. `--help` and unknown-option handling (usage, exit codes).
 * 2. The missing-configuration guard.
 * 3. Real route measurements (`--json`, `--markdown`) when this installation
 *    has a `config.php`; the assertions stay structural so they do not depend
 *    on transient numbers.
 * 4. `--web` failure reporting when no HTTP server is reachable.
 *
 * @category Test
 * @license  MIT
 * @version  1.0.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Class MemoryProfileCliTest
 */
class MemoryProfileCliTest extends TestCase
{
    /**
     * Application root.
     *
     * @var string
     */
    private $root = '';

    /**
     * Temporary directory created for a test, removed on tearDown.
     *
     * @var string
     */
    private $tempDir = '';

    /**
     * Creates an isolated temporary directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
        $this->tempDir = sys_get_temp_dir() . '/mp_cli_' . uniqid('', true);

        if (!is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0775, true);
        }

        parent::setUp();
    }

    /**
     * Removes the temporary directory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    /**
     * `--help` exits 0 and documents every supported option.
     *
     * @return void
     */
    public function testHelpExitsZeroAndDocumentsEveryOption()
    {
        $result = $this->runCli(array($this->root . '/bin/memory-profile.php', '--help'), $this->root);

        $this->assertSame(0, $result['exit'], 'Help must exit with 0');
        $this->assertStringContainsString('Usage:', $result['stdout']);

        $options = array(
            '--route=/path',
            '--routes=/a,/b',
            '--all-routes',
            '--trace',
            '--spx',
            '--spx-full',
            '--web',
            '--web-url=URL',
            '--web-timeout=SECONDS',
            '--spx-key=KEY',
            '--spx-data-dir=DIR',
            '--json',
            '--markdown',
            '--out=DIR',
            '--top=N',
            '--include-vendor',
            '--compile-all',
            '--help',
        );

        foreach ($options as $option) {
            $this->assertStringContainsString($option, $result['stdout'], 'Help must document ' . $option);
        }
    }

    /**
     * An unknown option is a usage error: exit 2, message and help.
     *
     * @return void
     */
    public function testUnknownOptionExitsTwoAndShowsHelp()
    {
        $result = $this->runCli(
            array($this->root . '/bin/memory-profile.php', '--definitely-not-an-option'),
            $this->root
        );

        $this->assertSame(2, $result['exit'], 'Unknown option must exit with 2');
        $this->assertStringContainsString('Unknown option: --definitely-not-an-option', $result['stderr']);
        $this->assertStringContainsString('Usage:', $result['stdout'], 'Help is printed after a usage error');
    }

    /**
     * Help works anywhere, while a real run requires config.php.
     *
     * @return void
     */
    public function testHelpWorksWithoutConfigAndMeasurementRequiresIt()
    {
        $sandboxBin = $this->tempDir . '/bin';

        if (!is_dir($sandboxBin)) {
            mkdir($sandboxBin, 0775, true);
        }

        $script = $sandboxBin . '/memory-profile.php';
        $this->assertTrue(copy($this->root . '/bin/memory-profile.php', $script));

        $help = $this->runCli(array($script, '--help'), $this->tempDir);
        $this->assertSame(0, $help['exit'], 'Help must not require config.php');
        $this->assertStringContainsString('Usage:', $help['stdout']);

        $run = $this->runCli(array($script), $this->tempDir);
        $this->assertSame(1, $run['exit'], 'A run without config.php must exit with 1');
        $this->assertStringContainsString('config.php is missing', $run['stderr']);
    }

    /**
     * A real JSON measurement of two selected routes.
     *
     * Uses both option forms (`--route VALUE` and `--routes=VALUE`) and checks
     * the report contract, the written artifacts and JSON precedence over
     * `--markdown`.
     *
     * @return void
     */
    public function testJsonReportMeasuresSelectedRoutes()
    {
        $this->skipWithoutConfiguration();

        $out = $this->tempDir . '/json-out';
        $result = $this->runCli(
            array(
                $this->root . '/bin/memory-profile.php',
                '--route', '/blog',
                '--routes=/?privacy',
                '--json',
                '--markdown',
                '--out=' . $out,
            ),
            $this->root
        );

        $this->assertSame(0, $result['exit'], 'Measurement must exit with 0: ' . $result['stderr']);
        $this->assertStringContainsString('Artifacts:', $result['stderr']);

        $report = json_decode($result['stdout'], true);
        $this->assertIsArray($report, '--json must print a JSON report (and win over --markdown)');
        $this->assertArrayHasKey('generated_at', $report);
        $this->assertSame('cli', $report['environment']['sapi']);
        $this->assertSame('/blog', $report['first_route']);
        $this->assertCount(2, $report['routes']);

        $expectedRoutes = array('/blog', '/?privacy');

        foreach ($report['routes'] as $index => $row) {
            $this->assertSame($expectedRoutes[$index], $row['route']);
            $this->assertIsArray($row['idle']);
            $this->assertGreaterThan(0, $row['idle']['php']['allocated'], 'Idle heap must be positive');
            $this->assertIsArray($row['bootstrap'], 'Bootstrap snapshot must be recorded');
            $this->assertIsArray($row['dispatch'], 'Dispatch snapshot must be recorded');
            $this->assertGreaterThan(0, $row['loaded_count'], 'The request must load application files');
            $this->assertIsArray($row['compiled_by_area']);
            $this->assertIsArray($row['errors']);
        }

        $this->assertFileExists($out . '/memory-latest.json');
        $this->assertFileExists($out . '/memory-latest.md');
        $this->assertFileExists($out . '/route-blog.json');
        $this->assertFileExists($out . '/route-privacy.json');

        $saved = json_decode((string) file_get_contents($out . '/memory-latest.json'), true);
        $this->assertIsArray($saved, 'memory-latest.json must be valid JSON');
        $this->assertSame($report['generated_at'], $saved['generated_at']);
    }

    /**
     * A real Markdown report.
     *
     * @return void
     */
    public function testMarkdownReportRendersSections()
    {
        $this->skipWithoutConfiguration();

        $out = $this->tempDir . '/md-out';
        $result = $this->runCli(
            array(
                $this->root . '/bin/memory-profile.php',
                '--route=/',
                '--markdown',
                '--out=' . $out,
            ),
            $this->root
        );

        $this->assertSame(0, $result['exit'], 'Measurement must exit with 0: ' . $result['stderr']);
        $this->assertStringStartsWith('# Scriptlog Memory Profile', $result['stdout']);
        $this->assertStringContainsString('## Request footprint', $result['stdout']);
        $this->assertStringContainsString('## Static source footprint', $result['stdout']);
        $this->assertFileExists($out . '/memory-latest.md');
    }

    /**
     * `--web` against a closed port records failures instead of crashing.
     *
     * @return void
     */
    public function testWebModeRecordsFailuresWhenServerIsUnreachable()
    {
        $this->skipWithoutConfiguration();

        $port = $this->findClosedPort();
        $url = 'http://127.0.0.1:' . $port;
        $out = $this->tempDir . '/web-out';
        $spxDir = $this->tempDir . '/spx-data';

        if (!is_dir($spxDir)) {
            mkdir($spxDir, 0775, true);
        }

        $result = $this->runCli(
            array(
                $this->root . '/bin/memory-profile.php',
                '--web',
                '--web-url=' . $url,
                '--route=/',
                '--web-timeout=5',
                '--spx-data-dir=' . $spxDir,
                '--out=' . $out,
            ),
            $this->root
        );

        $this->assertSame(1, $result['exit'], 'Unreachable server must be reported as a failure');
        $this->assertStringContainsString('Scriptlog SPX web profile', $result['stdout']);
        $this->assertStringContainsString('Web UI: ' . $url . '/?SPX_KEY=dev&SPX_UI_URI=/', $result['stdout']);
        $this->assertFileExists($out . '/web-spx-latest.json');
        $this->assertFileExists($out . '/web-spx-latest.md');

        $report = json_decode((string) file_get_contents($out . '/web-spx-latest.json'), true);
        $this->assertIsArray($report);
        $this->assertSame($url, $report['base_url']);
        $this->assertCount(1, $report['routes']);
        $this->assertSame('/', $report['routes'][0]['route']);
        $this->assertSame($url . '/', $report['routes'][0]['url']);
        $this->assertSame(0, $report['routes'][0]['http_code']);
        $this->assertSame(array(), $report['routes'][0]['reports']);
    }

    /**
     * Skips a test when this checkout has no configured installation.
     *
     * @return void
     */
    private function skipWithoutConfiguration(): void
    {
        if (!is_file($this->root . '/config.php')) {
            $this->markTestSkipped('config.php is not available; CLI measurement tests need a configured installation.');
        }
    }

    /**
     * Reserves an ephemeral port and releases it, returning the closed port.
     *
     * @return int Port number with nothing listening.
     */
    private function findClosedPort(): int
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

        if ($socket === false) {
            $this->fail('Unable to reserve a local port: ' . $errstr);
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $parts = explode(':', $name);

        return (int) end($parts);
    }

    /**
     * Runs the CLI in a child process and captures separated streams.
     *
     * Xdebug is forced off for the child so the measurements are not skewed
     * by the coverage mode PHPUnit runs under.
     *
     * @param array<int,string> $command Command and arguments.
     * @param string            $cwd     Working directory.
     * @param int               $timeout Maximum seconds before the child is killed.
     * @return array{exit:int,stdout:string,stderr:string} Captured result.
     */
    private function runCli(array $command, string $cwd, int $timeout = 240): array
    {
        $command = array_merge(array(PHP_BINARY), $command);
        $descriptors = array(
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('pipe', 'w'),
        );

        $previousXdebugMode = getenv('XDEBUG_MODE');
        putenv('XDEBUG_MODE=off');
        $capturedExit = null;
        $closeExit = -1;

        try {
            $process = proc_open($command, $descriptors, $pipes, $cwd);

            if (!is_resource($process)) {
                $this->fail('Unable to start: ' . implode(' ', $command));
            }

            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            $stdout = '';
            $stderr = '';
            $deadline = microtime(true) + $timeout;

            while (true) {
                $read = array();

                if (!feof($pipes[1])) {
                    $read[] = $pipes[1];
                }

                if (!feof($pipes[2])) {
                    $read[] = $pipes[2];
                }

                if ($read === array()) {
                    break;
                }

                $remaining = $deadline - microtime(true);

                if ($remaining <= 0) {
                    proc_terminate($process, 9);
                    $this->fail('CLI timed out after ' . $timeout . 's: ' . implode(' ', $command));
                }

                $seconds = (int) floor($remaining);
                $microseconds = (int) (($remaining - $seconds) * 1000000);
                $write = null;
                $except = null;
                $ready = @stream_select($read, $write, $except, $seconds, $microseconds);

                if ($ready === false) {
                    break;
                }

                foreach ($read as $stream) {
                    $chunk = (string) stream_get_contents($stream);

                    if ($stream === $pipes[1]) {
                        $stdout .= $chunk;
                    } else {
                        $stderr .= $chunk;
                    }
                }

                $status = proc_get_status($process);

                if (!$status['running']) {
                    $capturedExit = (int) $status['exitcode'];
                    $stdout .= (string) stream_get_contents($pipes[1]);
                    $stderr .= (string) stream_get_contents($pipes[2]);
                    break;
                }
            }

            fclose($pipes[1]);
            fclose($pipes[2]);
            $closeExit = proc_close($process);
        } finally {
            if ($previousXdebugMode === false) {
                putenv('XDEBUG_MODE');
            } else {
                putenv('XDEBUG_MODE=' . $previousXdebugMode);
            }
        }

        $exit = ($capturedExit !== null && $capturedExit >= 0) ? $capturedExit : $closeExit;

        return array('exit' => (int) $exit, 'stdout' => $stdout, 'stderr' => $stderr);
    }

    /**
     * Recursively removes a directory.
     *
     * @param string $directory Directory to remove.
     * @return void
     */
    private function removeDirectory(string $directory): void
    {
        if ($directory === '' || !is_dir($directory)) {
            return;
        }

        $items = scandir($directory);

        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;

            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
