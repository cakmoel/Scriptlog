<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\ExportGateway;
use Scriptlog\Service\ExportService;

/**
 * Adapts ExportService to the CLI export port.
 *
 * @psalm-api
 */
final class ServiceExportGateway implements ExportGateway
{
    /** @var ExportService */
    private $service;

    public function __construct(ExportService $service)
    {
        $this->service = $service;
    }

    public function export(string $format): string
    {
        switch (strtolower($format)) {
            case ExportService::DESTINATION_WORDPRESS:
                $result = $this->service->exportToWordPress();
                break;
            case ExportService::DESTINATION_GHOST:
                $result = $this->service->exportToGhost();
                break;
            case ExportService::DESTINATION_BLOGSPOT:
                $result = $this->service->exportToBlogspot();
                break;
            case ExportService::DESTINATION_SCRIPTLOG:
                $result = $this->service->exportToScriptlog();
                break;
            default:
                throw new \InvalidArgumentException('Unsupported export format: ' . $format);
        }

        if (!is_array($result) || empty($result['success'])) {
            $error = is_array($result) && isset($result['error']) ? (string) $result['error'] : 'Export failed.';
            throw new \RuntimeException($error);
        }

        return (string) ($result['content'] ?? '');
    }
}
