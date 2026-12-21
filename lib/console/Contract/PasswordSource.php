<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Port for reading a secret value from an interactive terminal or stdin.
 *
 * Implementations must not echo secrets back to the terminal. When the
 * platform cannot hide input, implementations must refuse instead of reading
 * a visible password.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface PasswordSource
{
    /**
     * Prompt for and return a secret without echoing it.
     *
     * @param string $prompt Prompt written to the diagnostic stream
     * @return string Secret value without trailing line endings
     * @throws \RuntimeException When hidden input is unavailable
     */
    public function read(string $prompt): string;
}
