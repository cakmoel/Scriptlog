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
 * Restores a database SQL dump.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class RestoreCommand extends AbstractCommand
{
    /** @var DbDumpGateway */
    private $gateway;

    /** @var string */
    private $allowedDir;

    /**
     * @param DbDumpGateway $gateway Dump gateway
     * @param string $allowedDir Optional allowed base directory (empty allows any readable path)
     */
    public function __construct(DbDumpGateway $gateway, string $allowedDir = '')
    {
        $this->gateway = $gateway;
        $this->allowedDir = $allowedDir;
    }

    public function description(): string
    {
        return 'Restore the database from a SQL or gzipped SQL file';
    }

    public function usage(): string
    {
        return 'db:restore <file.sql|file.gz> [--dry-run] [--force] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $file = $input->argument(0);
        if ($file === null || $file === '') {
            throw new UsageException('A SQL file path is required.');
        }
        $file = $this->validateFile($file);
        $dryRun = $input->hasOption('dry-run') || !$input->hasOption('force');

        if ($dryRun) {
            if ($input->wantsJson()) {
                $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'db:restore', 'data' => array('dry_run' => true, 'file' => $file, 'driver' => $this->gateway->describe()), 'errors' => array()));
                return ExitCode::SUCCESS;
            }
            $output->line('Dry run: would restore database from ' . $file);
            $output->line('No changes were made. Re-run with --force to apply.');
            return ExitCode::SUCCESS;
        }

        $result = $this->gateway->restore($file);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'db:restore', 'data' => array('dry_run' => false, 'file' => $result['file'], 'driver' => $result['driver']), 'errors' => array()));
            return ExitCode::SUCCESS;
        }
        $output->success('Database restored from ' . $result['file'] . '.');
        return ExitCode::SUCCESS;
    }

    /**
     * @param string $file Path
     * @return string
     */
    private function validateFile(string $file): string
    {
        if (strpos($file, "\0") !== false) {
            throw new UsageException('Invalid file path.');
        }
        $real = realpath($file);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new UsageException('SQL file not found or not readable: ' . $file);
        }
        if ($this->allowedDir !== '') {
            $base = realpath($this->allowedDir);
            if ($base !== false && strpos($real, $base . DIRECTORY_SEPARATOR) !== 0 && $real !== $base) {
                throw new UsageException('Restore file must be inside the allowed directory.');
            }
        }
        $ext = strtolower((string) pathinfo($real, PATHINFO_EXTENSION));
        if (!in_array($ext, array('sql', 'gz'), true)) {
            throw new UsageException('Restore file must be a .sql or .gz file.');
        }
        return $real;
    }
}
