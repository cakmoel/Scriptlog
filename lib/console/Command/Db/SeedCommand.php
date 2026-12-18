<?php

namespace Scriptlog\Console\Command\Db;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\SeedService;

/**
 * Seeds default installer data.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Db
 * @license  MIT
 * @version  1.0
 */
final class SeedCommand extends AbstractCommand
{
    /** @var SeedService */
    private $service;

    /**
     * @param SeedService $service Seed service
     */
    public function __construct(SeedService $service)
    {
        $this->service = $service;
    }

    public function description(): string
    {
        return 'Seed default i18n, privacy policy and settings data';
    }

    public function usage(): string
    {
        return 'db:seed [--dry-run] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $dryRun = $input->hasOption('dry-run');
        $result = $this->service->seed($dryRun);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'db:seed',
                'data' => $result,
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        if ($dryRun) {
            $output->line('Dry run: would seed default data (i18n, privacy policies, default settings).');
            $output->line('No changes were made.');
            return ExitCode::SUCCESS;
        }

        foreach ($result['applied'] as $name) {
            $output->success('Seeded: ' . $name);
        }
        foreach ($result['skipped'] as $name) {
            $output->line('Skipped (already present): ' . $name);
        }
        if ($result['applied'] === array() && $result['skipped'] === array()) {
            $output->line('Nothing to seed.');
        }

        return ExitCode::SUCCESS;
    }
}
