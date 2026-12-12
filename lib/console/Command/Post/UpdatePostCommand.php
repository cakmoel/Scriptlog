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
 * Updates a post.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Post
 * @license  MIT
 * @version  1.0
 */
final class UpdatePostCommand extends AbstractCommand
{
    /** @var PostWriter */
    private $posts;

    public function __construct(PostWriter $posts) { $this->posts = $posts; }
    public function description(): string { return 'Update a post'; }
    public function usage(): string { return 'post:update <id> [--title=] [--content-file=] [--status=] [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $id = $input->argument(0);
        if ($id === null || !ctype_digit($id) || (int) $id < 1) {
            throw new UsageException('A positive integer post ID is required.');
        }
        $data = array('modified' => gmdate('Y-m-d H:i:s'));
        $title = $input->option('title');
        $status = $input->option('status');
        $contentFile = $input->option('content-file');
        if ($title !== null) { $data['title'] = $title; }
        if ($status !== null) { $data['status'] = $status; }
        if ($contentFile !== null) {
            if (!is_readable($contentFile)) {
                throw new UsageException('Content file is not readable.');
            }
            $content = file_get_contents($contentFile);
            if (!is_string($content)) {
                throw new UsageException('Could not read content file.');
            }
            $data['content'] = $content;
        }
        if (count($data) === 1) {
            throw new UsageException('Nothing to update. Provide --title, --content-file, or --status.');
        }

        $this->posts->update((int) $id, $data);
        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'post:update', 'data' => array('id' => (int) $id, 'updated' => true), 'errors' => array()));
        } else {
            $output->success('Post updated: ' . $id);
        }
        return ExitCode::SUCCESS;
    }
}
