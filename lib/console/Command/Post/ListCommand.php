<?php

namespace Scriptlog\Console\Command\Post;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\PostReader;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Lists published posts through the CLI-owned PostReader port.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Post
 * @license  MIT
 * @version  1.0
 */
final class ListCommand extends AbstractCommand
{
    /** @var int Default page size. */
    private const DEFAULT_LIMIT = 20;

    /** @var int Maximum page size. */
    private const MAX_LIMIT = 100;

    /** @var PostReader Post reader port. */
    private $posts;

    /**
     * @param PostReader $posts Post reader port
     */
    public function __construct(PostReader $posts)
    {
        $this->posts = $posts;
    }

    /**
     * @return string
     */
    public function description(): string
    {
        return 'List published posts';
    }

    /**
     * @return string
     */
    public function usage(): string
    {
        return 'post:list [--author=N] [--limit=N] [--page=N] [--json]';
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $limit = $this->positiveInt($input->option('limit'), self::DEFAULT_LIMIT);
        $page = $this->positiveInt($input->option('page'), 1);
        $authorOption = $input->option('author');
        $author = ($authorOption !== null && ctype_digit($authorOption)) ? (int) $authorOption : null;

        if ($limit === null || $limit > self::MAX_LIMIT || $page === null) {
            throw new UsageException('--limit must be 1 to ' . self::MAX_LIMIT . ' and --page must be a positive integer.');
        }

        $result = $this->posts->page($limit, $page, $author);
        $data = array(
            'items' => $result['items'],
            'limit' => $limit,
            'page' => $page,
            'total' => $result['total'],
        );

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'post:list',
                'data' => $data,
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        if ($result['items'] === array()) {
            $output->info('No posts found.');

            return ExitCode::SUCCESS;
        }

        $rows = array();
        foreach ($result['items'] as $post) {
            $rows[] = array($post['id'], $post['title'], $post['status'], $post['slug']);
        }
        $output->table(array('ID', 'Title', 'Status', 'Slug'), $rows);

        return ExitCode::SUCCESS;
    }

    /**
     * Parse a positive integer option.
     *
     * @param string|null $value Option value
     * @param int $default Value used when the option is absent
     * @return int|null
     */
    private function positiveInt(?string $value, int $default): ?int
    {
        if ($value === null) {
            return $default;
        }

        if (!ctype_digit($value) || (int) $value < 1) {
            return null;
        }

        return (int) $value;
    }
}
