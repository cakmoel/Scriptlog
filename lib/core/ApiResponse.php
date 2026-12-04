<?php

namespace Scriptlog\Core;

// Psalm folds this guard to true because lib/common.php declares SCRIPTLOG;
// it still protects direct HTTP access, where the bootstrap never ran.
/** @psalm-suppress ParadoxicalCondition */
defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * API Response Handler
 *
 * Provides consistent JSON responses for the RESTful API
 * following RFC 9457 Error Response specification
 * and OpenAPI 3.0 standards
 *
 * @category  Core Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.1
 * @since     Since Release 1.0
 *
 */

defined('API_VERSION') || define('API_VERSION', 'v1');

class ApiResponse
{
    /**
     * HTTP Status Codes
     */
    public const HTTP_OK = 200;
    public const HTTP_CREATED = 201;
    public const HTTP_NO_CONTENT = 204;
    public const HTTP_BAD_REQUEST = 400;
    public const HTTP_UNAUTHORIZED = 401;
    public const HTTP_FORBIDDEN = 403;
    public const HTTP_NOT_FOUND = 404;
    public const HTTP_METHOD_NOT_ALLOWED = 405;
    public const HTTP_NOT_ACCEPTABLE = 406;
    public const HTTP_UNSUPPORTED_MEDIA_TYPE = 415;
    public const HTTP_CONFLICT = 409;
    public const HTTP_UNPROCESSABLE_ENTITY = 422;
    public const HTTP_TOO_MANY_REQUESTS = 429;
    public const HTTP_INTERNAL_SERVER_ERROR = 500;
    public const HTTP_SERVICE_UNAVAILABLE = 503;

    /**
     * Rate limiting settings (fallback defaults)
     */
    public const RATE_LIMIT = 60;
    public const RATE_WINDOW = 60;

    /**
     * Name of the Idempotency-Key request header accepted on mutating API
     * operations (safe retry semantics).
     */
    public const IDEMPOTENCY_KEY_HEADER = 'Idempotency-Key';

    /**
     * Maximum accepted Idempotency-Key length in characters. Longer values
     * are treated as absent so the key never reaches fingerprinting.
     */
    public const IDEMPOTENCY_MAX_KEY_LENGTH = 255;

    /**
     * Default cache TTL for GET responses (seconds)
     */
    public const CACHE_TTL = 300;

    /**
     * Track rate limit for current request (used when RateLimiter not available)
     */
    private static $rateLimitRemaining;
    private static $rateLimitReset;
    private static $rateLimitLimit;

    /**
     * Cached headers to be applied during send()
     */
    private static $pendingHeaders = [];

    /**
     * Initialize rate limiting (fallback when RateLimiter class not loaded)
     *
     * @param int $limit
     * @param int $window
     */
    public static function initRateLimit($limit = self::RATE_LIMIT, $window = self::RATE_WINDOW)
    {
        self::$rateLimitLimit = $limit;
        self::$rateLimitRemaining = $limit;
        self::$rateLimitReset = time() + $window;
    }

    /**
     * Set rate limit headers from RateLimiter result or fallback
     *
     * @param array|null $rateResult RateLimiter check result
     */
    public static function setRateLimitHeaders($rateResult = null)
    {
        if ($rateResult !== null) {
            header('X-RateLimit-Limit: ' . $rateResult['limit']);
            header('X-RateLimit-Remaining: ' . $rateResult['remaining']);
            header('X-RateLimit-Reset: ' . $rateResult['reset']);
            if ($rateResult['retry_after'] > 0) {
                header('Retry-After: ' . $rateResult['retry_after']);
            }
            return;
        }

        header('X-RateLimit-Limit: ' . (self::$rateLimitLimit ?? self::RATE_LIMIT));
        header('X-RateLimit-Remaining: ' . self::$rateLimitRemaining);
        header('X-RateLimit-Reset: ' . self::$rateLimitReset);
    }

    /**
     * Queue a header to be sent with the response
     *
     * @param string $header
     * @return void
     */
    public static function withHeader($header)
    {
        self::$pendingHeaders[] = $header;
    }

    /**
     * Set ETag header for cache validation
     *
     * @param string $etag ETag value (will be quoted automatically)
     * @param bool $weak Whether this is a weak validator
     * @return void
     */
    public static function withEtag($etag, $weak = false)
    {
        $quoted = '"' . trim($etag, '"') . '"';
        if ($weak) {
            $quoted = 'W/' . $quoted;
        }
        header('ETag: ' . $quoted);
    }

    /**
     * Set Last-Modified header for cache validation
     *
     * @param string|int $timestamp Unix timestamp or HTTP date string
     * @return void
     */
    public static function withLastModified($timestamp)
    {
        if (is_numeric($timestamp)) {
            $timestamp = gmdate('D, d M Y H:i:s', (int)$timestamp) . ' GMT';
        }
        header('Last-Modified: ' . $timestamp);
    }

    /**
     * Set Location header for redirect or created resource
     *
     * @param string $url
     * @return void
     */
    public static function withLocation($url)
    {
        header('Location: ' . $url);
    }

    /**
     * Check If-None-Match header against provided ETag
     * Returns true if client should use cached version (send 304)
     *
     * @param string $etag Current ETag for the resource
     * @return bool True if 304 should be sent
     */
    public static function checkEtagMatch($etag)
    {
        $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
        if (empty($ifNoneMatch)) {
            return false;
        }

        $etags = array_map('trim', explode(',', $ifNoneMatch));
        $currentEtag = trim($etag, '"');
        $currentEtag = preg_replace('/^W\//', '', $currentEtag);

        foreach ($etags as $clientEtag) {
            $clientEtag = trim($clientEtag);
            $clientEtag = preg_replace('/^W\//', '', $clientEtag);
            $clientEtag = trim($clientEtag, '"');

            if ($clientEtag === $currentEtag || $clientEtag === '*') {
                return true;
            }
        }

        return false;
    }

    /**
     * Check If-Modified-Since header against provided timestamp
     * Returns true if client should use cached version (send 304)
     *
     * @param string|int $timestamp Unix timestamp or HTTP date string
     * @return bool True if 304 should be sent
     */
    public static function checkModifiedSince($timestamp)
    {
        $ifModifiedSince = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';
        if (empty($ifModifiedSince)) {
            return false;
        }

        $sinceTime = strtotime($ifModifiedSince);
        if ($sinceTime === false) {
            return false;
        }

        $resourceTime = is_numeric($timestamp) ? (int)$timestamp : strtotime($timestamp);

        return $sinceTime >= $resourceTime;
    }

    /**
     * Send a 304 Not Modified response
     *
     * @return void
     */
    public static function notModified()
    {
        http_response_code(304);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=' . self::CACHE_TTL);
        self::setRateLimitHeaders($GLOBALS['_api_rate_result'] ?? null);
        exit;
    }

    /**
     * Set cache headers based on HTTP method
     *
     * @param int $statusCode
     * @param int $ttl Cache TTL in seconds (default 300)
     * @return void
     */
    private static function setCacheHeaders($statusCode, $ttl = self::CACHE_TTL)
    {
        if ($statusCode === self::HTTP_NO_CONTENT) {
            header('Cache-Control: no-store');
            return;
        }

        if (in_array($statusCode, [self::HTTP_CREATED, self::HTTP_UNPROCESSABLE_ENTITY, self::HTTP_CONFLICT])) {
            header('Cache-Control: no-store');
            return;
        }

        if ($statusCode >= 400) {
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('Pragma: no-cache');
            header('Expires: 0');
            return;
        }

        header('Cache-Control: public, max-age=' . $ttl);
        header('Vary: Accept, Accept-Encoding, Origin, X-API-Key');
    }

    /**
     * Send a successful JSON response
     *
     * @param mixed $data The data to be encoded as JSON
     * @param int $statusCode HTTP status code (default: 200)
     * @param string $message Optional success message
     * @param array $links Optional HATEOAS links
     * @param int $ttl Cache TTL in seconds
     * @return void
     */
    public static function success($data = null, $statusCode = self::HTTP_OK, $message = null, $links = [], $ttl = self::CACHE_TTL)
    {
        $response = [
            'success' => true,
            'status' => $statusCode,
            'message' => $message,
            'data' => $data
        ];

        if (!empty($links)) {
            $response['_links'] = $links;
        }

        self::send($response, $statusCode, $ttl);
    }

    /**
     * Send a created response (201)
     *
     * @param mixed $data The created resource data
     * @param string $message Optional success message
     * @param array $links Optional HATEOAS links
     * @param string|null $locationUrl Optional Location header URL
     * @return void
     */
    public static function created($data, $message = 'Resource created successfully', $links = [], $locationUrl = null)
    {
        $response = [
            'success' => true,
            'status' => self::HTTP_CREATED,
            'message' => $message,
            'data' => $data
        ];

        if (!empty($links)) {
            $response['_links'] = $links;
        }

        if ($locationUrl !== null) {
            self::withLocation($locationUrl);
        }

        self::send($response, self::HTTP_CREATED);
    }

    /**
     * Send a no content response (204)
     *
     * @return void
     */
    public static function noContent()
    {
        self::send(null, self::HTTP_NO_CONTENT);
    }

    /**
     * Send an error response
     *
     * @param string $message Error message
     * @param int $statusCode HTTP status code
     * @param string $errorCode Optional machine-readable error code
     * @param mixed $errors Optional validation errors array
     * @return void
     */
    public static function error($message, $statusCode = self::HTTP_INTERNAL_SERVER_ERROR, $errorCode = null, $errors = null)
    {
        $response = [
            'success' => false,
            'status' => $statusCode,
            'error' => [
                'code' => $errorCode ?? self::getErrorCode($statusCode),
                'message' => $message
            ]
        ];

        if ($errors !== null) {
            $response['error']['details'] = $errors;
        }

        self::send($response, $statusCode);
    }

    /**
     * Send a 500 response with a fixed client message and server-side exception log.
     *
     * Exception details never enter the response body. They are recorded through
     * error_log() so operators retain the diagnostic information needed to debug
     * the failure.
     *
     * @param string $clientMessage Generic message safe to return to clients
     * @param string|null $errorCode Machine-readable error code
     * @param \Throwable|null $exception Exception to log, if available
     * @param string|null $context Controller/action context for the log entry
     * @return void
     */
    public static function serverError(
        $clientMessage = 'An internal error occurred',
        $errorCode = 'INTERNAL_SERVER_ERROR',
        ?\Throwable $exception = null,
        $context = null
    ) {
        if ($exception !== null) {
            self::logException($exception, $errorCode, $context);
        }

        self::error($clientMessage, self::HTTP_INTERNAL_SERVER_ERROR, $errorCode);
    }

    /**
     * Write API exception details to the server error log.
     *
     * @param \Throwable $exception Exception to record
     * @param string|null $errorCode Machine-readable error code
     * @param string|null $context Controller/action context
     * @return void
     */
    public static function logException(\Throwable $exception, $errorCode = null, $context = null)
    {
        $details = [
            'api_error' => $errorCode === null ? 'INTERNAL_SERVER_ERROR' : $errorCode,
            'context' => $context === null ? 'unknown' : $context,
            'exception' => get_class($exception),
            'code' => $exception->getCode(),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString()
        ];

        $encoded = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            $encoded = sprintf(
                '%s in %s:%d',
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            );
        }

        error_log('[API] ' . $encoded);
    }

    /**
     * Send a 400 Bad Request error
     *
     * @param string $message Error message
     * @param mixed $errors Optional validation errors
     * @return void
     */
    public static function badRequest($message = 'Bad Request', $errors = null)
    {
        self::error($message, self::HTTP_BAD_REQUEST, 'BAD_REQUEST', $errors);
    }

    /**
     * Send a 401 Unauthorized error
     *
     * @param string $message Error message
     * @return void
     */
    public static function unauthorized($message = 'Unauthorized - Authentication required')
    {
        self::error($message, self::HTTP_UNAUTHORIZED, 'UNAUTHORIZED');
    }

    /**
     * Send a 403 Forbidden error
     *
     * @param string $message Error message
     * @return void
     */
    public static function forbidden($message = 'Forbidden - Access denied')
    {
        self::error($message, self::HTTP_FORBIDDEN, 'FORBIDDEN');
    }

    /**
     * Send a 406 Not Acceptable error
     *
     * @param string $message Error message
     * @param array $supportedTypes List of supported content types
     * @return void
     */
    public static function notAcceptable($message = 'Not Acceptable - Requested media type not supported', $supportedTypes = ['application/json'])
    {
        header('Accept: ' . implode(', ', $supportedTypes));
        self::error($message, self::HTTP_NOT_ACCEPTABLE, 'NOT_ACCEPTABLE');
    }

    /**
     * Send a 415 Unsupported Media Type error
     *
     * @param string $message Error message
     * @return void
     */
    public static function unsupportedMediaType($message = 'Unsupported Media Type')
    {
        self::error($message, self::HTTP_UNSUPPORTED_MEDIA_TYPE, 'UNSUPPORTED_MEDIA_TYPE');
    }

    /**
     * Send a 409 Conflict error
     *
     * @param string $message Error message
     * @return void
     */
    public static function conflict($message = 'Conflict - Resource already exists')
    {
        self::error($message, self::HTTP_CONFLICT, 'CONFLICT');
    }

    /**
     * Send a 404 Not Found error
     *
     * @param string $message Error message
     * @return void
     */
    public static function notFound($message = 'Resource not found')
    {
        self::error($message, self::HTTP_NOT_FOUND, 'NOT_FOUND');
    }

    /**
     * Send a 422 Unprocessable Entity error
     *
     * @param string $message Error message
     * @param mixed $errors Validation errors
     * @return void
     */
    public static function unprocessableEntity($message = 'Validation failed', $errors = null)
    {
        self::error($message, self::HTTP_UNPROCESSABLE_ENTITY, 'VALIDATION_ERROR', $errors);
    }

    /**
     * Send a 429 Too Many Requests error
     *
     * @param string $message Error message
     * @param int $retryAfter Seconds until retry
     * @return void
     */
    public static function tooManyRequests($message = 'Too many requests - Please slow down', $retryAfter = 60)
    {
        header('Retry-After: ' . $retryAfter);
        self::error($message, self::HTTP_TOO_MANY_REQUESTS, 'RATE_LIMIT_EXCEEDED');
    }

    /**
     * Send a method not allowed error
     *
     * @param string $message Error message
     * @param string $allowedMethods Comma-separated list of allowed methods
     * @return void
     */
    public static function methodNotAllowed($message = 'Method not allowed', $allowedMethods = 'GET, POST, PUT, DELETE, PATCH, OPTIONS')
    {
        header('Allow: ' . $allowedMethods);
        self::error($message, self::HTTP_METHOD_NOT_ALLOWED, 'METHOD_NOT_ALLOWED');
    }

    /**
     * Send a paginated response with HATEOAS links
     *
     * @param array $data The paginated data
     * @param int $currentPage Current page number
     * @param int $perPage Items per page
     * @param int $totalItems Total number of items
     * @param array $links Optional HATEOAS links
     * @param int $ttl Cache TTL in seconds
     * @return void
     */
    public static function paginated($data, $currentPage, $perPage, $totalItems, $links = [], $ttl = self::CACHE_TTL)
    {
        $totalPages = ceil($totalItems / $perPage);

        $response = [
            'success' => true,
            'status' => self::HTTP_OK,
            'data' => $data,
            'pagination' => [
                'current_page' => (int) $currentPage,
                'per_page' => (int) $perPage,
                'total_items' => (int) $totalItems,
                'total_pages' => (int) $totalPages,
                'has_next_page' => $currentPage < $totalPages,
                'has_previous_page' => $currentPage > 1
            ]
        ];

        if (!empty($links)) {
            $response['_links'] = $links;
        }

        self::send($response, self::HTTP_OK, $ttl);
    }

    /**
     * Validate Accept header against supported types
     * Returns true if request is acceptable
     *
     * @param array $supportedTypes List of supported MIME types
     * @return bool
     */
    public static function validateAccept($supportedTypes = ['application/json', '*/*'])
    {
        $acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '*/*';

        if (empty($acceptHeader) || $acceptHeader === '*/*') {
            return true;
        }

        $acceptedTypes = array_map('trim', explode(',', $acceptHeader));

        foreach ($acceptedTypes as $acceptedType) {
            $type = preg_replace('/;\s*q=[0-9.]+/', '', $acceptedType);

            foreach ($supportedTypes as $supported) {
                if ($type === $supported || $type === '*/*') {
                    return true;
                }

                $acceptedMain = explode('/', $type)[0] ?? '';
                $supportedMain = explode('/', $supported)[0] ?? '';
                if ($acceptedMain === $supportedMain && substr($type, -2) === '/*') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Send raw JSON response
     *
     * @param mixed $data Data to be encoded
     * @param int $statusCode HTTP status code
     * @param int $ttl Cache TTL in seconds
     * @return void
     */
    private static function send($data, $statusCode, $ttl = self::CACHE_TTL)
    {
        http_response_code($statusCode);

        header('Content-Type: application/json; charset=utf-8');

        self::setCacheHeaders($statusCode, $ttl);

        header('X-API-Version: ' . API_VERSION);

        $rateResult = $GLOBALS['_api_rate_result'] ?? null;
        self::setRateLimitHeaders($rateResult);

        if ($statusCode === self::HTTP_METHOD_NOT_ALLOWED) {
            header('Allow: GET, POST, PUT, DELETE, PATCH, OPTIONS');
        }

        if ($data === null) {
            if ($statusCode === self::HTTP_NO_CONTENT) {
                exit;
            }
            echo json_encode(null);
            exit;
        }

        $jsonOptions = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        if (isset($_GET['pretty']) || (defined('APP_DEBUG') && APP_DEBUG === true)) {
            $jsonOptions |= JSON_PRETTY_PRINT;
        }

        echo json_encode($data, $jsonOptions);

        exit;
    }

    /**
     * Get error code from status code
     *
     * @param int $statusCode HTTP status code
     * @return string Machine-readable error code
     */
    private static function getErrorCode($statusCode)
    {
        $errorCodes = [
            self::HTTP_BAD_REQUEST => 'BAD_REQUEST',
            self::HTTP_UNAUTHORIZED => 'UNAUTHORIZED',
            self::HTTP_FORBIDDEN => 'FORBIDDEN',
            self::HTTP_NOT_FOUND => 'NOT_FOUND',
            self::HTTP_METHOD_NOT_ALLOWED => 'METHOD_NOT_ALLOWED',
            self::HTTP_NOT_ACCEPTABLE => 'NOT_ACCEPTABLE',
            self::HTTP_UNSUPPORTED_MEDIA_TYPE => 'UNSUPPORTED_MEDIA_TYPE',
            self::HTTP_CONFLICT => 'CONFLICT',
            self::HTTP_UNPROCESSABLE_ENTITY => 'VALIDATION_ERROR',
            self::HTTP_TOO_MANY_REQUESTS => 'RATE_LIMIT_EXCEEDED',
            self::HTTP_INTERNAL_SERVER_ERROR => 'INTERNAL_SERVER_ERROR',
            self::HTTP_SERVICE_UNAVAILABLE => 'SERVICE_UNAVAILABLE'
        ];

        return $errorCodes[$statusCode] ?? 'UNKNOWN_ERROR';
    }

    /**
     * Set CORS headers for cross-origin requests
     *
     * @param string $origin Allowed origin (default: *)
     * @return void
     */
    public static function setCorsHeaders($origin = '*')
    {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key, X-Requested-With, Idempotency-Key, If-None-Match, If-Modified-Since');
        header('Access-Control-Max-Age: 3600');
        header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, ETag, Last-Modified, Location');
    }
}
