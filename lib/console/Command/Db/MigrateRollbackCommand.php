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
 * Rolls back schema migrations.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class MigrateRollbackCommand extends AbstractCommand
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
        return 'Roll back schema migrations';
    }

    public function usage(): string
    {
        return 'db:migrate:rollback [--step=N] [--dry-run] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $step = $this->parseStep($input->option('step'));
        $dryRun = $input->hasOption('dry-run');

        $result = $this->service->rollback($step, $dryRun);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'db:migrate:rollback',
                'data' => $result,
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        if ($dryRun) {
            $output->line('Dry run: rollback plan');
            foreach ($result['planned'] as $item) {
                $mark = $item['reversible'] ? 'reversible' : 'non-reversible';
                $output->line('  - ' . $item['migration'] . ' (' . $mark . ')');
            }
            if ($result['planned'] === array()) {
                $output->line('  (none)');
            }
            return ExitCode::SUCCESS;
        }

        foreach ($result['rolled_back'] as $name) {
            $output->success('Rolled back: ' . $name);
        }
        foreach ($result['skipped'] as $name) {
            $output->warning('Skipped (non-reversible): ' . $name);
        }
        if ($result['rolled_back'] === array() && $result['skipped'] === array()) {
            $output->line('No migrations to roll back.');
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
