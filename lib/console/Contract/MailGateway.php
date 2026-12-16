<?php

namespace Scriptlog\Console\Contract;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * CLI-owned port for mail smoke testing.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Contract
 * @license  MIT
 * @version  1.0
 */
interface MailGateway
{
    /**
     * Send a test email to verify the SMTP configuration.
     *
     * @param string $to Recipient email address
     * @return bool True when the mail was accepted for delivery
     * @throws \InvalidArgumentException When the address is invalid
     */
    public function test(string $to): bool;
}
