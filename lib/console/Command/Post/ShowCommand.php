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
 * Shows a post by ID.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Post
 * @license  MIT
 * @version  1.0
 */
final class ShowCommand extends AbstractCommand
{
    /** @var PostWriter */
    private $posts;

    public function __construct(PostWriter $posts) { $this->posts = $posts; }
    public function description(): string { return 'Show a post'; }
    public function usage(): string { return 'post:show <id> [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || !ctype_digit($id) || (int) $id < 1) {
            throw new UsageException('A positive integer post ID is required.');
        }
        $post = $this->posts->find((int) $id);
        if ($post === null) {
            throw new UsageException('Post not found: ' . $id);
        }

        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'post:show', 'data' => $post, 'errors' => array()));
            return ExitCode::SUCCESS;
        }

        $output->table(array('Field', 'Value'), array(
            array('ID', (string) $post['id']),
            array('Title', (string) $post['title']),
            array('Slug', (string) $post['slug']),
            array('Status', (string) $post['status']),
            array('Type', (string) $post['type']),
            array('Author', (string) $post['author']),
        ));

        return ExitCode::SUCCESS;
    }
}
