<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Port for database backup/restore operations.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface DbDumpGateway
{
    /**
     * @param string $output Output file path
     * @param bool $gzip Whether to gzip output
     * @return array{output:string,tables:int,driver:string}
     */
    public function dump(string $output, bool $gzip = false): array;

    /**
     * @param string $file Input SQL file path
     * @return array{file:string,driver:string}
     */
    public function restore(string $file): array;

    /**
     * @return string
     */
    public function describe(): string;
}
