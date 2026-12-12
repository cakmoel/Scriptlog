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
 * Creates a post.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Post
 * @license  MIT
 * @version  1.0
 */
final class CreatePostCommand extends AbstractCommand
{
    /** @var PostWriter */
    private $posts;

    public function __construct(PostWriter $posts) { $this->posts = $posts; }
    public function description(): string { return 'Create a post'; }
    public function usage(): string { return 'post:create --title= --content-file= [--status=] [--author=] [--json]'; }

    protected function handle(Input $input, Output $output): int
    {
        $title = $input->option('title') ?? '';
        $contentFile = $input->option('content-file') ?? '';
        if ($title === '' || $contentFile === '') {
            throw new UsageException('--title and --content-file are required.');
        }
        if (!is_readable($contentFile)) {
            throw new UsageException('Content file is not readable.');
        }
        $content = file_get_contents($contentFile);
        if (!is_string($content)) {
            throw new UsageException('Could not read content file.');
        }

        $id = $this->posts->create(array(
            'title' => $title,
            'content' => $content,
            'status' => $input->option('status') ?? 'draft',
            'visibility' => 'public',
            'comment' => 'open',
            'locale' => 'en',
            'author' => (int) ($input->option('author') ?? 1),
            'date' => gmdate('Y-m-d H:i:s'),
            'summary' => '',
        ));

        if ($input->wantsJson()) {
            $output->json(array('schema' => 'scriptlog-cli/1', 'command' => 'post:create', 'data' => array('id' => $id, 'title' => $title), 'errors' => array()));
        } else {
            $output->success('Post created: ' . $id);
        }
        return ExitCode::SUCCESS;
    }
}
