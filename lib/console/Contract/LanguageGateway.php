<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for language management.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface LanguageGateway
{
    /**
     * Return every active language.
     *
     * @return array<int, array{code:string,name:string,native:string,direction:string,is_default:int,is_active:int}>
     */
    public function list(): array;
}
