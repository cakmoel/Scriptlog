<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Port for Defuse key rotation.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface KeyRotationGateway
{
    /**
     * Return a dry-run preview of what rotation would affect.
     *
     * @return array{protected_posts:int,key_path_configured:bool}
     */
    public function preview(): array;

    /**
     * Rotate the Defuse key and re-encrypt protected content.
     *
     * @return array{protected_posts:int,re_encrypted:int}
     */
    public function rotate(): array;
}
