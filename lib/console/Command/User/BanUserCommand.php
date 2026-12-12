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
 * Bans or unbans a user.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\User
 * @license  MIT
 * @version  1.0
 */
final class BanUserCommand extends AbstractCommand
{
    /** @var UserWriter */
    private $users;

    public function __construct(UserWriter $users) { $this->users = $users; }
    public function description(): string { return 'Ban or unban a user'; }
    public function usage(): string { return 'user:ban <id> [--on|--off] [--force] [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || !ctype_digit($id) || (int) $id < 1) {
            throw new UsageException('A positive integer user ID is required.');
        }
        if ($input->hasOption('on') && $input->hasOption('off')) {
            throw new UsageException('Use either --on or --off, not both.');
        }
        $banned = !$input->hasOption('off');
        if (!$input->hasOption('force') && !$input->hasOption('dry-run')) {
            // allow non-interactive with force only; dry-run is safe
        }
        if ($input->hasOption('dry-run')) {
            $output->line('Dry run: would ' . ($banned ? 'ban' : 'unban') . ' user ID ' . $id . '.');
            return ExitCode::SUCCESS;
        }
        if (!$input->hasOption('force')) {
            throw new UsageException('Refusing to change ban state without --force.');
        }

        $this->users->banUser((int) $id, $banned);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'user:ban', 'data' => array('id' => (int) $id, 'banned' => $banned), 'errors' => array()));
        } else {
            $output->success(($banned ? 'Banned' : 'Unbanned') . ' user ID ' . $id);
        }
        return ExitCode::SUCCESS;
    }
}
