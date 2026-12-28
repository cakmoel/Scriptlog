<?php

namespace Scriptlog\Console\Service;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Contract for database dump/restore drivers.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Service
 * @license  MIT
 * @version  1.0
 */
interface DatabaseDumpDriver
{
    /**
     * @param array<int,string> $tables Table names
     * @param string $output Output path
     * @param bool $gzip Whether to compress output with gzip
     * @return void
     */
    public function dump(array $tables, string $output, bool $gzip = false): void;

    /**
     * @param string $file SQL file path
     * @return void
     */
    public function restore(string $file): void;

    /**
     * @return string
     */
    public function describe(): string;
}
