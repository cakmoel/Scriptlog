<?php

namespace Scriptlog\Console\Command\Db;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\DbDumpGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Backs up the database using a pure-PDO driver by default.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class BackupCommand extends AbstractCommand
{
    /** @var DbDumpGateway */
    private $gateway;

    /** @var string */
    private $defaultDir;

    /**
     * @param DbDumpGateway $gateway Dump gateway
     * @param string $defaultDir Default output directory
     */
    public function __construct(DbDumpGateway $gateway, string $defaultDir)
    {
        $this->gateway = $gateway;
        $this->defaultDir = $defaultDir;
    }

    public function description(): string
    {
        return 'Backup the database to a SQL file';
    }

    public function usage(): string
    {
        return 'db:backup [--output=PATH] [--gzip] [--dry-run] [--force] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $gzip = $input->hasOption('gzip');
        $outputPath = $input->option('output');
        $usingDefault = $outputPath === null || $outputPath === '';
        if ($usingDefault) {
            $extension = $gzip ? '.sql.gz' : '.sql';
            $outputPath = rtrim($this->defaultDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
                . 'scriptlog-backup-' . gmdate('Ymd-His') . $extension;
        }
        $outputPath = $this->safePath($outputPath);
        if (strtolower((string) pathinfo($outputPath, PATHINFO_EXTENSION)) === 'gz') {
            $gzip = true;
        }
        $dryRun = $input->hasOption('dry-run') || !$input->hasOption('force');

        if ($dryRun) {
            if ($input->wantsJson()) {
                $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'db:backup', 'data' => array('dry_run' => true, 'output' => $outputPath, 'gzip' => $gzip, 'driver' => $this->gateway->describe()), 'errors' => array()));
                return ExitCode::SUCCESS;
            }
            $output->line('Dry run: would write database backup to ' . $outputPath);
            $output->line('No files were written. Re-run with --force to apply.');
            return ExitCode::SUCCESS;
        }

        if ($usingDefault && !is_dir($this->defaultDir)) {
            @mkdir($this->defaultDir, 0700, true);
        }

        $result = $this->gateway->dump($outputPath, $gzip);
        @chmod($outputPath, 0600);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'db:backup', 'data' => array('dry_run' => false, 'output' => $result['output'], 'tables' => $result['tables'], 'driver' => $result['driver']), 'errors' => array()));
            return ExitCode::SUCCESS;
        }
        $output->success('Backup written to ' . $result['output'] . ' (' . $result['tables'] . ' tables).');
        return ExitCode::SUCCESS;
    }

    /**
     * @param string $path Path
     * @return string
     */
    private function safePath(string $path): string
    {
        if (strpos($path, "\0") !== false) {
            throw new UsageException('Invalid output path.');
        }
        return $path;
    }
}
