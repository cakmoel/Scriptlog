<?php

namespace Scriptlog\Console\Command\Db;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\SchemaMigrationService;

/**
 * Applies pending schema migrations.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class MigrateCommand extends AbstractCommand
{
    /** @var SchemaMigrationService */
    private $service;

    /**
     * @param SchemaMigrationService $service Migration service
     */
    public function __construct(SchemaMigrationService $service)
    {
        $this->service = $service;
    }

    public function description(): string
    {
        return 'Run pending schema migrations';
    }

    public function usage(): string
    {
        return 'db:migrate [--step=N] [--dry-run] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $step = $this->parseStep($input->option('step'));
        $dryRun = $input->hasOption('dry-run');

        $result = $this->service->migrate($step, $dryRun);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'db:migrate',
                'data' => $result,
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        if ($dryRun) {
            $output->line('Dry run: pending migrations');
            foreach ($result['planned'] as $item) {
                $tables = !empty($item['tables']) ? ' [' . implode(', ', $item['tables']) . ']' : '';
                $output->line('  - ' . $item['migration'] . ' (' . $item['kind'] . ')' . $tables);
            }
            if ($result['planned'] === array()) {
                $output->line('  (none)');
            }
            return ExitCode::SUCCESS;
        }

        if ($result['applied'] === array()) {
            $output->success('No pending migrations.');
            return ExitCode::SUCCESS;
        }

        foreach ($result['applied'] as $name) {
            $output->success('Applied: ' . $name);
        }
        return ExitCode::SUCCESS;
    }

    /**
     * @param string|null $value Step option value
     * @return int
     */
    private function parseStep(?string $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (!ctype_digit($value) || (int) $value < 0) {
            throw new UsageException('Option --step must be a non-negative integer.');
        }
        return (int) $value;
    }
}
