<?php

namespace Scriptlog\Controller\Api;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Posts API Controller
 *
 * Handles API requests for blog posts
 *
 * @category  Controller Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Controller\ApiController;
use Scriptlog\Core\ApiAuth;
use Scriptlog\Core\ApiHateoas;
use Scriptlog\Core\ApiResponse;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\CommentDao;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Dao\ApiIdempotencyDao;
use Scriptlog\Dao\PostDao;
use Scriptlog\Dao\TopicDao;
use Scriptlog\Dto\Api\CommentApiDto;
use Scriptlog\Dto\Api\PostApiDto;
use Scriptlog\Service\PostService;

final class PostsApiController extends ApiController
{
    /**
     * @var PostDao
     */
    private $postDao;

    /**
     * @var \Scriptlog\Service\PostService
     */
    private $postService;

    /**
     * @var TopicDao
     */
    private $topicDao;

    /**
     * @var CommentDao
     */
    private $commentDao;

    /**
     * @var MediaDao
     */
    private $mediaDao;

    /**
     * @var Sanitize
     */
    private $sanitizer;

    /**
     * @var ApiHateoas
     */
    private $hateoas;

    /**
     * Constructor
     *
     * All dependencies are optional so ApiRouter can keep building this
     * controller with no arguments; tests pass mocks instead.
     *
     * @param PostDao|null $postDao Data access for posts
     * @param TopicDao|null $topicDao Data access for topics
     * @param CommentDao|null $commentDao Data access for comments
     * @param MediaDao|null $mediaDao Data access for media
     * @param Sanitize|null $sanitizer Input sanitizer
     */
    public function __construct(?PostDao $postDao = null, ?TopicDao $topicDao = null, ?CommentDao $commentDao = null, ?MediaDao $mediaDao = null, ?Sanitize $sanitizer = null)
    {
        $this->requiresAuth = false;

        parent::__construct();

        // Dependencies are injected where the caller can provide them
        $this->postDao = $this->resolve($postDao, PostDao::class);
        $this->topicDao = $this->resolve($topicDao, TopicDao::class);
        $this->commentDao = $this->resolve($commentDao, CommentDao::class);
        $this->mediaDao = $this->resolve($mediaDao, MediaDao::class);
        $this->sanitizer = $this->resolve($sanitizer, Sanitize::class);
        $this->hateoas = new ApiHateoas();
        $this->postService = new PostService($this->postDao, new FormValidator(), $this->sanitizer, $this->topicDao, $this->mediaDao);
    }

    /**
     * Resolve an optional constructor dependency.
     *
     * @param object|null $provided Injected instance or null
     * @param string $class Fallback class name
     * @return object
     */
    private function resolve($provided, $class)
    {
        if ($provided !== null) {
            return $provided;
        }

        return new $class();
    }

    /**
     * Get all published posts (public endpoint)
     *
     * GET /api/v1/posts
     *
     * @param array $params Query parameters (page, per_page, sort_by, sort_order)
     * @return void
     */
    public function index($params = [])
    {
        // This is a public endpoint - no auth required
        // Get pagination
        $pagination = $this->getPagination($params);

        // Get sorting
        $sorting = $this->getSorting($params, ['ID', 'post_date', 'post_modified', 'post_title']);

        try {
            $sortBy = str_replace('`', '', $sorting['sort_by']);
            $sortOrder = $sorting['sort_order'];

            $posts = $this->postService->getPublishedPostsApi(
                $pagination['page'],
                $pagination['per_page'],
                $sortBy,
                $sortOrder
            );

            $total = $this->postService->countPublishedPostsApi();

            // Transform posts for API response
            $transformedPosts = PostApiDto::transformCollection($posts, $this->getAppUrl());

            // Include sorting in the validator so cached bodies are not reused
            // for a different sort order.
            $etag = $this->listEtag($total, $pagination, $sorting);
            ApiResponse::withEtag($etag);

            // Check conditional request
            if (ApiResponse::checkEtagMatch($etag)) {
                ApiResponse::notModified();
                return;
            }

            // Generate HATEOAS pagination links
            $hateoasLinks = $this->hateoas->paginationLinks('posts', $pagination['page'], $pagination['per_page'], $total);

            // Return paginated response with HATEOAS links
            ApiResponse::paginated($transformedPosts, $pagination['page'], $pagination['per_page'], $total, $hateoasLinks);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch posts', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Get a single post by ID (public endpoint)
     *
     * GET /api/v1/posts/{id}
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function show($params = [])
    {
        // This is a public endpoint - no auth required
        $postId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$postId) {
            ApiResponse::badRequest('Post ID is required');
            return;
        }

        try {
            $post = $this->postService->getPublishedPostApi($postId);

            if (!$post) {
                ApiResponse::notFound('Post not found');
                return;
            }

            // Get categories/topics for this post
            $topics = $this->postService->getPostTopicsApi($postId);

            // Generate ETag from post_modified for cache validation
            $etag = md5($post['post_modified'] . $postId);
            ApiResponse::withEtag($etag);
            ApiResponse::withLastModified($post['post_modified']);

            // Check conditional request
            if (ApiResponse::checkEtagMatch($etag) || ApiResponse::checkModifiedSince($post['post_modified'])) {
                ApiResponse::notModified();
                return;
            }

            // Transform post for API response
            $transformedPost = PostApiDto::transform($post, $this->getAppUrl());
            $transformedPost['topics'] = $topics;

            // Get featured image if available
            if ($post['media_id']) {
                $media = $this->postService->getFeaturedMediaApi($post['media_id']);
                if ($media !== null) {
                    $transformedPost['featured_image'] = $this->getAppUrl() . '/public/files/pictures/' . $media['media_filename'];
                }
            }

            // Generate HATEOAS links
            $hateoasLinks = $this->hateoas->postLinks($postId, $post['post_slug']);

            ApiResponse::success($transformedPost, 200, null, $hateoasLinks);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch post', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Get comments for a post (public endpoint)
     *
     * GET /api/v1/posts/{id}/comments
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function comments($params = [])
    {
        // This is a public endpoint - no auth required
        $postId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$postId) {
            ApiResponse::badRequest('Post ID is required');
            return;
        }

        // Get pagination
        $pagination = $this->getPagination($params);

        try {
            $comments = $this->commentDao->findApprovedCommentsPaginated(
                $pagination['per_page'],
                $pagination['offset'],
                'ID',
                'DESC',
                $postId
            );

            $total = $this->commentDao->countApprovedComments($postId);

            $transformedComments = [];

            foreach ($comments as $comment) {
                $c = (array) $comment;
                $transformedComments[] = CommentApiDto::transform($c, $this->getAppUrl());
            }

            $hateoasLinks = $this->hateoas->paginationLinks('posts/' . $postId . '/comments', $pagination['page'], $pagination['per_page'], $total);
            $hateoasLinks['post'] = [
                'href' => $this->hateoas->postLinks($postId)['self']['href'],
                'rel' => 'post',
                'type' => 'GET'
            ];

            ApiResponse::paginated($transformedComments, $pagination['page'], $pagination['per_page'], $total, $hateoasLinks);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch comments', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Create a new post (requires authentication)
     *
     * POST /api/v1/posts
     *
     * @param array $_params Request data
     * @return void
     */
    public function store($_params = [])
    {
        // Require authentication
        $this->requiresAuth = true;

        // Check permission - only administrators and editors can create posts
        if (!$this->hasPermission(['administrator', 'editor', 'author'])) {
            ApiResponse::forbidden('You do not have permission to create posts');
            return;
        }

        // Validate required fields
        $required = ['post_title', 'post_content'];
        $validationErrors = $this->validateRequired($this->requestData, $required);

        if ($validationErrors) {
            ApiResponse::unprocessableEntity('Validation failed', $validationErrors);
            return;
        }

        // Idempotency-Key: replay the original create outcome on safe retries,
        // or reject the retry when the payload differs from the stored one.
        $idempotencyKey = $this->getIdempotencyKey();

        if ($idempotencyKey !== null) {
            $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
            $storedCreateRecord = $this->findIdempotencyRecord($idempotencyKey);
            $action = $this->evaluateIdempotency($storedCreateRecord, $createFingerprint);

            if ($action === 'replay') {
                $this->replayIdempotentCreate($storedCreateRecord, $this->getAppUrl() . '/api/v1/posts/' . (int)$storedCreateRecord['resource_id']);
                return;
            }

            if ($action === 'conflict') {
                ApiResponse::conflict('Idempotency-Key was already used with a different request payload');
                return;
            }
        }

        try {
            $slug = $this->generateSlug($this->requestData['post_title']);
            $userId = ApiAuth::getUserId();

            $postData = [
                'post_author' => $userId,
                'post_date' => date('Y-m-d H:i:s'),
                'post_title' => $this->sanitize($this->requestData['post_title']),
                'post_slug' => $slug,
                'post_content' => $this->requestData['post_content'],
                'post_summary' => isset($this->requestData['post_summary']) ? $this->sanitize($this->requestData['post_summary']) : null,
                'post_status' => isset($this->requestData['post_status']) ? $this->requestData['post_status'] : 'draft',
                'post_visibility' => isset($this->requestData['post_visibility']) ? $this->requestData['post_visibility'] : 'public',
                'post_tags' => isset($this->requestData['post_tags']) ? $this->sanitize($this->requestData['post_tags']) : null,
                'comment_status' => isset($this->requestData['comment_status']) ? $this->requestData['comment_status'] : 'open',
                'post_type' => 'blog'
            ];

            $postId = $this->postService->createPostApi($postData);

            if (isset($this->requestData['topics']) && is_array($this->requestData['topics'])) {
                $this->postService->setPostTopicsApi($postId, $this->requestData['topics']);
            }

            $createdPost = $this->postService->getPostByIdApi($postId);
            $createdPayload = PostApiDto::transform($createdPost, $this->getAppUrl());

            // Persist the create outcome so safe retries can replay it.
            if ($idempotencyKey !== null) {
                $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
                $idempotencyDao = $this->getIdempotencyDao();
                $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
                $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_CREATED, json_encode($createdPayload), $postId);
            }

            ApiResponse::created($createdPayload, 'Post created successfully', $this->hateoas->postLinks($postId, $slug), $this->getAppUrl() . '/api/v1/posts/' . $postId);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to create post', 'CREATE_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Update an existing post (requires authentication)
     *
     * PUT /api/v1/posts/{id}
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function update($params = [])
    {
        // Require authentication
        $this->requiresAuth = true;

        $postId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$postId) {
            ApiResponse::badRequest('Post ID is required');
            return;
        }

        // Check permission
        if (!$this->hasPermission(['administrator', 'editor'])) {
            ApiResponse::forbidden('You do not have permission to update posts');
            return;
        }

        try {
            $post = $this->postService->getPostByIdApi($postId);

            if (!$post) {
                ApiResponse::notFound('Post not found');
                return;
            }

            // Object-level authorization: only administrators may update
            // another user's post. Editors and other roles are limited to
            // posts they authored, mirroring the admin listing scope.
            if (!$this->hasPermission(['administrator'])) {
                $actor = $this->getUser();
                $actorId = (is_array($actor) && isset($actor['ID'])) ? (int) $actor['ID'] : 0;
                $postAuthorId = isset($post['post_author']) ? (int) $post['post_author'] : 0;

                if ($actorId <= 0 || $postAuthorId !== $actorId) {
                    ApiResponse::forbidden('You do not have permission to update this post');
                    return;
                }
            }

            $updateData = [];

            if (isset($this->requestData['post_title'])) {
                $updateData['post_title'] = $this->sanitize($this->requestData['post_title']);
                $updateData['post_slug'] = $this->generateSlug($this->requestData['post_title']);
            }

            if (isset($this->requestData['post_content'])) {
                $updateData['post_content'] = $this->requestData['post_content'];
            }

            if (isset($this->requestData['post_summary'])) {
                $updateData['post_summary'] = $this->sanitize($this->requestData['post_summary']);
            }

            if (isset($this->requestData['post_status'])) {
                $updateData['post_status'] = $this->requestData['post_status'];
            }

            if (isset($this->requestData['post_visibility'])) {
                $updateData['post_visibility'] = $this->requestData['post_visibility'];
            }

            if (isset($this->requestData['post_tags'])) {
                $updateData['post_tags'] = $this->sanitize($this->requestData['post_tags']);
            }

            if (isset($this->requestData['comment_status'])) {
                $updateData['comment_status'] = $this->requestData['comment_status'];
            }

            $updateData['post_modified'] = date('Y-m-d H:i:s');

            $this->postService->updatePostApi($postId, $updateData);

            if (isset($this->requestData['topics']) && is_array($this->requestData['topics'])) {
                $this->postService->setPostTopicsApi($postId, $this->requestData['topics']);
            }

            $updatedPost = $this->postService->getPostByIdApi($postId);

            $updatedPostId = (int)$updatedPost['ID'];
            $updatedSlug = (string)($updatedPost['post_slug'] ?? '');

            ApiResponse::success(
                PostApiDto::transform($updatedPost, $this->getAppUrl()),
                200,
                'Post updated successfully',
                $this->hateoas->postLinks($updatedPostId, $updatedSlug)
            );
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to update post', 'UPDATE_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Delete a post (requires authentication)
     *
     * DELETE /api/v1/posts/{id}
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function destroy($params = [])
    {
        // Require authentication
        $this->requiresAuth = true;

        $postId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$postId) {
            ApiResponse::badRequest('Post ID is required');
            return;
        }

        // Check permission
        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Only administrators can delete posts');
            return;
        }

        // Idempotency-Key: replay a previously applied delete outcome on safe retries.
        $idempotencyKey = $this->getIdempotencyKey();
        $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, ['id' => $postId]);

        if ($idempotencyKey !== null) {
            $storedCreateRecord = $this->findIdempotencyRecord($idempotencyKey);
            $action = $this->evaluateIdempotency($storedCreateRecord, $createFingerprint);

            if ($action === 'replay') {
                $this->replayIdempotentDelete($storedCreateRecord);
                return;
            }

            if ($action === 'conflict') {
                ApiResponse::conflict('Idempotency-Key was already used with a different request payload');
                return;
            }
        }

        try {
            $post = $this->postService->getPostByIdApi($postId);

            if (!$post) {
                ApiResponse::notFound('Post not found');
                return;
            }

            $this->postService->removePostApi($postId);

            // Persist the delete outcome so safe retries can replay it.
            if ($idempotencyKey !== null) {
                $idempotencyDao = $this->getIdempotencyDao();
                $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
                $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_NO_CONTENT, json_encode(['id' => $postId]), $postId);
            }

            ApiResponse::noContent();
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to delete post', 'DELETE_ERROR', $e, __METHOD__);
        }
    }



    /**
     * Generate URL-friendly slug
     *
     * @param string $title
     * @return string
     */
    private function generateSlug($title)
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9-]+/', '-', $title), " \n\r\t\v\x00"));
        return preg_replace('/-+/', '-', $slug);
    }
}
