<?php

namespace Scriptlog\Console\Command\Config;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\ConfigGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Sets a configuration value.
 */
final class SetCommand extends AbstractCommand
{
    /** @var ConfigGateway */
    private $config;

    public function __construct(ConfigGateway $config) { $this->config = $config; }
    public function description(): string { return 'Set a configuration value'; }
    public function usage(): string { return 'config:set <key> <value> [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $key = $input->argument(0);
        $value = $input->argument(1);
        if ($key === null || $key === '' || $value === null) {
            throw new UsageException('Both <key> and <value> are required.');
        }
        $this->config->set($key, $value);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'config:set', 'data' => array('name' => $key, 'updated' => true), 'errors' => array()));
        } else {
            $output->success('Setting updated: ' . $key);
        }
        return ExitCode::SUCCESS;
    }
}
