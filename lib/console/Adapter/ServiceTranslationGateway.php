<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\TranslationGateway;
use Scriptlog\Service\TranslationService;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Adapts TranslationService to the CLI translation port.
 *
 * @psalm-api
 */
final class ServiceTranslationGateway implements TranslationGateway
{
    /** @var TranslationService */
    private $service;

    /**
     * @param TranslationService $service Translation service
     */
    public function __construct(TranslationService $service)
    {
        $this->service = $service;
    }

    /**
     * @return array<string,string>
     * @throws \InvalidArgumentException
     */
    public function export(string $code): array
    {
        try {
            return $this->service->exportToArray($code);
        } catch (\ServiceException $exception) {
            throw new \InvalidArgumentException($exception->getMessage());
        }
    }

    /**
     * @param array<string,string> $translations
     * @return int
     * @throws \InvalidArgumentException
     */
    public function import(string $code, array $translations): int
    {
        try {
            return $this->service->importFromArray($code, $translations);
        } catch (\ServiceException $exception) {
            throw new \InvalidArgumentException($exception->getMessage());
        }
    }

    /**
     * @return void
     * @throws \InvalidArgumentException
     */
    public function cache(string $code): void
    {
        try {
            $this->service->regenerateCache($code);
        } catch (\ServiceException $exception) {
            throw new \InvalidArgumentException($exception->getMessage());
        }
    }
}
