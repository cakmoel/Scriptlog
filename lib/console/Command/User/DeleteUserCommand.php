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
 * Deletes a user.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\User
 * @license  MIT
 * @version  1.0
 */
final class DeleteUserCommand extends AbstractCommand
{
    /** @var UserWriter */
    private $users;

    /**
     * Create a new instance.
     *
     * @param \Scriptlog\Console\Contract\UserWriter $users users
     * @return void
     */
    public function __construct(UserWriter $users)
    {
        $this->users = $users;
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::description()
     */
    public function description(): string { return 'Delete a user'; }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::usage()
     */
    public function usage(): string { return 'user:delete <id> [--force] [--dry-run] [--json]'; }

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
            $output->line('Dry run: would delete user ID ' . $userId . '.');
            return ExitCode::SUCCESS;
        }
        if (!$this->isConfirmed($input)) {
            throw new UsageException('Refusing to delete without --force. Use --dry-run to preview.');
        }

        $this->users->deleteUser($userId);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:delete', 'data' => array('id' => $userId, 'deleted' => true), 'errors' => array()));
        } else {
            $output->success('User deleted: ' . $userId);
        }
        return ExitCode::SUCCESS;
    }
}
