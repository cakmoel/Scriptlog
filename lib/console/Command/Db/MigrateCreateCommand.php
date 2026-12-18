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
 * Scaffolds a new migration script.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class MigrateCreateCommand extends AbstractCommand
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
        return 'Create a new migration script';
    }

    public function usage(): string
    {
        return 'db:migrate:create <name> [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);
        if ($name === null || trim($name) === '') {
            throw new UsageException('Migration name is required.');
        }

        $path = $this->service->create($name);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'db:migrate:create',
                'data' => array('path' => $path),
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        $output->success('Created migration: ' . $path);
        return ExitCode::SUCCESS;
    }
}
