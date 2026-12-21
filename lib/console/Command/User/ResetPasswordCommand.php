<?php

namespace Scriptlog\Console\Command\User;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\UserWriter;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;
use Scriptlog\Console\Service\SecretReader;

/**
 * @psalm-api
 * Resets a user's password.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\User
 * @license  MIT
 * @version  1.0
 */
final class ResetPasswordCommand extends AbstractCommand
{
    /** @var UserWriter */
    private $users;

    /** @var SecretReader */
    private $secrets;

    /**
     * Create a new instance.
     *
     * @param \Scriptlog\Console\Contract\UserWriter $users users
     * @param \Scriptlog\Console\Service\SecretReader|null $secrets secret reader
     * @return void
     */
    public function __construct(UserWriter $users, ?SecretReader $secrets = null)
    {
        $this->users = $users;
        $this->secrets = $secrets !== null ? $secrets : new SecretReader();
    }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::description()
     */
    public function description(): string { return 'Reset a user password'; }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::usage()
     */
    public function usage(): string { return 'user:reset-password <id> [--password-file=] [--json]'; }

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
        $password = $this->secrets->read($input, 'password-file', 'Password: ');

        $this->users->resetPassword((int) $id, $password);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:reset-password', 'data' => array('id' => (int) $id, 'updated' => true), 'errors' => array()));
        } else {
            $output->success('Password reset for user ID ' . $id);
        }
        return ExitCode::SUCCESS;
    }
}
