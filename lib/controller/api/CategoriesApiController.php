<?php

namespace Scriptlog\Controller\Api;

// Psalm folds this guard to true because lib/common.php declares SCRIPTLOG;
// it still protects direct HTTP access, where the bootstrap never ran.
/** @psalm-suppress ParadoxicalCondition */
defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Categories API Controller
 *
 * Handles API requests for categories (topics)
 *
 * @category  Controller Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Controller\ApiController;
use Scriptlog\Core\ApiHateoas;
use Scriptlog\Core\ApiResponse;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ApiIdempotencyDao;
use Scriptlog\Dao\TopicDao;
use Scriptlog\Dto\Api\PostApiDto;
use Scriptlog\Dto\Api\TopicApiDto;
use Scriptlog\Service\TopicService;

final class CategoriesApiController extends ApiController
{
    /**
     * @var TopicDao
     */
    private $topicDao;

    /**
     * @var TopicService
     */
    private $topicService;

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
     */
    public function __construct()
    {
        $this->requiresAuth = false;

        parent::__construct();

        // Initialize DAO and services
        $this->topicDao = new TopicDao();
        $this->sanitizer = new Sanitize();
        $this->hateoas = new ApiHateoas();
        $this->topicService = new TopicService($this->topicDao, new FormValidator(), $this->sanitizer);
    }

    /**
     * Get all categories (public endpoint)
     *
     * GET /api/v1/categories
     *
     * @param array $params Query parameters
     * @return void
     */
    public function index($params = [])
    {
        // This is a public endpoint - no auth required
        // Get pagination
        $pagination = $this->getPagination($params);

        // Get sorting
        $sorting = $this->getSorting($params, ['ID', 'topic_title', 'topic_slug']);

        try {
            $sortBy = str_replace('`', '', $sorting['sort_by']);
            $sortOrder = $sorting['sort_order'];

            $topics = $this->topicService->getActiveTopicsApi(
                $pagination['page'],
                $pagination['per_page'],
                $sortBy,
                $sortOrder
            );

            $total = $this->topicService->countActiveTopicsApi();

            // Transform topics
            $transformedTopics = TopicApiDto::transformCollection($topics, $this->getAppUrl());

            // Include sorting in the validator so cached bodies are not reused
            // for a different sort order.
            $etag = $this->listEtag($total, $pagination, $sorting);
            ApiResponse::withEtag($etag);

            if (ApiResponse::checkEtagMatch($etag)) {
                ApiResponse::notModified();
                return;
            }

            // Generate HATEOAS pagination links
            $hateoasLinks = $this->hateoas->paginationLinks('categories', $pagination['page'], $pagination['per_page'], $total);

            ApiResponse::paginated($transformedTopics, $pagination['page'], $pagination['per_page'], $total, $hateoasLinks);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch categories', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Get a single category by ID (public endpoint)
     *
     * GET /api/v1/categories/{id}
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function show($params = [])
    {
        // This is a public endpoint - no auth required
        $topicId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$topicId) {
            ApiResponse::badRequest('Category ID is required');
            return;
        }

        try {
            $topic = $this->topicService->getActiveTopicApi($topicId);

            if (!$topic) {
                ApiResponse::notFound('Category not found');
                return;
            }

            ApiResponse::success(TopicApiDto::transform($topic, $this->getAppUrl()), 200, null, $this->hateoas->categoryLinks($topicId, $topic['topic_slug']));
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch category', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Get posts in a category (public endpoint)
     *
     * GET /api/v1/categories/{id}/posts
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function posts($params = [])
    {
        // This is a public endpoint - no auth required
        $topicId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$topicId) {
            ApiResponse::badRequest('Category ID is required');
            return;
        }

        // Get pagination
        $pagination = $this->getPagination($params);

        // Get sorting
        $sorting = $this->getSorting($params, ['ID', 'post_date', 'post_modified', 'post_title']);

        try {
            $category = $this->topicService->getActiveTopicApi($topicId);

            if (!$category) {
                ApiResponse::notFound('Category not found');
                return;
            }

            $sortBy = str_replace('`', '', $sorting['sort_by']);
            $sortOrder = $sorting['sort_order'];

            $posts = $this->topicService->getPostsByTopicApi(
                $topicId,
                $pagination['page'],
                $pagination['per_page'],
                $sortBy,
                $sortOrder
            );

            $total = $this->topicService->countPostsByTopicApi($topicId);

            // Transform posts
            $transformedPosts = PostApiDto::transformCollection($posts, $this->getAppUrl());

            // Include category info
            $response = [
                'category' => [
                    'id' => (int)$topicId,
                    'title' => $category['topic_title'],
                    'slug' => $category['topic_slug'],
                    '_links' => $this->hateoas->categoryLinks($topicId, $category['topic_slug'])
                ],
                'posts' => $transformedPosts
            ];

            // Generate HATEOAS pagination links
            $hateoasLinks = $this->hateoas->paginationLinks('categories/' . $topicId . '/posts', $pagination['page'], $pagination['per_page'], $total);

            ApiResponse::paginated($response, $pagination['page'], $pagination['per_page'], $total, $hateoasLinks);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch category posts', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Create a new category (requires authentication)
     *
     * POST /api/v1/categories
     *
     * @param array $_params Request data
     * @return void
     */
    public function store($_params = [])
    {
        // Require authentication
        $this->requiresAuth = true;

        // Check permission
        if (!$this->hasPermission(['administrator', 'editor'])) {
            ApiResponse::forbidden('You do not have permission to create categories');
            return;
        }

        // Validate required fields
        $required = ['topic_title'];
        $validationErrors = $this->validateRequired($this->requestData, $required);

        if ($validationErrors) {
            ApiResponse::unprocessableEntity('Validation failed', $validationErrors);
            return;
        }

        try {
            $slug = $this->generateSlug($this->requestData['topic_title']);

            if ($this->topicService->checkTopicSlugExists($slug)) {
                ApiResponse::conflict('A category with this title already exists');
                return;
            }

            $topicId = $this->topicService->createTopicApi([
                'topic_title' => $this->sanitize($this->requestData['topic_title']),
                'topic_slug' => $slug,
                'topic_status' => isset($this->requestData['topic_status']) ? $this->requestData['topic_status'] : 'Y'
            ]);

            $createdTopic = $this->topicService->getTopicApi($topicId);

            ApiResponse::created(TopicApiDto::transform($createdTopic, $this->getAppUrl()), 'Category created successfully', $this->hateoas->categoryLinks($topicId, $slug), $this->getAppUrl() . '/api/v1/categories/' . $topicId);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to create category', 'CREATE_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Update an existing category (requires authentication)
     *
     * PUT /api/v1/categories/{id}
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function update($params = [])
    {
        // Require authentication
        $this->requiresAuth = true;

        $topicId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$topicId) {
            ApiResponse::badRequest('Category ID is required');
            return;
        }

        // Check permission
        if (!$this->hasPermission(['administrator', 'editor'])) {
            ApiResponse::forbidden('You do not have permission to update categories');
            return;
        }

        try {
            $topic = $this->topicService->getTopicApi($topicId);

            if (!$topic) {
                ApiResponse::notFound('Category not found');
                return;
            }

            $updateData = [];

            if (isset($this->requestData['topic_title'])) {
                $updateData['topic_title'] = $this->sanitize($this->requestData['topic_title']);
                $updateData['topic_slug'] = $this->generateSlug($this->requestData['topic_title']);
            }

            if (isset($this->requestData['topic_status'])) {
                $updateData['topic_status'] = in_array($this->requestData['topic_status'], ['Y', 'N']) ? $this->requestData['topic_status'] : 'Y';
            }

            if (empty($updateData)) {
                ApiResponse::badRequest('No fields to update');
                return;
            }

            $this->topicService->updateTopicApi($topicId, $updateData);

            $updatedTopic = $this->topicService->getTopicApi($topicId);

            ApiResponse::success(
                TopicApiDto::transform($updatedTopic, $this->getAppUrl()),
                200,
                'Category updated successfully',
                $this->hateoas->categoryLinks($topicId, (string)($updatedTopic['topic_slug'] ?? ''))
            );
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to update category', 'UPDATE_ERROR', $e, __METHOD__);
        }
    }

    /**
     * Delete a category (requires authentication)
     *
     * DELETE /api/v1/categories/{id}
     *
     * @param array $params Route parameters including 'id'
     * @return void
     */
    public function destroy($params = [])
    {
        // Require authentication
        $this->requiresAuth = true;

        $topicId = isset($params['id']) ? (int)$params['id'] : 0;

        if (!$topicId) {
            ApiResponse::badRequest('Category ID is required');
            return;
        }

        // Check permission
        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Only administrators can delete categories');
            return;
        }

        // Idempotency-Key: replay a previously applied delete outcome on safe retries.
        $idempotencyKey = $this->getIdempotencyKey();
        $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, ['id' => $topicId]);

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
            $topic = $this->topicService->getTopicApi($topicId);

            if (!$topic) {
                ApiResponse::notFound('Category not found');
                return;
            }

            $this->topicService->removeTopicApi($topicId);

            // Persist the delete outcome so safe retries can replay it.
            if ($idempotencyKey !== null) {
                $idempotencyDao = $this->getIdempotencyDao();
                $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
                $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_NO_CONTENT, json_encode(['id' => $topicId]), $topicId);
            }

            ApiResponse::noContent();
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to delete category', 'DELETE_ERROR', $e, __METHOD__);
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
