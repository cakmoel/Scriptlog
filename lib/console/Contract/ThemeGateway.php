<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for theme management.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface ThemeGateway
{
    /**
     * Return every registered theme.
     *
     * @return array<int, array{id:int,title:string,directory:string,type:string,status:string}>
     */
    public function list(): array;

    /**
     * Activate a theme by title.
     *
     * @param string $title Theme title (theme_title column)
     * @return array{success:bool,message:string}
     * @throws \InvalidArgumentException When the theme does not exist
     */
    public function activate(string $title): array;

    /**
     * Deactivate a theme by title.
     *
     * @param string $title Theme title (theme_title column)
     * @return bool True when deactivated, false when not found
     */
    public function deactivate(string $title): bool;
}
