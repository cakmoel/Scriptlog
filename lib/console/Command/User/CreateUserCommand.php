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
    public function description(): string
    {
        return 'Create a user';
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::usage()
     */
    public function usage(): string
    {
        return 'user:create --login= --email= --level= [--password-file=] [--fullname=] [--json]';
    }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\AbstractCommand::handle()
     */
    protected function handle(Input $input, Output $output): int
    {
        $login = $input->option('login') ?? '';
        $email = $input->option('email') ?? '';
        $level = $input->option('level') ?? 'subscriber';
        $fullname = $input->option('fullname') ?? $login;

        if ($login === '' || $email === '') {
            throw new UsageException('--login and --email are required.');
        }

        $password = $this->secrets->read($input, 'password-file', 'Password: ');

        $id = $this->users->createUser($login, $email, $password, $level, $fullname);

        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:create', 'data' => array('id' => $id, 'login' => $login), 'errors' => array()));
        } else {
            $output->success('User created: ' . $login . ' (ID ' . $id . ')');
        }

        return ExitCode::SUCCESS;
    }
}
