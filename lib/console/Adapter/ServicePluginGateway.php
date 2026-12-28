<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Console\Exception\ConsoleException;
use Scriptlog\Service\PluginService;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Adapts PluginService/PluginDao to the CLI plugin port.
 *
 * Activation and deactivation use the headless methods on PluginService so
 * the CLI runs the same fail-closed manifest verification, schema validation
 * and audit logging as the admin panel without triggering HTTP redirects.
 *
 * @psalm-api
 */
final class ServicePluginGateway implements PluginGateway
{
    /** @var PluginService */
    private $service;

    /**
     * @param PluginService $service Plugin service
     */
    public function __construct(PluginService $service)
    {
        $this->service = $service;
    }

    /**
     * @return array<int, array{id:int,name:string,directory:string,status:string,level:string}>
     */
    public function list(): array
    {
        $rows = $this->service->grabPlugins('ID');
        $items = array();
        if (!is_array($rows)) {
            return $items;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = array(
                'id' => (int) ($row['ID'] ?? 0),
                'name' => (string) ($row['plugin_name'] ?? ''),
                'directory' => (string) ($row['plugin_directory'] ?? ''),
                'status' => (string) ($row['plugin_status'] ?? 'N'),
                'level' => (string) ($row['plugin_level'] ?? 'administrator'),
            );
        }

        return $items;
    }

    public function activate(string $name): void
    {
        $id = $this->findByName($name);
        if ($id === null) {
            throw new \InvalidArgumentException('Plugin not found: ' . $name);
        }

        $this->service->setPluginId($id);
        $result = $this->service->activateInstalledPluginHeadless();
        if (!isset($result['success']) || $result['success'] !== true) {
            $message = isset($result['message']) && is_string($result['message']) && $result['message'] !== ''
                ? $result['message']
                : 'Unable to activate plugin: ' . $name;
            throw new ConsoleException($message);
        }
    }

    public function deactivate(string $name): void
    {
        $id = $this->findByName($name);
        if ($id === null) {
            throw new \InvalidArgumentException('Plugin not found: ' . $name);
        }

        $this->service->setPluginId($id);
        if ($this->service->deactivateInstalledPluginHeadless() !== true) {
            throw new ConsoleException('Unable to deactivate plugin: ' . $name);
        }
    }

    public function exists(string $name): bool
    {
        return (bool) $this->service->isPluginExists($name);
    }

    /**
     * Locate a registered plugin by name.
     *
     * @param string $name Plugin name
     * @return int|null Plugin ID, or null when not found
     */
    private function findByName(string $name): ?int
    {
        foreach ($this->list() as $plugin) {
            if ($plugin['name'] === $name) {
                return (int) $plugin['id'];
            }
        }

        return null;
    }
}
