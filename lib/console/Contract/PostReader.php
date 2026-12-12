<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for reading published posts.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface PostReader
{
    /**
     * Return one page of published posts.
     *
     * @param int $limit Items per page, 1 to 100
     * @param int $page One-based page number
     * @param int|null $author Optional author filter
     * @return array{items:array<int, array{id:int,title:string,status:string,slug:string}>,total:int}
     */
    public function page(int $limit, int $page, ?int $author = null): array;
}
