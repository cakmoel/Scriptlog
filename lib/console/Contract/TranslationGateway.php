<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for translation import/export/cache.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface TranslationGateway
{
    /**
     * Export every translation for a language as a key/value map.
     *
     * @param string $code Language code (e.g. `en`)
     * @return array<string,string> Translation key => value map
     * @throws \InvalidArgumentException When the language does not exist
     */
    public function export(string $code): array;

    /**
     * Import a key/value translation map for a language.
     *
     * Existing keys are updated; missing keys are created.
     *
     * @param string $code Language code (e.g. `en`)
     * @param array<string,string> $translations Translation key => value map
     * @return int Number of translations imported or updated
     * @throws \InvalidArgumentException When the language does not exist
     */
    public function import(string $code, array $translations): int;

    /**
     * Regenerate the translation cache for a language.
     *
     * @param string $code Language code (e.g. `en`)
     * @return void
     * @throws \InvalidArgumentException When the language does not exist
     */
    public function cache(string $code): void;
}
