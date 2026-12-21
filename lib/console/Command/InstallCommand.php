<?php

namespace Scriptlog\Console\Command;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\InstallService;
use Scriptlog\Console\Service\SecretReader;

/**
 * Headless installer command.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command
 * @license  MIT
 * @version  1.0
 */
final class InstallCommand extends AbstractCommand
{
    /** @var InstallService */
    private $service;

    /** @var SecretReader */
    private $secrets;

    /**
     * @param InstallService $service Install service
     * @param SecretReader|null $secrets Secret reader
     */
    public function __construct(InstallService $service, ?SecretReader $secrets = null)
    {
        $this->service = $service;
        $this->secrets = $secrets !== null ? $secrets : new SecretReader();
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::description()
     */
    public function description(): string
    {
        return 'Run headless installation';
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::usage()
     */
    public function usage(): string
    {
        return 'install --db-host= --db-name= --db-user= [--db-pass-file=] --admin-user= [--admin-pass-file=] --admin-email= --app-url= [--prefix=] [--dry-run] [--json]';
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\AbstractCommand::handle()
     */
    protected function handle(Input $input, Output $output): int
    {
        $dryRun = $input->hasOption('dry-run');
        $options = array(
            'db_host' => ($input->option('db-host') ?? 'localhost'),
            'db_name' => ($input->option('db-name') ?? ''),
            'db_user' => ($input->option('db-user') ?? ''),
            'db_pass' => $this->secrets->read($input, 'db-pass-file', 'Database password: ', !$dryRun),
            'db_port' => ($input->option('db-port') ?? '3306'),
            'admin_user' => ($input->option('admin-user') ?? ''),
            'admin_pass' => $this->secrets->read($input, 'admin-pass-file', 'Admin password: ', !$dryRun),
            'admin_email' => ($input->option('admin-email') ?? ''),
            'app_url' => ($input->option('app-url') ?? ''),
            'prefix' => ($input->option('prefix') ?? ''),
        );
        $result = $this->service->install($options, $dryRun);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'install',
                'data' => $result,
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        if ($dryRun) {
            $output->line('Dry run: installation plan validated.');
            $output->line('No files were written and no database changes were made.');
            return ExitCode::SUCCESS;
        }

        $output->success('Installation completed.');
        return ExitCode::SUCCESS;
    }
}
