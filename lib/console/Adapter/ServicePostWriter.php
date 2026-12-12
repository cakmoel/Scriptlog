<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\PostWriter;
use Scriptlog\Service\PostService;

/**
 * Adapts Scriptlog's PostService to the CLI PostWriter port.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class ServicePostWriter implements PostWriter
{
    /** @var PostService */
    private $postService;

    /**
     * @param PostService $postService Post service
     */
    public function __construct(PostService $postService)
    {
        $this->postService = $postService;
    }

    /**
     * @param int $id Post ID
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->postService->grabPost($id);
        if (!is_array($row) || $row === array()) {
            return null;
        }

        return array(
            'id' => (int) ($row['ID'] ?? 0),
            'title' => (string) ($row['post_title'] ?? ''),
            'slug' => (string) ($row['post_slug'] ?? ''),
            'status' => (string) ($row['post_status'] ?? ''),
            'type' => (string) ($row['post_type'] ?? ''),
            'author' => (int) ($row['post_author'] ?? 0),
            'content' => (string) ($row['post_content'] ?? ''),
        );
    }

    /**
     * @param array<string,mixed> $data Post data
     * @return int New post ID
     */
    public function create(array $data): int
    {
        $this->applyData($data);
        $result = $this->postService->addPost();

        return (int) $result;
    }

    /**
     * @param int $id Post ID
     * @param array<string,mixed> $data Post data
     * @return void
     */
    public function update(int $id, array $data): void
    {
        $this->postService->setPostId($id);
        $this->applyData($data);
        $this->postService->modifyPost();
    }

    /**
     * @param int $id Post ID
     * @return void
     */
    public function delete(int $id): void
    {
        $this->postService->setPostId($id);
        $this->postService->removePost();
    }

    /**
     * @param array<string,mixed> $data Post data
     * @return void
     */
    private function applyData(array $data): void
    {
        if (isset($data['author'])) {
            $this->postService->setPostAuthor((string) ((int) $data['author']));
        }
        if (isset($data['title'])) {
            $this->postService->setPostTitle((string) $data['title']);
        }
        if (isset($data['slug'])) {
            $this->postService->setPostSlug((string) $data['slug']);
        }
        if (isset($data['content'])) {
            $this->postService->setPostContent((string) $data['content'], true);
        }
        if (isset($data['summary'])) {
            $this->postService->setMetaDesc((string) $data['summary']);
        }
        if (isset($data['status'])) {
            $this->postService->setPublish((string) $data['status']);
        }
        if (isset($data['visibility'])) {
            $this->postService->setVisibility((string) $data['visibility']);
        }
        if (isset($data['comment'])) {
            $this->postService->setComment((string) $data['comment']);
        }
        if (isset($data['locale'])) {
            $this->postService->setPostLocale((string) $data['locale']);
        }
        if (isset($data['date'])) {
            $this->postService->setPostDate((string) $data['date']);
        }
        if (isset($data['modified'])) {
            $this->postService->setPostModified((string) $data['modified']);
        }
    }
}
