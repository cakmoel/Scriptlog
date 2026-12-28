<?php

namespace Scriptlog\Console\Command;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\ImportGateway;
use Scriptlog\Console\Exception\ConsoleException;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Imports content from a supported source file.
 *
 * @psalm-api
 */
final class ImportCommand extends AbstractCommand
{
    /** @var ImportGateway */
    private $gateway;

    public function __construct(ImportGateway $gateway)
    {
        $this->gateway = $gateway;
    }

    public function description(): string
    {
        return 'Import content from WordPress, Ghost, Blogspot or Scriptlog';
    }

    public function usage(): string
    {
        return 'import <file> --source=wordpress|ghost|blogspot|scriptlog [--dry-run] [--force] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $file = $input->argument(0);
        $sourceOpt = $input->option('source');
        $source = strtolower($sourceOpt !== null ? $sourceOpt : '');
        if ($file === null || $file === '' || $source === '') {
            throw new UsageException('A file path and --source are required.');
        }
        $allowedSources = array('wordpress', 'ghost', 'blogspot', 'scriptlog');
        if (!in_array($source, $allowedSources, true)) {
            throw new UsageException('Unsupported import source: ' . $source . '. Use: ' . implode(', ', $allowedSources));
        }
        $real = $this->validateFile($file);
        $content = file_get_contents($real);
        if (!is_string($content)) {
            throw new UsageException('Could not read import file: ' . $file);
        }
        $dryRun = $input->hasOption('dry-run') || !$input->hasOption('force');

        if ($dryRun) {
            $preview = $this->gateway->preview($content, $source);
            if (!isset($preview['success']) || $preview['success'] !== true) {
                throw new ConsoleException('Import preview failed: ' . (isset($preview['error']) ? (string) $preview['error'] : 'unknown error'));
            }
            if ($input->wantsJson()) {
                $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'import', 'data' => array('dry_run' => true, 'file' => $real, 'source' => $source, 'preview' => $preview), 'errors' => array()));
                return ExitCode::SUCCESS;
            }
            $output->line('Dry run: would import from ' . $real . ' (source: ' . $source . ').');
            $output->line('Preview: ' . json_encode($preview, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $output->line('No data was imported. Re-run with --force to apply.');
            return ExitCode::SUCCESS;
        }

        $result = $this->gateway->import($content, $source);
        if (!isset($result['success']) || $result['success'] !== true) {
            throw new ConsoleException('Import failed: ' . (isset($result['error']) ? (string) $result['error'] : 'unknown error'));
        }
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'import', 'data' => array('dry_run' => false, 'file' => $real, 'source' => $source, 'result' => $result), 'errors' => array()));
            return ExitCode::SUCCESS;
        }
        $output->success('Import completed from ' . $real . '.');
        return ExitCode::SUCCESS;
    }

    private function validateFile(string $file): string
    {
        if (strpos($file, "\0") !== false) {
            throw new UsageException('Invalid file path.');
        }
        $real = realpath($file);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new UsageException('Import file not found or not readable: ' . $file);
        }
        $ext = strtolower((string) pathinfo($real, PATHINFO_EXTENSION));
        if (!in_array($ext, array('xml', 'json', 'wxr'), true)) {
            throw new UsageException('Import file must be .xml, .json, or .wxr.');
        }
        return $real;
    }
}
