<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for bin/coverage-budget.php.
 *
 * The script is a CLI entry point that exits, so each case runs it in a
 * subprocess against a generated Clover fixture and asserts the exit code and
 * output contract.
 *
 * @category Tests
 * @coversNothing
 */
class CoverageBudgetTest extends TestCase
{
    /**
     * Temporary directory holding the fixtures.
     *
     * @var string
     */
    private $workDir;

    /**
     * Create a clean fixture directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'coverage-budget-' . uniqid('', true);
        mkdir($this->workDir, 0777, true);
    }

    /**
     * Remove the fixture directory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ((array) glob($this->workDir . DIRECTORY_SEPARATOR . '*') as $file) {
            unlink($file);
        }

        if (is_dir($this->workDir)) {
            rmdir($this->workDir);
        }
    }

    /**
     * Write a Clover fixture.
     *
     * @param array $files File path => array(covered, total)
     * @return string Fixture path
     */
    private function clover(array $files): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><coverage><project>';

        $covered = 0;
        $total = 0;
        $entries = '';

        foreach ($files as $name => $lines) {
            $covered += $lines[0];
            $total += $lines[1];
            $entries .= sprintf(
                '<file name="%s"><metrics statements="%d" coveredstatements="%d"/></file>',
                htmlspecialchars($name, ENT_XML1),
                $lines[1],
                $lines[0]
            );
        }

        $xml .= sprintf('<metrics statements="%d" coveredstatements="%d"/>', $total, $covered);
        $xml .= $entries . '</project></coverage>';

        $path = $this->workDir . DIRECTORY_SEPARATOR . 'clover-' . uniqid('', true) . '.xml';
        file_put_contents($path, $xml);

        return $path;
    }

    /**
     * Run the budget script.
     *
     * @param array $arguments CLI arguments
     * @return array{code:int,output:string}
     */
    private function runScript(array $arguments): array
    {
        $command = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(__DIR__ . '/../../bin/coverage-budget.php')
            . ' ' . implode(' ', array_map('escapeshellarg', $arguments))
            . ' 2>&1';

        exec($command, $output, $code);

        return array('code' => $code, 'output' => implode("\n", $output));
    }

    /**
     * A report at the threshold exits zero.
     *
     * @return void
     */
    public function testPassingReportExitsZero(): void
    {
        $result = $this->runScript(array($this->clover(array('/app/lib/core/Example.php' => array(10, 10)))));

        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('Result: PASS', $result['output']);
        $this->assertStringContainsString('100.00%', $result['output']);
    }

    /**
     * A report below the threshold exits one and reports the gap.
     *
     * @return void
     */
    public function testFailingReportExitsOne(): void
    {
        $result = $this->runScript(array($this->clover(array('/app/lib/core/Example.php' => array(5, 10)))));

        $this->assertSame(1, $result['code']);
        $this->assertStringContainsString('Result: FAIL', $result['output']);
        $this->assertStringContainsString('4 more covered lines', $result['output']);
    }

    /**
     * A missing report exits two with a message.
     *
     * @return void
     */
    public function testMissingReportExitsTwo(): void
    {
        $result = $this->runScript(array($this->workDir . '/missing.xml'));

        $this->assertSame(2, $result['code']);
        $this->assertStringContainsString('Coverage report not found', $result['output']);
    }

    /**
     * The JSON output exposes the computed budget fields.
     *
     * @return void
     */
    public function testJsonOutput(): void
    {
        $result = $this->runScript(array(
            $this->clover(array('/app/lib/core/Example.php' => array(5, 10))),
            '--json',
        ));

        $this->assertSame(1, $result['code']);

        $report = json_decode($result['output'], true);

        $this->assertIsArray($report);
        $this->assertSame(5, $report['covered']);
        $this->assertSame(10, $report['total']);
        $this->assertEqualsWithDelta(50.0, $report['percent'], 0.0001);
        $this->assertSame(9, $report['target_lines']);
        $this->assertSame(4, $report['gap']);
        $this->assertFalse($report['passed']);
    }

    /**
     * Third-party files are removed from the scope.
     *
     * @return void
     */
    public function testThirdPartyFilesAreExcluded(): void
    {
        $result = $this->runScript(array($this->clover(array(
            '/app/lib/core/Util.php' => array(0, 1000),
            '/app/lib/utility/htmlawed.php' => array(0, 1000),
            '/app/lib/core/FirstParty.php' => array(10, 10),
        ))));

        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('scope:   10 first-party lines', $result['output']);
        $this->assertStringContainsString('third-party excluded', $result['output']);
    }
}
