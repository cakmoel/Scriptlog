<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Port for content export.
 *
 * @psalm-api
 */
interface ExportGateway
{
    /**
     * @param string $format Export format
     * @return string
     */
    public function export(string $format): string;
}
