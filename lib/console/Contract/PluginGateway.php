<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for plugin management.
 *
 * The adapter translates the legacy PluginService/PluginDao API into this
 * stable contract. Plugin activation through the service layer performs
 * HTTP redirects (`direct_page()`), so activation/deactivation here acts on
 * the recorded `plugin_status` flag directly through the DAO; full plugin
 * boot (manifest verification, file loading) remains an admin-panel concern.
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
