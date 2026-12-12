<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * @psalm-api
 * Port for post management operations used by the CLI.
 *
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface PostWriter
{
    /**
     * @param int $id Post ID
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array;

    /**
     * @param array<string,mixed> $data Post data
     * @return int New post ID
     */
    public function create(array $data): int;

    /**
     * @param int $id Post ID
     * @param array<string,mixed> $data Post data
     * @return void
     */
    public function update(int $id, array $data): void;

    /**
     * @param int $id Post ID
     * @return void
     */
    public function delete(int $id): void;
}
