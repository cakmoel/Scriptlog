<?php

namespace Scriptlog\Console\Adapter;

use Scriptlog\Console\Contract\MailGateway;
use Scriptlog\Service\NotificationService;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Adapts NotificationService to the CLI mail port.
 *
 * SMTP credentials are loaded by NotificationService itself from the database
 * or config.php and are never echoed to the terminal.
 *
 * @psalm-api
 */
final class ServiceMailGateway implements MailGateway
{
    /** @var NotificationService */
    private $service;

    /**
     * @param NotificationService $service Mail service
     */
    public function __construct(NotificationService $service)
    {
        $this->service = $service;
    }

    public function test(string $to): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid recipient address: ' . $to);
        }

        return (bool) $this->service->send($to, 'Scriptlog CLI SMTP test', 'This is a test email from the Scriptlog CLI.');
    }
}
