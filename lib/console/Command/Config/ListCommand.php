<?php

namespace Scriptlog\Console\Command\Config;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\ConfigGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Lists configuration values.
 */
final class ListCommand extends AbstractCommand
{
    /** @var ConfigGateway */
    private $config;

    public function __construct(ConfigGateway $config) { $this->config = $config; }
    public function description(): string { return 'List configuration values'; }
    public function usage(): string { return 'config:list [--reveal] [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $items = $this->config->listAll();
        $reveal = $input->hasOption('reveal');
        $rows = array();
        foreach ($items as $item) {
            $name = (string) $item['name'];
            $value = (string) $item['value'];
            if (!$reveal && $this->shouldRedact($name)) {
                $value = '[REDACTED]';
            }
            $rows[] = array('name' => $name, 'value' => $value);
        }

        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'config:list', 'data' => array('items' => $rows), 'errors' => array()));
            return ExitCode::SUCCESS;
        }
        $table = array();
        foreach ($rows as $row) {
            $table[] = array($row['name'], $row['value']);
        }
        $output->table(array('Name', 'Value'), $table);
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
