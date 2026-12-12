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
 * Creates a user.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\User
 * @license  MIT
 * @version  1.0
 */
final class CreateUserCommand extends AbstractCommand
{
    /** @var UserWriter */
    private $users;

    public function __construct(UserWriter $users)
    {
        $this->users = $users;
    }

    public function description(): string
    {
        return 'Create a user';
    }

    public function usage(): string
    {
        return 'user:create --login= --email= --level= --password-file= [--fullname=] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $login = $input->option('login') ?? '';
        $email = $input->option('email') ?? '';
        $level = $input->option('level') ?? 'subscriber';
        $fullname = $input->option('fullname') ?? $login;
        $passwordFile = $input->option('password-file');

        if ($login === '' || $email === '') {
            throw new UsageException('--login and --email are required.');
        }
        if ($passwordFile === null || $passwordFile === '') {
            throw new UsageException('--password-file is required. Do not pass passwords as argv.');
        }
        if (!is_readable($passwordFile)) {
            throw new UsageException('Password file is not readable.');
        }

        $password = file_get_contents($passwordFile);
        if (!is_string($password)) {
            throw new UsageException('Could not read password file.');
        }
        $password = rtrim($password, "\r\n");
        if ($password === '') {
            throw new UsageException('Password file is empty.');
        }

        $id = $this->users->createUser($login, $email, $password, $level, $fullname);

        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:create', 'data' => array('id' => $id, 'login' => $login), 'errors' => array()));
        } else {
            $output->success('User created: ' . $login . ' (ID ' . $id . ')');
        }

        return ExitCode::SUCCESS;
    }
}
