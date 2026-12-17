<?php

namespace Scriptlog\Console\Command;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\ExportGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Exports content to a supported format.
 *
 * @psalm-api
 */
final class ExportCommand extends AbstractCommand
{
    /** @var ExportGateway */
    private $gateway;

    /** @var string */
    private $defaultDir;

    public function __construct(ExportGateway $gateway, string $defaultDir)
    {
        $this->gateway = $gateway;
        $this->defaultDir = $defaultDir;
    }

    public function description(): string
    {
        return 'Export content to WordPress, Ghost, Blogspot or Scriptlog format';
    }

    public function usage(): string
    {
        return 'export [--format=scriptlog] [--output=PATH] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $formatOpt = $input->option('format');
        $format = strtolower($formatOpt !== null ? $formatOpt : 'scriptlog');
        if (in_array($format, array('text', 'plain', 'json'), true)) {
            $format = 'scriptlog';
        }
        $allowed = array('wordpress', 'ghost', 'blogspot', 'scriptlog');
        if (!in_array($format, $allowed, true)) {
            throw new UsageException('Unsupported export format: ' . $format);
        }

        $outputPath = $input->option('output');
        $usingDefault = $outputPath === null || $outputPath === '';
        if ($usingDefault) {
            $ext = $format === 'wordpress' ? 'xml' : 'json';
            $outputPath = rtrim($this->defaultDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'scriptlog-export-' . $format . '-' . gmdate('Ymd-His') . '.' . $ext;
        }
        if ($usingDefault && !is_dir($this->defaultDir)) {
            @mkdir($this->defaultDir, 0700, true);
        }
        $outputPath = $this->safePath($outputPath);

        $payload = $this->gateway->export($format);
        $written = file_put_contents($outputPath, $payload, LOCK_EX);
        if ($written === false) {
            throw new \RuntimeException('Failed to write export file: ' . $outputPath);
        }

        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'export', 'data' => array('format' => $format, 'output' => $outputPath, 'bytes' => strlen($payload)), 'errors' => array()));
            return ExitCode::SUCCESS;
        }
        $output->success('Export written to ' . $outputPath . '.');
        return ExitCode::SUCCESS;
    }

    private function safePath(string $path): string
    {
        if (strpos($path, "\0") !== false) {
            throw new UsageException('Invalid output path.');
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new UsageException('Output directory does not exist: ' . $dir);
        }
        return $path;
    }
}
