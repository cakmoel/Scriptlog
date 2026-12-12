<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Public exit-code contract for the Scriptlog CLI.
 *
 * Class constants are used instead of a PHP 8.1 enum so the source stays
 * compatible with PHP 7.4. Scripts may rely on these values.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class ExitCode
{
    /** @var int Operation completed successfully. */
    public const SUCCESS = 0;

    /** @var int Runtime failure. */
    public const FAILURE = 1;

    /** @var int Invalid usage or validation error. */
    public const USAGE = 2;

    /** @var int Permission or environment refusal. */
    public const FORBIDDEN = 3;

    /** @var int Required resource unavailable (config, autoloader or database). */
    public const UNAVAILABLE = 69;
}
