<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Service\ThemeService;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Adapts ThemeService to the CLI theme port.
 *
 * Activation goes through `ThemeService::activateInstalledThemeWithLicense()`
 * so premium themes fail closed without a license instead of bypassing the
 * license gate. The CLI has no `--license=` option yet, so only free themes
 * can be activated from the command line; premium activation stays an
 * admin-panel operation. Deactivation is safe on the CLI (it returns a
 * boolean and performs no HTTP redirects).
 *
 * @psalm-api
 */
final class ServiceThemeGateway implements ThemeGateway
{
    /** @var ThemeService */
    private $service;

    /**
     * @param ThemeService $service Theme service
     */
    public function __construct(ThemeService $service)
    {
        $this->service = $service;
    }

    /**
     * @return array<int, array{id:int,title:string,directory:string,type:string,status:string}>
     */
    public function list(): array
    {
        $rows = $this->service->grabThemes('ID');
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
                'title' => (string) ($row['theme_title'] ?? ''),
                'directory' => (string) ($row['theme_directory'] ?? ''),
                'type' => (string) ($row['theme_type'] ?? 'free'),
                'status' => (string) ($row['theme_status'] ?? 'N'),
            );
        }

        return $items;
    }

    public function activate(string $title): array
    {
        $id = $this->findByTitle($title);
        if ($id === null) {
            throw new \InvalidArgumentException('Theme not found: ' . $title);
        }
        $this->service->setThemeId($id);
        $result = $this->service->activateInstalledThemeWithLicense();
        $activated = isset($result['success']) && $result['success'] === true;

        return array(
            'success' => $activated,
            'message' => isset($result['message']) && is_string($result['message']) && $result['message'] !== ''
                ? $result['message']
                : ($activated ? 'Theme activated: ' . $title : 'Unable to activate theme: ' . $title),
        );
    }

    public function deactivate(string $title): bool
    {
        $id = $this->findByTitle($title);
        if ($id === null) {
            return false;
        }

        $this->service->setThemeId($id);

        return (bool) $this->service->deactivateInstalledTheme();
    }

    /**
     * Locate a registered theme by title.
     *
     * @param string $title Theme title
     * @return int|null Theme ID, or null when not found
     */
    private function findByTitle(string $title): ?int
    {
        foreach ($this->list() as $theme) {
            if ($theme['title'] === $title) {
                return (int) $theme['id'];
            }
        }

        return null;
    }
}
