<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for cache management.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface CacheGateway
{
    /**
     * Clear one or more cache families.
     *
     * Supported families: `page`, `translation`, `scheduled`, `all`.
     *
     * @param string $cache Cache family to clear, default `all`
     * @return array<int, string> Paths of files that were cleared
     * @throws \InvalidArgumentException When the cache family is unknown
     */
    public function clear(string $cache = 'all'): array;

    /**
     * List files that would be cleared without deleting anything.
     *
     * @param string $cache Cache family to inspect, default `all`
     * @return array<int, string> Paths of files that would be cleared
     * @throws \InvalidArgumentException When the cache family is unknown
     */
    public function dryRun(string $cache = 'all'): array;
}
