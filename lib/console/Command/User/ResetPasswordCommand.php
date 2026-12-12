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

    public function __construct(UserWriter $users) { $this->users = $users; }
    public function description(): string { return 'Reset a user password'; }
    public function usage(): string { return 'user:reset-password <id> --password-file= [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || !ctype_digit($id) || (int) $id < 1) {
            throw new UsageException('A positive integer user ID is required.');
        }
        $passwordFile = $input->option('password-file');
        if ($passwordFile === null || $passwordFile === '' || !is_readable($passwordFile)) {
            throw new UsageException('A readable --password-file is required. Do not pass passwords as argv.');
        }
        $password = file_get_contents($passwordFile);
        if (!is_string($password) || rtrim($password, "\r\n") === '') {
            throw new UsageException('Password file is empty.');
        }

        $this->users->resetPassword((int) $id, rtrim($password, "\r\n"));
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:reset-password', 'data' => array('id' => (int) $id, 'updated' => true), 'errors' => array()));
        } else {
            $output->success('Password reset for user ID ' . $id);
        }
        return ExitCode::SUCCESS;
    }
}
