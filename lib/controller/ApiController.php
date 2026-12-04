<?php

namespace Scriptlog\Controller;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * API Base Controller
 *
 * Base controller for all API controllers
 * Provides common functionality for request handling, validation, and authentication
 *
 * @category  Controller Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Core\ApiAuth;
use Scriptlog\Core\ApiHelper;
use Scriptlog\Core\ApiHateoas;
use Scriptlog\Core\ApiResponse;
use Scriptlog\Dao\ApiIdempotencyDao;

class ApiController
{
    /**
     * API contract version reported by the service descriptor.
     *
     * Must stay in sync with `info.version` in openapi.json (asserted by
     * ApiEntryPointTest::testRuntimeVersionMatchesOpenApiSpecification()).
     *
     * @var string
     */
    public const API_VERSION = '1.1.2';

    /**
     * HTTP methods that accept an Idempotency-Key (idempotent writes).
     *
     * @var array
     */
    private const IDEMPOTENCY_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * @var array Request data (GET, POST, PUT, PATCH)
     */
    protected $requestData = [];

    /**
     * @var array Query parameters
     */
    protected $queryParams = [];

    /**
     * @var string HTTP method
     */
    protected $method = 'GET';

    /**
     * @var array Request headers
     *
     * @psalm-suppress PossiblyUnusedProperty
     */
    protected $headers = [];

    /**
     * @var bool|array Required authentication for endpoints
     */
    protected $requiresAuth = true;

    /**
     * Idempotency replay-state DAO for the current request (lazily created).
     *
     * @var \Scriptlog\Dao\ApiIdempotencyDao|null
     */
    private $idempotencyDao = null;

    /**
     * Constructor
     */
    public function __construct()
    {
        // Get request method
        $this->method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Get request headers
        $this->headers = $this->getHeaders();

        // Validate Content-Type for write requests (sends 415 on mismatch)
        $this->validateContentType();

        // Get request data based on method
        $this->requestData = $this->getRequestData();

        // Attempt authentication (also runs for public controllers so that
        // API-key/Bearer identity is available to actions that guard with
        // hasPermission(); authenticate() only enforces 401/CSRF when
        // requiresAuth is true)
        $this->authenticate();
    }

    /**
     * Get request headers
     *
     * @return array
     */
    protected function getHeaders()
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $header = str_replace(' ', '-', ucwords(str_replace('_', ' ', strtolower(substr($key, 5)))));
                $headers[$header] = $value;
            }
        }

        return $headers;
    }

    /**
     * Get the validated Idempotency-Key for the current mutating request.
     *
     * Reads the normalized `Idempotency-Key` request header, trims the value
     * and rejects blank or over-long keys. Read-only methods never expose a
     * key so idempotency machinery is only engaged on writes.
     *
     * @return string|null Normalized idempotency key, or null when unavailable
     */
    public function getIdempotencyKey()
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!in_array($method, self::IDEMPOTENCY_METHODS, true)) {
            return null;
        }

        $rawKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
        $key = trim($rawKey, " \n\r\t\v\x00");

        if ($key === '' || strlen($key) > ApiResponse::IDEMPOTENCY_MAX_KEY_LENGTH) {
            return null;
        }

        return $key;
    }

    /**
     * Get the authenticated user ID used as the idempotency replay scope.
     *
     * Anonymous writes (public comment submission, GDPR consent) are scoped
     * to user id 0.
     *
     * @return int User ID, or 0 when the caller is anonymous
     */
    public function getIdempotencyUserId(): int
    {
        $user = $this->getUser();

        if (is_array($user) && isset($user['ID'])) {
            return (int)$user['ID'];
        }

        return 0;
    }

    /**
     * Find the stored idempotency replay state for a key within the user scope.
     *
     * @param string $idempotencyKey Normalized Idempotency-Key value
     * @return array|null Stored replay record or null when absent
     */
    public function findIdempotencyRecord(string $idempotencyKey): ?array
    {
        if ($idempotencyKey === '') {
            return null;
        }

        // ApiIdempotencyDao::findByUserAndKey() already normalizes PDO's
        // "no row" false return to null, so its documented ?array contract is
        // returned as-is instead of re-checking for false here.
        return $this->getIdempotencyDao()
            ->findByUserAndKey($this->getIdempotencyUserId(), $idempotencyKey);
    }

    /**
     * Evaluate the idempotency action for a write against stored replay state.
     *
     * @param array|null $stored Stored replay record, or null when none exists
     * @param string $requestFingerprint Fingerprint of the current write
     * @return string Idempotency action: 'new', 'replay', or 'conflict'
     */
    public function evaluateIdempotency(?array $stored, string $requestFingerprint): string
    {
        if ($stored === null) {
            return 'new';
        }

        if ((string)$stored['request_fingerprint'] === $requestFingerprint) {
            return 'replay';
        }

        return 'conflict';
    }

    /**
     * Replay a stored idempotent create outcome without re-executing the write.
     *
     * Sends the originally recorded response status/body and restores the
     * create Location header when the stored outcome was a 201. Stored bodies
     * predating the HATEOAS response contract are normalized into the standard
     * envelope so every successful create response carries `_links`.
     *
     * @param array $stored Stored idempotency replay record
     * @param string|null $locationUrl Location URL to restore for create outcomes
     * @return void
     */
    public function replayIdempotentCreate(array $stored, ?string $locationUrl = null): void
    {
        $statusCode = (int)($stored['response_code'] ?? ApiResponse::HTTP_CREATED);

        if ($statusCode === ApiResponse::HTTP_NO_CONTENT) {
            ApiResponse::noContent();
            return;
        }

        http_response_code($statusCode);

        if ($statusCode === ApiResponse::HTTP_CREATED && $locationUrl !== null) {
            header('Location: ' . $locationUrl);
        }

        $responseBody = (string)($stored['response_body'] ?? '');
        if ($responseBody !== '') {
            $responseBody = $this->addReplayLinks($responseBody, $statusCode);
            header('Content-Type: application/json; charset=utf-8');
            echo $responseBody;
            exit;
        }

        ApiResponse::success(
            ['id' => (int)$stored['resource_id']],
            $statusCode,
            'Resource created successfully',
            (new ApiHateoas($this->getAppUrl()))->rootLinks(),
            ApiResponse::CACHE_TTL
        );
    }

    /**
     * Add HATEOAS links to a stored replay body when they are absent.
     *
     * @param string $responseBody Stored JSON response body
     * @param int $statusCode Original response status
     * @return string JSON body carrying a `_links` object
     */
    private function addReplayLinks(string $responseBody, int $statusCode): string
    {
        $decoded = json_decode($responseBody, true);

        if (!is_array($decoded)) {
            return $responseBody;
        }

        $links = (new ApiHateoas($this->getAppUrl()))->rootLinks();

        if (isset($decoded['_links'])) {
            return $responseBody;
        }

        if (isset($decoded['success'])) {
            $decoded['_links'] = $links;
        } else {
            $decoded = [
                'success' => true,
                'status' => $statusCode,
                'message' => 'Resource created successfully',
                'data' => $decoded,
                '_links' => $links
            ];
        }

        $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? $responseBody : $encoded;
    }

    /**
     * Replay a stored idempotent delete outcome without re-executing the delete.
     *
     * Successful deletes record a 204 outcome; safe retries replay that outcome
     * instead of hitting the database again.
     *
     * @param array $stored Stored replay record
     * @return void
     */
    public function replayIdempotentDelete(array $stored): void
    {
        $statusCode = (int)($stored['response_code'] ?? ApiResponse::HTTP_NO_CONTENT);

        if ($statusCode === ApiResponse::HTTP_NO_CONTENT) {
            ApiResponse::noContent();
            return;
        }

        ApiResponse::success(['id' => (int)$stored['resource_id']], $statusCode, 'Resource deleted successfully', [], ApiResponse::CACHE_TTL);
    }

    /**
     * Get the idempotency replay-state DAO for the current request.
     *
     * @return ApiIdempotencyDao
     */
    protected function getIdempotencyDao(): ApiIdempotencyDao
    {
        if ($this->idempotencyDao === null) {
            $this->idempotencyDao = new ApiIdempotencyDao();
        }

        return $this->idempotencyDao;
    }

    /**
     * Get request data based on HTTP method
     *
     * @return array
     */
    protected function getRequestData()
    {
        $data = [];

        switch ($this->method) {
            case 'GET':
                $data = $_GET;
                break;

            case 'POST':
                $data = $_POST;
                // Also check for JSON body
                $jsonData = $this->getJsonBody();
                if ($jsonData) {
                    $data = array_merge($data, $jsonData);
                }
                break;

            case 'PUT':
            case 'PATCH':
            case 'DELETE':
                // For PUT/PATCH/DELETE, data comes from:
                // 1. JSON body
                // 2. Form data
                $jsonData = $this->getJsonBody();
                if ($jsonData) {
                    $data = $jsonData;
                    break;
                }
                parse_str(file_get_contents('php://input'), $data);
                $data = array_merge($_POST, $data);
                break;
        }

        return $data;
    }

    /**
     * Validate Content-Type for write requests
     *
     * Enforces application/json Content-Type for POST, PUT, PATCH, DELETE
     * when a Content-Type header is present and is not a supported form type.
     * Sends 415 Unsupported Media Type response on mismatch.
     *
     * Override in child controllers (e.g., MediaApiController for uploads)
     * to permit multipart/form-data.
     *
     * @return void
     */
    protected function validateContentType()
    {
        $writeMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        if (!in_array($this->method, $writeMethods)) {
            return;
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        // No Content-Type header — accept (BC with existing clients)
        if (empty($contentType)) {
            return;
        }

        $allowedTypes = [
            'application/json',
            'application/x-www-form-urlencoded',
        ];

        foreach ($allowedTypes as $allowed) {
            if (strpos($contentType, $allowed) !== false) {
                return;
            }
        }

        ApiResponse::unsupportedMediaType(
            'Content-Type must be application/json for API write requests. Received: ' . $contentType
        );
    }

    /**
     * Get JSON body from request
     *
     * @return array|null
     */
    protected function getJsonBody()
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (strpos($contentType, 'application/json') !== false) {
            $json = file_get_contents('php://input');
            $data = json_decode($json, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                return $data;
            }
        }

        return null;
    }

    /**
     * Authenticate the request
     *
     * @return void
     */
    protected function authenticate()
    {
        // Attempt authentication
        ApiAuth::authenticate();

        // If authentication is required but failed, send 401
        if ($this->requiresAuth && !ApiAuth::isAuthenticated()) {
            ApiResponse::unauthorized('Authentication required. Please provide a valid API key or Bearer token.');
        }

        // CSRF protection: only enforce for write methods on auth-required endpoints
        // when the request is NOT using API-key/Bearer-token auth
        $writeMethods = ['POST', 'PUT', 'DELETE', 'PATCH'];
        if ($this->requiresAuth && in_array($this->method, $writeMethods)) {
            ApiAuth::validateCsrfForWrite();
        }
    }

    /**
     * Check if user is authenticated
     *
     * @return bool
     */
    protected function isAuthenticated()
    {
        return ApiAuth::isAuthenticated();
    }

    /**
     * Get authenticated user
     *
     * @return array|null
     *
     * @psalm-suppress PossiblyUnusedMethod
     */
    protected function getUser()
    {
        return ApiAuth::getUser();
    }

    /**
     * Check if user has permission
     *
     * @param string|array $requiredLevels
     * @return bool
     */
    protected function hasPermission($requiredLevels)
    {
        return ApiAuth::hasPermission($requiredLevels);
    }

    /**
     * Validate required fields
     *
     * @param array $data Data to validate
     * @param array $required Required fields
     * @return array|null Validation errors or null if valid
     */
    protected function validateRequired($data, $required)
    {
        $errors = [];

        foreach ($required as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                $errors[] = [
                    'field' => $field,
                    'message' => 'The ' . $field . ' field is required'
                ];
            }
        }

        return empty($errors) ? null : $errors;
    }

    /**
     * Validate email format
     *
     * @param string $email
     * @return bool
     */
    protected function validateEmail($email)
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Get application URL from config
     *
     * @return string
     */
    protected function getAppUrl()
    {
        return ApiHelper::getAppUrl();
    }

    /**
     * Sanitize string input
     *
     * @param array|string $value
     * @return array|string
     */
    protected function sanitize($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'sanitize'], $value);
        }

        return htmlspecialchars(strip_tags(trim($value, " \n\r\t\v\x00")), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Get pagination parameters
     *
     * @param array $params Query parameters
     * @return array
     */
    protected function getPagination($params)
    {
        $page = isset($params['page']) ? max(1, (int)$params['page']) : 1;
        $perPage = isset($params['per_page']) ? min(max(1, (int)$params['per_page']), 100) : 10;
        $offset = ($page - 1) * $perPage;

        return [
            'page' => $page,
            'per_page' => $perPage,
            'offset' => $offset
        ];
    }

    /**
     * Get sorting parameters
     *
     * @param array $params Query parameters
     * @param array $allowedFields Allowed sort fields
     * @return array
     */
    protected function getSorting($params, $allowedFields = [])
    {
        $sortBy = 'ID';
        $sortOrder = 'DESC';

        if (isset($params['sort_by']) && !empty($allowedFields)) {
            $sortBy = in_array($params['sort_by'], $allowedFields) ? $params['sort_by'] : 'ID';
        }

        if (isset($params['sort_order'])) {
            $sortOrder = strtoupper($params['sort_order']) === 'ASC' ? 'ASC' : 'DESC';
        }

        return [
            'sort_by' => '`' . $sortBy . '`',
            'sort_order' => $sortOrder
        ];
    }

    /**
     * Build an ETag for a list representation.
     *
     * The validator includes pagination, sorting and any representation
     * filters so a cached body is never reused for a different query.
     *
     * @param int $total Total number of matching items
     * @param array{page: int|string, per_page: int|string} $pagination Pagination parameters
     * @param array{sort_by: string, sort_order: string} $sorting Sorting parameters
     * @param array<int, mixed> $filters Additional representation filters (optional)
     * @return string MD5 validator, safe for ApiResponse::withEtag()
     */
    protected function listEtag($total, array $pagination, array $sorting, array $filters = [])
    {
        $parts = [
            (string)$total,
            (string)$pagination['page'],
            (string)$pagination['per_page'],
            (string)str_replace('`', '', $sorting['sort_by']),
            (string)$sorting['sort_order']
        ];

        foreach ($filters as $filter) {
            $parts[] = (string)$filter;
        }

        return md5(implode('_', $parts));
    }

    /**
     * API info endpoint
     *
     * @return void
     *
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function info()
    {
        $hateoas = new ApiHateoas();

        $apiInfo = [
            'name' => 'Blogware RESTful API',
            'version' => self::API_VERSION,
            'description' => 'RESTful API for Blogware content management system',
            'base_url' => '/api/v1',
            'authentication' => [
                'type' => 'API Key or Bearer Token',
                'header' => 'X-API-Key or Authorization: Bearer <token>',
                'required' => $this->requiresAuth
            ],
            'endpoints' => [
                'posts' => [
                    'GET /api/v1/posts' => 'List all published posts (paginated)',
                    'GET /api/v1/posts/{id}' => 'Get a single post by ID',
                    'GET /api/v1/posts/{id}/comments' => 'Get comments for a post',
                    'POST /api/v1/posts' => 'Create a new post (requires auth)',
                    'PUT /api/v1/posts/{id}' => 'Update a post (requires auth)',
                    'DELETE /api/v1/posts/{id}' => 'Delete a post (requires auth)'
                ],
                'categories' => [
                    'GET /api/v1/categories' => 'List all categories',
                    'GET /api/v1/categories/{id}' => 'Get a single category',
                    'GET /api/v1/categories/{id}/posts' => 'Get posts in a category',
                    'POST /api/v1/categories' => 'Create a category (requires auth)',
                    'PUT /api/v1/categories/{id}' => 'Update a category (requires auth)',
                    'DELETE /api/v1/categories/{id}' => 'Delete a category (requires auth)'
                ],
                'comments' => [
                    'GET /api/v1/comments' => 'List all approved comments',
                    'GET /api/v1/comments/{id}' => 'Get a single comment',
                    'POST /api/v1/comments' => 'Create a new comment',
                    'PUT /api/v1/comments/{id}' => 'Update a comment (requires auth)',
                    'DELETE /api/v1/comments/{id}' => 'Delete a comment (requires auth)'
                ],
                'archives' => [
                    'GET /api/v1/archives' => 'List available archive dates',
                    'GET /api/v1/archives/{year}' => 'Get posts from a specific year',
                    'GET /api/v1/archives/{year}/{month}' => 'Get posts from a specific month'
                ]
            ],
            'pagination' => [
                'parameters' => [
                    'page' => 'Page number (default: 1)',
                    'per_page' => 'Items per page (default: 10, max: 100)'
                ]
            ],
            'sorting' => [
                'parameters' => [
                    'sort_by' => 'Field to sort by',
                    'sort_order' => 'ASC or DESC'
                ]
            ],
            'rate_limiting' => [
                'read_limit' => '60 requests per minute',
                'write_limit' => '20 requests per minute',
                'headers' => [
                    'X-RateLimit-Limit' => 'Maximum requests per window',
                    'X-RateLimit-Remaining' => 'Remaining requests in current window',
                    'X-RateLimit-Reset' => 'Unix timestamp when the rate limit resets'
                ]
            ],
            'hypermedia' => [
                'type' => 'HATEOAS (Hypermedia as the Engine of Application State)',
                'description' => 'All responses include _links for discoverable navigation',
                'standard' => 'RFC 5988 (Web Linking)'
            ]
        ];

        ApiResponse::success($apiInfo, 200, 'Welcome to Blogware RESTful API', $hateoas->rootLinks());
    }
}
