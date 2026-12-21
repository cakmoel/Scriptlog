<?php

namespace Scriptlog\Console\Command\Post;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\PostWriter;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Deletes a post.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Post
 * @license  MIT
 * @version  1.0
 */
final class DeletePostCommand extends AbstractCommand
{
    /** @var PostWriter */
    private $posts;

    /**
     * Create a new instance.
     *
     * @param \Scriptlog\Console\Contract\PostWriter $posts posts
     * @return void
     */
    public function __construct(PostWriter $posts) { $this->posts = $posts; }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::description()
     */
    public function description(): string { return 'Delete a post'; }
    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\Command::usage()
     */
    public function usage(): string { return 'post:delete <id> [--force] [--dry-run] [--json]'; }

    /**
     * {@inheritDoc}
     *
     * @see Scriptlog\Console\AbstractCommand::handle()
     */
    protected function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || !ctype_digit($id) || (int) $id < 1) {
            throw new UsageException('A positive integer post ID is required.');
        }
        $postId = (int) $id;
        if ($input->hasOption('dry-run')) {
            $output->line('Dry run: would delete post ID ' . $postId . '.');
            return ExitCode::SUCCESS;
        }
        if (!$this->isConfirmed($input)) {
            throw new UsageException('Refusing to delete without --force. Use --dry-run to preview.');
        }
        $this->posts->delete($postId);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'post:delete', 'data' => array('id' => $postId, 'deleted' => true), 'errors' => array()));
        } else {
            $output->success('Post deleted: ' . $postId);
        }
        return ExitCode::SUCCESS;
    }
}
