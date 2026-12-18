<?php

namespace Scriptlog\Console\Command\Db;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\SchemaMigrationService;

/**
 * Shows migration status.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class MigrateStatusCommand extends AbstractCommand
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
        return 'Show schema migration status';
    }

    public function usage(): string
    {
        return 'db:migrate:status [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $rows = $this->service->status();

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'db:migrate:status',
                'data' => array('migrations' => $rows),
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        $table = array();
        foreach ($rows as $row) {
            $table[] = array(
                (string) ($row['migration'] ?? ''),
                (string) ($row['status'] ?? ''),
                $row['batch'] === null ? '' : (string) $row['batch'],
                !empty($row['reversible']) ? 'yes' : 'no',
            );
        }

        $output->table(array('migration', 'status', 'batch', 'reversible'), $table);
        return ExitCode::SUCCESS;
    }
}
