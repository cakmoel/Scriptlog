<?php

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for bin/setup-git-hooks.php.
 *
 * The script must enable the repository pre-commit hooks by setting
 * `git config core.hooksPath .githooks`, and must skip silently when
 * the repository has no .githooks directory.
 *
 * @coversDefaultClass none
 */
class SetupGitHooksTest extends TestCase
{
    /**
     * Temporary directory for the sandbox repository.
     *
     * @var string
     */
    private $tempDir;

    /**
     * Create a sandbox git repository with the script copied into bin/.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->tempDir = sys_get_temp_dir() . '/scriptlog-hooks-test-' . uniqid();
        mkdir($this->tempDir . '/bin', 0777, true);
        mkdir($this->tempDir . '/.githooks', 0777, true);

        exec('git init ' . escapeshellarg($this->tempDir) . ' 2>/dev/null');
        copy(dirname(__DIR__, 2) . '/bin/setup-git-hooks.php', $this->tempDir . '/bin/setup-git-hooks.php');
    }

    /**
     * Remove the sandbox directory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->tempDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->tempDir);
        }
    }

    /**
     * The script sets core.hooksPath to .githooks when .githooks exists.
     *
     * @return void
     */
    public function testScriptSetsHooksPathWhenGithooksDirExists(): void
    {
        $cwd = getcwd();
        chdir($this->tempDir);

        exec('php ' . escapeshellarg($this->tempDir . '/bin/setup-git-hooks.php'), $output, $exitCode);

        chdir($cwd);

        $this->assertSame(0, $exitCode);

        exec('git -C ' . escapeshellarg($this->tempDir) . ' config core.hooksPath', $configOutput);
        $this->assertSame('.githooks', trim(implode("\n", $configOutput)));
    }

    /**
     * The script skips silently when the repository has no .githooks.
     *
     * @return void
     */
    public function testScriptSkipsSilentlyWithoutGithooksDir(): void
    {
        exec('rmdir ' . escapeshellarg($this->tempDir . '/.githooks'));

        $cwd = getcwd();
        chdir($this->tempDir);

        exec('php ' . escapeshellarg($this->tempDir . '/bin/setup-git-hooks.php'), $output, $exitCode);

        chdir($cwd);

        $this->assertSame(0, $exitCode);

        exec('git -C ' . escapeshellarg($this->tempDir) . ' config core.hooksPath', $configOutput);
        $this->assertSame('', trim(implode("\n", $configOutput)));
    }
}
