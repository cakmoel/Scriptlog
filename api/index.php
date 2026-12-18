<?php

/**
 * API Entry Point
 *
 * RESTful API
 *
 * This is the entry point for all API requests.
 * It handles request routing, authentication, and response formatting.
 *
 * API Version: 1.0
 * Base URL: /api/v1/
 *
 * @category  api/index.php
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

// Prevent direct access to API
define('SCRIPTLOG', hash('sha256', 'BLOGWARE_API_ACCESS'));
defined('API_VERSION') || define('API_VERSION', 'v1');
define('API_BASE_PATH', '/api/v1');
if (!defined('SCRIPTLOG_ENTRY_TIER')) {
    define('SCRIPTLOG_ENTRY_TIER', 'api');
}

// Load configuration
$config = [];
if (file_exists(__DIR__ . '/../config.php')) {
    $config = require __DIR__ . '/../config.php';
}

// Set security headers
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
$permPolicy = "Permissions-Policy: accelerometer=(), ambient-light-sensor=(), autoplay=(self), battery=(), camera=(), cross-origin-isolated=(), display-capture=(), document-domain=(), encrypted-media=(self), fullscreen=(self), gamepad=(), geolocation=(), gyroscope=(), interest-cohort=(), magnetometer=(), microphone=(), midi=(), navigation-override=(), payment=(), picture-in-picture=(), publickey-credentials-get=(), screen-wake-lock=(), sync-xhr=(self), usb=(), web-share=(self), xr-spatial-tracking=()";
header($permPolicy);

// Set CORS headers for cross-origin requests
$allowed_origins = !empty($config['api']['allowed_origins']) ? $config['api']['allowed_origins'] : '';
$request_origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed_list = array_filter(array_map('trim', explode(',', $allowed_origins)));

if (in_array($request_origin, $allowed_list, true)) {
    header('Access-Control-Allow-Origin: ' . $request_origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
} elseif (!empty($allowed_list[0])) {
    header('Access-Control-Allow-Origin: ' . $allowed_list[0]);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, QUERY, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key, X-Requested-With, X-CSRF-Token, Idempotency-Key');
header('Access-Control-Max-Age: 3600');
header('Timing-Allow-Origin: *');
header('Link: <' . ($config['app']['url'] ?? '') . '>; rel="preconnect"');
header('Content-Type: application/json');
header('X-API-Version: ' . API_VERSION);

// Set error reporting for API (production should disable this)
error_reporting(0);
ini_set('display_errors', '0');

// Start output buffering for clean JSON responses
ob_start();

// Load required core files
require __DIR__ . '/../lib/main.php';

// lib/main.php exports $app only when config.php is present. Normalize that
// optional dependency here so static analysis sees a defined variable on every
// path; at runtime this is a no-op and the no-config path stays null-safe.
/** @var \Scriptlog\Core\AppContext|null $app Application context exported by the bootstrap */
$app = isset($app) ? $app : null;

// Ensure sessions are properly started for API requests that need authentication
// This is needed for endpoints like media upload which require admin session.
//
// IMPORTANT: lib/main.php -> Bootstrap::createSession() already installs the
// SessionMaker save handler and starts the session. Calling
// session_set_save_handler() again while the session is active raises
// "Session save handler cannot be changed when a session is active", which the
// application error handler promotes to an ErrorException. Because
// MessageLog::exceptionHandler() redirects with a 301 when APP_DEVELOPMENT is
// false, every API request ended up as a 301 loop back to /api/index.php -
// surfacing in the sidebar autocomplete as the generic
// "An error occurred during search. Please try again later." message.
// Only bootstrap the session here when it is genuinely not running.
if (isset($app->sessionMaker) && session_status() !== PHP_SESSION_ACTIVE) {
    // session_save_path() is a setter: the value it returns is the previous
    // save path, which is intentionally discarded here. Psalm's callmap
    // marks it side-effect free, hence the targeted suppression.
    /** @psalm-suppress UnusedFunctionCall */
    session_save_path(resolve_session_save_path());
    session_set_save_handler($app->sessionMaker, true);
    register_shutdown_function('session_write_close');
    if (function_exists('start_session_on_site')) {
        start_session_on_site($app->sessionMaker);
    }
}
// Load required core files.
//
// These are hard dependencies of every API request: a missing file must be a
// fatal error, never a silent skip that later surfaces as "class not found"
// halfway through dispatch. The API entry point is a leaf front controller -
// nothing includes it twice in one request and none of the classes below is
// autoloaded during the lib/main.php bootstrap - so plain require is safe here.
require __DIR__ . '/../lib/core/ApiAuth.php';
require __DIR__ . '/../lib/core/ApiResponse.php';
require __DIR__ . '/../lib/core/ApiRouter.php';
require __DIR__ . '/../lib/controller/ApiController.php';
require __DIR__ . '/../lib/controller/api/PostsApiController.php';
require __DIR__ . '/../lib/controller/api/CategoriesApiController.php';
require __DIR__ . '/../lib/controller/api/CommentsApiController.php';
require __DIR__ . '/../lib/controller/api/ArchivesApiController.php';
require __DIR__ . '/../lib/controller/api/GdprApiController.php';
require __DIR__ . '/../lib/controller/api/LanguagesApiController.php';
require __DIR__ . '/../lib/controller/api/TranslationsApiController.php';
require __DIR__ . '/../lib/controller/api/SearchApiController.php';
require __DIR__ . '/../lib/controller/api/ProtectedPostApiController.php';
require __DIR__ . '/../lib/controller/api/MediaApiController.php';
require __DIR__ . '/../lib/controller/api/QueryApiController.php';
if (!class_exists('RateLimiter', false)) {
    require __DIR__ . '/../lib/utility/rate-limiter.php';
}
require __DIR__ . '/../lib/core/ApiHateoas.php';

// Initialize API
try {
    // Get request method and URI
    $method = $_SERVER['REQUEST_METHOD'];
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    // Normalise the request path relative to the install base before removing
    // the API prefix, so sub-directory installs (/weblog/api/v1/posts) route
    // exactly like root installs (/api/v1/posts).
    if (function_exists('scriptlog_request_path_relative_to_front_controller')) {
        $uri = scriptlog_request_path_relative_to_front_controller(
            $_SERVER['REQUEST_URI'],
            isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/api/index.php',
            dirname(__DIR__)
        );
    }

    // Remove base path from URI
    $uri = str_replace(API_BASE_PATH, '', $uri);
    $uri = trim($uri, '/');

    // Parse query string for pagination and filters
    parse_str(parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY) ?? '', $queryParams);

    // Initialize API Router
    $router = new ApiRouter();

    // Apply rate limiting before dispatching. Settings are optional: a failed
    // lookup keeps the safe defaults below and is logged for operators.
    $defaults = [
        'enabled' => true,
        'read' => ApiResponse::RATE_LIMIT,
        'write' => 20
    ];

    try {
        $configService = $app->configService ?? null;

        if ($configService === null || !method_exists($configService, 'getApiRateLimitSettings')) {
            throw new \RuntimeException('API rate-limit settings service is unavailable');
        }

        $settings = $configService->getApiRateLimitSettings($defaults);
    } catch (\Throwable $e) {
        ApiResponse::logException($e, 'RATE_LIMIT_SETTINGS_FALLBACK', 'api/index.php rate-limit settings');
        $settings = $defaults;
    }

    $rateLimitEnabled = $settings['enabled'];
    $readLimit = $settings['read'];
    $writeLimit = $settings['write'];

    if ($rateLimitEnabled) {
        $rateLimiter = new \Scriptlog\Core\RateLimiter();

        // Verified API keys get their own bucket; arbitrary header values and
        // unauthenticated callers fall back to IP-based accounting.
        $rateKey = \Scriptlog\Core\ApiAuth::getRateLimitIdentity();

        // Use stricter limits for write operations (QUERY is safe/idempotent per RFC 10008)
        if (in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'])) {
            $rateResult = $rateLimiter->check($rateKey, $writeLimit, ApiResponse::RATE_WINDOW, 'write');
        } else {
            $rateResult = $rateLimiter->check($rateKey, $readLimit, ApiResponse::RATE_WINDOW, 'read');
        }

        // Store rate result for response headers BEFORE the rejection
        // check: tooManyRequests() exits via ApiResponse::send(), so
        // assigning after the check would leave the 429 response with
        // empty rate-limit headers.
        $GLOBALS['_api_rate_result'] = $rateResult;

        if (!$rateResult['allowed']) {
            ApiResponse::tooManyRequests('Rate limit exceeded. Please slow down.', $rateResult['retry_after']);
        }
    }

    // Register API routes
    // Posts API
    $router->get('posts', 'PostsApiController@index');
    $router->get('posts/(?P<id>[0-9]+)', 'PostsApiController@show');
    $router->get('posts/(?P<id>[0-9]+)/comments', 'PostsApiController@comments');
    $router->post('posts', 'PostsApiController@store');
    $router->put('posts/(?P<id>[0-9]+)', 'PostsApiController@update');
    $router->patch('posts/(?P<id>[0-9]+)', 'PostsApiController@update');
    $router->delete('posts/(?P<id>[0-9]+)', 'PostsApiController@destroy');

    // Protected Post API
    $router->post('posts/(?P<id>[0-9]+)/unlock', 'ProtectedPostApiController@unlock');
    $router->post('posts/(?P<id>[0-9]+)/verify', 'ProtectedPostApiController@verify');

    // Media API (for SummerNote image upload)
    $router->post('media/upload', 'MediaApiController@upload');

    // Categories/Topics API
    $router->get('categories', 'CategoriesApiController@index');
    $router->get('categories/(?P<id>[0-9]+)', 'CategoriesApiController@show');
    $router->get('categories/(?P<id>[0-9]+)/posts', 'CategoriesApiController@posts');
    $router->post('categories', 'CategoriesApiController@store');
    $router->put('categories/(?P<id>[0-9]+)', 'CategoriesApiController@update');
    $router->patch('categories/(?P<id>[0-9]+)', 'CategoriesApiController@update');
    $router->delete('categories/(?P<id>[0-9]+)', 'CategoriesApiController@destroy');

    // Comments API
    $router->get('comments', 'CommentsApiController@index');
    $router->get('comments/(?P<id>[0-9]+)', 'CommentsApiController@show');
    $router->post('comments', 'CommentsApiController@store');
    $router->put('comments/(?P<id>[0-9]+)', 'CommentsApiController@update');
    $router->patch('comments/(?P<id>[0-9]+)', 'CommentsApiController@update');
    $router->delete('comments/(?P<id>[0-9]+)', 'CommentsApiController@destroy');

    // Archives API
    $router->get('archives', 'ArchivesApiController@index');
    $router->get('archives/(?P<year>[0-9]{4})', 'ArchivesApiController@year');
    $router->get('archives/(?P<year>[0-9]{4})/(?P<month>[0-9]{2})', 'ArchivesApiController@month');

    // Search API
    $router->get('search', 'SearchApiController@index');
    $router->get('search/posts', 'SearchApiController@posts');
    $router->get('search/pages', 'SearchApiController@pages');

    // GDPR API
    $router->post('gdpr/consent', 'GdprApiController@consent');
    $router->get('gdpr/consent', 'GdprApiController@getConsentStatus');

    // Query API (RFC 10008 — safe, idempotent query method)
    $router->query('query', 'QueryApiController@index');
    $router->query('query/posts', 'QueryApiController@posts');
    $router->query('query/pages', 'QueryApiController@pages');

    // Languages API
    $router->get('languages', 'LanguagesApiController@index');
    $router->get('languages/active', 'LanguagesApiController@index');
    $router->get('languages/default', 'LanguagesApiController@default');
    $router->get('languages/(?P<code>[a-z]{2})', 'LanguagesApiController@show');
    $router->post('languages', 'LanguagesApiController@store');
    $router->put('languages/(?P<code>[a-z]{2})', 'LanguagesApiController@update');
    $router->patch('languages/(?P<code>[a-z]{2})', 'LanguagesApiController@update');
    $router->delete('languages/(?P<code>[a-z]{2})', 'LanguagesApiController@destroy');
    $router->put('languages/(?P<code>[a-z]{2})/default', 'LanguagesApiController@setDefault');
    $router->patch('languages/(?P<code>[a-z]{2})/default', 'LanguagesApiController@setDefault');

    // Translations API
    $router->get('translations/(?P<code>[a-z]{2})', 'TranslationsApiController@index');
    $router->get('translations/(?P<code>[a-z]{2})/export', 'TranslationsApiController@export');
    $router->get('translations/(?P<code>[a-z]{2})/(?P<key>[a-zA-Z0-9._-]+)', 'TranslationsApiController@show');
    $router->post('translations/(?P<code>[a-z]{2})', 'TranslationsApiController@store');
    $router->put('translations/(?P<id>[0-9]+)', 'TranslationsApiController@update');
    $router->patch('translations/(?P<id>[0-9]+)', 'TranslationsApiController@update');
    $router->delete('translations/(?P<id>[0-9]+)', 'TranslationsApiController@destroy');
    $router->post('translations/(?P<code>[a-z]{2})/import', 'TranslationsApiController@import');
    $router->post('translations/(?P<code>[a-z]{2})/cache', 'TranslationsApiController@cache');

    // Health check endpoint
    $router->get('health', function () {
        // Probe database connectivity so load balancers stop routing to an
        // instance that lost its database. A failed probe degrades the whole
        // response to 503 instead of reporting a static "healthy" status.
        $database = 'disconnected';

        if (class_exists('Scriptlog\\Core\\Registry') && \Scriptlog\Core\Registry::isKeySet('dbc')) {
            $dbc = \Scriptlog\Core\Registry::get('dbc');

            if (is_object($dbc)) {
                try {
                    $statement = $dbc->prepare('SELECT 1');
                    $statement->execute();
                    $database = ((int)$statement->fetchColumn() === 1) ? 'connected' : 'disconnected';
                } catch (\Throwable $e) {
                    error_log('API health check database probe failed: ' . $e->getMessage());
                    $database = 'disconnected';
                }
            }
        }

        if ($database !== 'connected') {
            ApiResponse::error('Service temporarily unavailable', ApiResponse::HTTP_SERVICE_UNAVAILABLE, 'SERVICE_UNAVAILABLE');
            return;
        }

        ApiResponse::success([
            'status' => 'healthy',
            'timestamp' => date('Y-m-d H:i:s'),
            'php_version' => PHP_VERSION,
            'database' => $database
        ], 200, 'API is operational');
    });

    // API OpenAPI spec endpoint (dynamic - uses runtime URL)
    $router->get('openapi.json', function () {
        // Load utility and generate dynamic spec. The utility loader already
        // declares generate_openapi_spec() during bootstrap, so a blind require
        // would be a fatal redeclaration; guard on the function instead of
        // relying on require_once.
        if (!function_exists('generate_openapi_spec')) {
            require __DIR__ . '/../lib/utility/generate-openapi-spec.php';
        }
        generate_openapi_spec();
        exit;
    });

    // API Info endpoint
    $router->get('', 'ApiController@info');
    $router->get('/', 'ApiController@info');

    // CSRF token helper endpoint (no auth required)
    $router->get('csrf-token', function () {
        $token = ApiAuth::generateCsrfToken();
        ApiResponse::success([
            'csrf_token' => $token,
            'expires_in' => 3600
        ], 200, 'CSRF token generated. Include as X-CSRF-Token header on session-authenticated write requests.');
    });

    // Per-endpoint OPTIONS handler
    if ($method === 'OPTIONS') {
        $allowed = [];
        $allRoutes = $router->getRoutes();
        $allMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'QUERY'];

        foreach ($allMethods as $m) {
            if (isset($allRoutes[$m])) {
                foreach ($allRoutes[$m] as $regex => $route) {
                    if ($route['pattern'] === $uri || preg_match($regex, $uri)) {
                        $allowed[] = $m;
                        break;
                    }
                }
            }
        }

        if (empty($allowed)) {
            $allowed = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'QUERY', 'OPTIONS'];
        } else {
            $allowed[] = 'OPTIONS';
        }

        $allowedStr = implode(', ', array_unique($allowed));
        header('Allow: ' . $allowedStr);
        http_response_code(204);
        exit;
    }

    // Validate Accept header for all API requests
    if (!ApiResponse::validateAccept(['application/json', '*/*'])) {
        ApiResponse::notAcceptable('This API only supports application/json responses', ['application/json']);
    }

    // Dispatch the request
    $router->dispatch($method, $uri, $queryParams);
} catch (\Throwable $e) {
    // Handle any uncaught exceptions
    ApiResponse::serverError('The server encountered an unexpected condition', 'INTERNAL_SERVER_ERROR', $e, 'api/index.php dispatch');
}

// Flush output buffer
ob_end_flush();
