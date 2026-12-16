<?php

namespace Scriptlog\Console\Command\Mail;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\MailGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Sends a test email to verify the SMTP configuration.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Mail
 * @license  MIT
 * @version  1.0
 */
final class TestCommand extends AbstractCommand
{
    /** @var MailGateway */
    private $mail;

    /**
     * @param MailGateway $mail Mail port
     */
    public function __construct(MailGateway $mail)
    {
        $this->mail = $mail;
    }

    public function description(): string
    {
        return 'Send a test email';
    }

    public function usage(): string
    {
        return 'mail:test [--to=] [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $to = $input->option('to');
        if ($to === null || $to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new UsageException('A valid recipient address is required: --to=user@example.com');
        }

        $sent = $this->mail->test($to);

        if ($sent === true) {
            $output->success('Test email sent to ' . $to);
        } else {
            $output->warning('Test email was not accepted for delivery to ' . $to);
        }

        return ExitCode::SUCCESS;
    }
}
