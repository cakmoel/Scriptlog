<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\ConfigGateway;
use Scriptlog\Service\ConfigurationService;

/**
 * Adapts ConfigurationService to the CLI port.
 *
 * @psalm-api
 */
final class ServiceConfigGateway implements ConfigGateway
{
    /** @var ConfigurationService */
    private $service;

    public function __construct(ConfigurationService $service) { $this->service = $service; }

    public function listAll(): array
    {
        $rows = $this->service->grabSettings();
        $items = array();
        if (!is_array($rows)) { return $items; }
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $items[] = array('name' => (string) ($row['setting_name'] ?? ''), 'value' => (string) ($row['setting_value'] ?? ''));
        }
        return $items;
    }

    public function get(string $name): ?string
    {
        $row = $this->service->grabSettingByName($name);
        if (!is_array($row) || !isset($row['setting_value'])) {
            return null;
        }
        return (string) $row['setting_value'];
    }

    public function set(string $name, string $value): void
    {
        $row = $this->service->grabSettingByName($name);
        $this->service->setConfigName($name);
        $this->service->setConfigValue($value);
        if (is_array($row) && isset($row['ID'])) {
            $this->service->setConfigId((int) $row['ID']);
            $result = $this->service->modifySetting();
            if ($result === false) {
                throw new \RuntimeException('Failed to update setting: ' . $name);
            }
            return;
        }
        $result = $this->service->addSetting();
        if ($result === false) {
            throw new \RuntimeException('Failed to create setting: ' . $name);
        }
    }
}
