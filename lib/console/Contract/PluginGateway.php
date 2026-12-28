<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for plugin management.
 *
 * The adapter translates the PluginService API into this stable contract.
 * Activation uses PluginService's headless activation path so manifest
 * verification, schema validation, plugin boot and audit logging run exactly
 * as in the admin panel without HTTP redirects.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface PluginGateway
{
    /**
     * Return every registered plugin.
     *
     * @return array<int, array{id:int,name:string,directory:string,status:string,level:string}>
     */
    public function list(): array;

    /**
     * Activate a plugin by name.
     *
     * @param string $name Plugin name (plugin_name column)
     * @return void
     * @throws \InvalidArgumentException When the plugin does not exist
     */
    public function activate(string $name): void;

    /**
     * Deactivate a plugin by name.
     *
     * @param string $name Plugin name (plugin_name column)
     * @return void
     * @throws \InvalidArgumentException When the plugin does not exist
     */
    public function deactivate(string $name): void;

    /**
     * Whether a plugin with the given name exists.
     *
     * @param string $name Plugin name (plugin_name column)
     * @return bool
     */
    public function exists(string $name): bool;
}
