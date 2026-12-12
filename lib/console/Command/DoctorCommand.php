<?php

namespace Scriptlog\Console\Command;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\DoctorService;

/**
 * Runs read-only health and security checks.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command
 * @license  MIT
 * @version  1.0
 */
final class DoctorCommand extends AbstractCommand
{
    /** @var string Application root path. */
    private $appRoot;

    /**
     * @param string $appRoot Application root path
     */
    public function __construct(string $appRoot)
    {
        $this->appRoot = $appRoot;
    }

    /**
     * @return string
     */
    public function description(): string
    {
        return 'Run read-only health and security checks';
    }

    /**
     * @return string
     */
    public function usage(): string
    {
        return 'doctor [--no-db] [--json]';
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $service = new DoctorService($this->appRoot);
        $results = $service->runChecks($input->hasOption('no-db'));

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'doctor',
                'data' => array('checks' => $results),
                'errors' => array(),
            ));

            return $service->hasFailures($results) ? ExitCode::FAILURE : ExitCode::SUCCESS;
        }

        $rows = array();
        foreach ($results as $result) {
            $rows[] = array($result['check'], $result['status'], $result['message']);
        }
        $output->table(array('Check', 'Status', 'Message'), $rows);

        if ($service->hasFailures($results)) {
            $output->error('One or more checks failed.');

            return ExitCode::FAILURE;
        }

        $output->success('All checks passed.');

        return ExitCode::SUCCESS;
    }
}
