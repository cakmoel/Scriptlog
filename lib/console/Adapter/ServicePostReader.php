<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\PostReader;
use Scriptlog\Service\PostService;

/**
 * Adapts the first-party PostService to the CLI PostReader port.
 *
 * Uses the paginated API so a large tbl_posts never enters memory.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class ServicePostReader implements PostReader
{
    /** @var PostService First-party post service. */
    private $postService;

    /**
     * @param PostService $postService First-party post service
     */
    public function __construct(PostService $postService)
    {
        $this->postService = $postService;
    }

    /**
     * Return one paginated page of published posts.
     *
     * @param int $limit Items per page, 1 to 100
     * @param int $page One-based page number
     * @param int|null $author Optional author filter
     * @return array{items:array<int, array{id:int,title:string,status:string,slug:string}>,total:int}
     */
    public function page(int $limit, int $page, ?int $author = null): array
    {
        $rows = $this->postService->getPublishedPostsApi($page, $limit, 'ID', 'DESC', $author);
        $total = $this->postService->countPublishedPostsApi($author);
        $items = array();

        foreach ($rows as $post) {
            $items[] = array(
                'id' => (int) $post['ID'],
                'title' => (string) $post['post_title'],
                'status' => (string) $post['post_status'],
                'slug' => (string) $post['post_slug'],
            );
        }

        return array('items' => $items, 'total' => (int) $total);
    }
}
