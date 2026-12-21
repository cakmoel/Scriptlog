<?php

namespace Scriptlog\Console\Command\User;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\UserWriter;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Anonymizes a user for GDPR requests.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\User
 * @license  MIT
 * @version  1.0
 */
final class AnonymizeUserCommand extends AbstractCommand
{
    /** @var UserWriter */
    private $users;

    /**
     * Create a new instance.
     *
     * @param \Scriptlog\Console\Contract\UserWriter $users users
     * @return void
     */
    public function __construct(UserWriter $users) { $this->users = $users; }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::description()
     */
    public function description(): string { return 'Anonymize a user (GDPR-safe deletion)'; }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::usage()
     */
    public function usage(): string { return 'user:anonymize <id> [--force] [--dry-run] [--json]'; }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\AbstractCommand::handle()
     */
    protected function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || !ctype_digit($id) || (int) $id < 1) {
            throw new UsageException('A positive integer user ID is required.');
        }
        $userId = (int) $id;
        if ($input->hasOption('dry-run')) {
            $output->line('Dry run: would anonymize user ID ' . $userId . '.');
            return ExitCode::SUCCESS;
        }
        if (!$this->isConfirmed($input)) {
            throw new UsageException('Refusing to anonymize without --force. Use --dry-run to preview.');
        }

        $this->users->anonymizeUser($userId);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:anonymize', 'data' => array('id' => $userId, 'anonymized' => true), 'errors' => array()));
        } else {
            $output->success('User anonymized: ' . $userId);
        }
        return ExitCode::SUCCESS;
    }
}
