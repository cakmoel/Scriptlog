<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Core\AppContext;
use Scriptlog\Core\Bootstrap;

/**
 * Lazily boots the first-party service container for CLI commands.
 *
 * Bootstrap::initialize() returns AppContext, not an array, and has no
 * getVars() method. It is called at most once per process.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class ConsoleBootstrap
{
    /** @var AppContext|null Shared application context. */
    private static $context = null;

    /**
     * Return the shared AppContext, booting it on first use.
     *
     * @param string $appRoot Application root path
     * @return AppContext
     */
    public static function context(string $appRoot): AppContext
    {
        if (self::$context === null) {
            self::$context = Bootstrap::initialize($appRoot);
        }

        return self::$context;
    }
}
