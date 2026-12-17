<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Port for content import.
 *
 * @psalm-api
 */
interface ImportGateway
{
    /**
     * @param string $content File content
     * @param string $source Source format
     * @return array<string,mixed>
     */
    public function preview(string $content, string $source): array;

    /**
     * @param string $content File content
     * @param string $source Source format
     * @return array<string,mixed>
     */
    public function import(string $content, string $source): array;
}
