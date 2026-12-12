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
 * Gets a configuration value.
 */
final class GetCommand extends AbstractCommand
{
    /** @var ConfigGateway */
    private $config;

    public function __construct(ConfigGateway $config) { $this->config = $config; }
    public function description(): string { return 'Get a configuration value'; }
    public function usage(): string { return 'config:get <key> [--reveal] [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $key = $input->argument(0);
        if ($key === null || $key === '') {
            throw new UsageException('A setting key is required.');
        }
        $value = $this->config->get($key);
        if ($value === null) {
            throw new UsageException('Setting not found: ' . $key);
        }
        $display = $this->shouldRedact($key) && !$input->hasOption('reveal') ? '[REDACTED]' : $value;
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'config:get', 'data' => array('name' => $key, 'value' => $display), 'errors' => array()));
        } else {
            $output->line($key . '=' . $display);
        }
        return ExitCode::SUCCESS;
    }

    private function shouldRedact(string $key): bool
    {
        $lower = strtolower($key);
        foreach (array('pass', 'secret', 'key', 'token', 'smtp_password', 'defuse') as $needle) {
            if (strpos($lower, $needle) !== false) {
                return true;
            }
        }
        return false;
    }
}
