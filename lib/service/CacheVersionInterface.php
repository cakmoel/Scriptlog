<?php

declare(strict_types=1);

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Contract for invalidating the versioned full-page cache namespace.
 *
 * Implementations bump a server-side generation token. Consumers change state
 * that affects rendered HTML (currently the active theme) through bumpWithin(),
 * so the generation and the state commit together and no request can observe
 * new state under an old cache key.
 *
 * @category Service
 * @author   M.Noermoehammad
 * @license  MIT
 */
interface CacheVersionInterface
{
    /**
     * Bump the generation and run dependent writes in one transaction.
     *
     * The callable runs after the bump on the same shared database connection.
     * Any failure rolls back both the generation and the dependent writes.
     *
     * @param callable $work Dependent writes to run after the bump
     * @return mixed The callable result, or false when the transaction failed
     */
    public function bumpWithin(callable $work);
}
