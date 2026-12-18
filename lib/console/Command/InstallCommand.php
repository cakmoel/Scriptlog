<?php

namespace Scriptlog\Console\Command;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\InstallService;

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

    /**
     * @param InstallService $service Install service
     */
    public function __construct(InstallService $service)
    {
        $this->service = $service;
    }

    public function description(): string
    {
        return 'Run headless installation';
    }

    public function usage(): string
    {
        return 'install --db-host= --db-name= --db-user= --db-pass-file= --admin-user= --admin-pass-file= --admin-email= --app-url= [--prefix=] [--dry-run] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $options = array(
            'db_host' => ($input->option('db-host') ?? 'localhost'),
            'db_name' => ($input->option('db-name') ?? ''),
            'db_user' => ($input->option('db-user') ?? ''),
            'db_pass' => $this->readSecretFile($input->option('db-pass-file'), 'db-pass-file'),
            'db_port' => ($input->option('db-port') ?? '3306'),
            'admin_user' => ($input->option('admin-user') ?? ''),
            'admin_pass' => $this->readSecretFile($input->option('admin-pass-file'), 'admin-pass-file'),
            'admin_email' => ($input->option('admin-email') ?? ''),
            'app_url' => ($input->option('app-url') ?? ''),
            'prefix' => ($input->option('prefix') ?? ''),
        );

        $dryRun = $input->hasOption('dry-run');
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

    /**
     * @param string|null $path Option value
     * @param string $name Option name
     * @return string
     */
    private function readSecretFile(?string $path, string $name): string
    {
        if ($path === null || $path === '') {
            return '';
        }
        if (strpos($path, "\0") !== false) {
            throw new UsageException('Invalid --' . $name . ' path.');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new UsageException('Secret file not readable: --' . $name);
        }
        $value = file_get_contents($path);
        if (!is_string($value)) {
            throw new UsageException('Could not read secret file: --' . $name);
        }
        return trim($value);
    }
}
