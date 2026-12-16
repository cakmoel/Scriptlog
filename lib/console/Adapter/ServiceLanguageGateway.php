<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\LanguageGateway;
use Scriptlog\Service\LanguageService;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Adapts LanguageService to the CLI language port.
 *
 * @psalm-api
 */
final class ServiceLanguageGateway implements LanguageGateway
{
    /** @var LanguageService */
    private $service;

    /**
     * @param LanguageService $service Language service
     */
    public function __construct(LanguageService $service)
    {
        $this->service = $service;
    }

    /**
     * @return array<int, array{code:string,name:string,native:string,direction:string,is_default:int,is_active:int}>
     */
    public function list(): array
    {
        $rows = $this->service->getActiveLanguages();
        $items = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = array(
                'code' => (string) ($row['lang_code'] ?? ''),
                'name' => (string) ($row['lang_name'] ?? ''),
                'native' => (string) ($row['lang_native'] ?? ''),
                'direction' => (string) ($row['lang_direction'] ?? 'ltr'),
                'is_default' => (int) ($row['lang_is_default'] ?? 0),
                'is_active' => (int) ($row['lang_is_active'] ?? 0),
            );
        }

        return $items;
    }
}
