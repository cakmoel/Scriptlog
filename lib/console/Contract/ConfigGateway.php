<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * @psalm-api
 * Port for configuration settings.
 */
interface ConfigGateway
{
    /** @return array<int, array{name:string,value:string}> */
    public function listAll(): array;
    public function get(string $name): ?string;
    public function set(string $name, string $value): void;
}
