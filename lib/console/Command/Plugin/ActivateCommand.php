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
 * Activates a plugin by name.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Plugin
 * @license  MIT
 * @version  1.0
 */
final class ActivateCommand extends AbstractCommand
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
        return 'Activate a plugin';
    }

    public function usage(): string
    {
        return 'plugin:activate <name>';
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

        $this->plugins->activate($name);

        $output->success('Plugin activated: ' . $name);

        return ExitCode::SUCCESS;
    }
}
