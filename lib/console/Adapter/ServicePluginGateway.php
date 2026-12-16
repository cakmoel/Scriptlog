<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\PluginGateway;
use Scriptlog\Dao\PluginDao;
use Scriptlog\Core\Sanitize;
use Scriptlog\Service\PluginService;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Adapts PluginService/PluginDao to the CLI plugin port.
 *
 * `list()` and `exists()` use PluginService. `activate()`/`deactivate()` act
 * on the recorded `plugin_status` flag directly through PluginDao because
 * `PluginService::activateInstalledPlugin()` performs HTTP redirects
 * (`direct_page()`) that are unsafe on the CLI SAPI.
 *
 * @psalm-api
 */
final class ServicePluginGateway implements PluginGateway
{
    /** @var PluginService */
    private $service;

    /** @var PluginDao */
    private $dao;

    /** @var Sanitize */
    private $sanitizer;

    /**
     * @param PluginService $service Plugin service
     * @param PluginDao $dao Plugin data access
     * @param Sanitize $sanitizer ID sanitizer
     */
    public function __construct(PluginService $service, PluginDao $dao, Sanitize $sanitizer)
    {
        $this->service = $service;
        $this->dao = $dao;
        $this->sanitizer = $sanitizer;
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
        $this->dao->activatePlugin($id, $this->sanitizer);
    }

    public function deactivate(string $name): void
    {
        $id = $this->findByName($name);
        if ($id === null) {
            throw new \InvalidArgumentException('Plugin not found: ' . $name);
        }
        $this->dao->deactivatePlugin($id, $this->sanitizer);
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
