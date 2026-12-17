<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\ImportGateway;
use Scriptlog\Service\MigrationService;

/**
 * Adapts MigrationService to the CLI import port.
 *
 * @psalm-api
 */
final class ServiceImportGateway implements ImportGateway
{
    /** @var MigrationService */
    private $service;

    public function __construct(MigrationService $service)
    {
        $this->service = $service;
    }

    public function preview(string $content, string $source): array
    {
        $source = $this->assertSource($source);
        return $this->ensureSuccess($this->service->previewImport($content, $source), $source);
    }

    public function import(string $content, string $source): array
    {
        $source = $this->assertSource($source);
        switch ($source) {
            case MigrationService::SOURCE_WORDPRESS:
                $result = $this->service->importFromWordPress($content);
                break;
            case MigrationService::SOURCE_GHOST:
                $result = $this->service->importFromGhost($content);
                break;
            case MigrationService::SOURCE_BLOGSPOT:
                $result = $this->service->importFromBlogspot($content);
                break;
            case MigrationService::SOURCE_SCRIPTLOG:
                $result = $this->service->importFromScriptlog($content);
                break;
            default:
                throw new \InvalidArgumentException('Unsupported import source: ' . $source);
        }
        return $this->ensureSuccess($result, $source);
    }

    /**
     * @param string $source Source format
     * @return string Normalized source
     */
    private function assertSource(string $source): string
    {
        $normalized = strtolower($source);
        $allowed = array(
            MigrationService::SOURCE_WORDPRESS,
            MigrationService::SOURCE_GHOST,
            MigrationService::SOURCE_BLOGSPOT,
            MigrationService::SOURCE_SCRIPTLOG,
        );
        if (!in_array($normalized, $allowed, true)) {
            throw new \InvalidArgumentException('Unsupported import source: ' . $source);
        }
        return $normalized;
    }

    /**
     * @param mixed $result Service result
     * @param string $source Source format
     * @return array<string,mixed>
     */
    private function ensureSuccess($result, string $source): array
    {
        if (!is_array($result)) {
            throw new \RuntimeException('Import failed for source: ' . $source);
        }
        if (isset($result['success']) && $result['success'] === false) {
            $error = isset($result['error']) ? (string) $result['error'] : 'Import failed.';
            throw new \RuntimeException($error);
        }
        return $result;
    }
}
