<?php

namespace Scriptlog\Console\Command\Plugin;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Lists registered plugins.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Plugin
 * @license  MIT
 * @version  1.0
 */
final class ListCommand extends AbstractCommand
{
    /** @var PluginGateway */
    private $plugins;

    /**
     * @param PluginGateway $plugins Plugin port
     */
    public function __construct(PluginGateway $plugins)
    {
        $this->plugins = $plugins;
    }

    public function description(): string
    {
        return 'List plugins';
    }

    public function usage(): string
    {
        return 'plugin:list [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $items = $this->plugins->list();

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'plugin:list',
                'data' => array('items' => $items),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $table = array();
        foreach ($items as $item) {
            $table[] = array(
                (string) $item['id'],
                (string) $item['name'],
                (string) $item['directory'],
                (string) $item['status'],
                (string) $item['level'],
            );
        }

        $output->table(array('ID', 'Name', 'Directory', 'Status', 'Level'), $table);

        return ExitCode::SUCCESS;
    }
}
