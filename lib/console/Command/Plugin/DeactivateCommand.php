<?php

namespace Scriptlog\Console\Command\Plugin;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Deactivates a plugin by name.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Plugin
 * @license  MIT
 * @version  1.0
 */
final class DeactivateCommand extends AbstractCommand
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
        return 'Deactivate a plugin';
    }

    public function usage(): string
    {
        return 'plugin:deactivate <name>';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);
        if ($name === null || $name === '') {
            throw new UsageException('A plugin name is required.');
        }

        $this->plugins->deactivate($name);

        $output->success('Plugin deactivated: ' . $name);

        return ExitCode::SUCCESS;
    }
}
