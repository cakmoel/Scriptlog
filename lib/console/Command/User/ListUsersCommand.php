<?php

namespace Scriptlog\Console\Command\User;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\UserWriter;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Lists users.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\User
 * @license  MIT
 * @version  1.0
 */
final class ListUsersCommand extends AbstractCommand
{
    /** @var UserWriter */
    private $users;

    /**
     * @param UserWriter $users User port
     */
    public function __construct(UserWriter $users)
    {
        $this->users = $users;
    }

    public function description(): string
    {
        return 'List users';
    }

    public function usage(): string
    {
        return 'user:list [--limit=N] [--json]';
    }

    protected function handle(Input $input, Output $output): int
    {
        $limit = $input->option('limit');
        $max = 100;
        if ($limit !== null && (!ctype_digit($limit) || (int) $limit < 1 || (int) $limit > $max)) {
            throw new \InvalidArgumentException('--limit must be an integer between 1 and 100.');
        }
        $limitValue = $limit === null ? 20 : (int) $limit;

        $rows = $this->users->listUsers('ID');
        $rows = array_slice($rows, 0, $limitValue);
        $items = array();
        foreach ($rows as $row) {
            $items[] = array(
                'id' => (int) $row['id'],
                'login' => (string) $row['login'],
                'email' => (string) $row['email'],
                'level' => (string) $row['level'],
                'banned' => (int) $row['banned'],
            );
        }

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'user:list',
                'data' => array('items' => $items, 'limit' => $limitValue),
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        $table = array();
        foreach ($items as $item) {
            $table[] = array((string) $item['id'], $item['login'], $item['email'], $item['level'], $item['banned'] ? 'yes' : 'no');
        }
        $output->table(array('ID', 'Login', 'Email', 'Level', 'Banned'), $table);

        return ExitCode::SUCCESS;
    }
}
