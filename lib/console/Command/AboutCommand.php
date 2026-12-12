<?php

namespace Scriptlog\Console\Command;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Shows application and runtime information.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command
 * @license  MIT
 * @version  1.0
 */
final class AboutCommand extends AbstractCommand
{
    /**
     * @return string
     */
    public function description(): string
    {
        return 'Show version and runtime information';
    }

    /**
     * @return string
     */
    public function usage(): string
    {
        return 'about [--json]';
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $data = array(
            'application' => 'Scriptlog',
            'version' => defined('APP_VERSION') ? APP_VERSION : 'unknown',
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
        );

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'about',
                'data' => $data,
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $rows = array();
        foreach ($data as $key => $value) {
            $rows[] = array($key, $value);
        }
        $output->table(array('Field', 'Value'), $rows);

        return ExitCode::SUCCESS;
    }
}
