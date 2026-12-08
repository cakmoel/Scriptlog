<?php
/**
 * API Entry Point Test
 *
 * End-to-end tests for api/index.php itself: the route table, the global
 * response headers (security, CORS, API version), the Accept negotiation,
 * the CSRF-token helper, the OpenAPI endpoint, and the 404 envelope for
 * unknown paths.
 *
 * These run against a local `php -S` server (tests/api/router.php) so real
 * HTTP headers can be asserted - headers_set() is not observable in CLI.
 *
 * The suite also pins the entry point's dependency loading: api/index.php
 * must `require` its hard dependencies (a missing file is fatal, never a
 * silent skip) and must not reintroduce `require_once`. The one function
 * file that the utility loader already declares during bootstrap
 * (generate-openapi-spec.php) is guarded with function_exists() instead.
 *
 * @package Scriptlog\Tests
 */

require_once __DIR__ . '/../ApiTestCase.php';

class ApiEntryPointTest extends ApiTestCase
{
    /**
     * Namespace prefix used by RateLimiter for safe (read) requests.
     *
     * @var string
     */
    private const READ_NAMESPACE = 'read';

    /**
     * Namespace prefix used by RateLimiter for state-changing requests.
     *
     * @var string
     */
    private const WRITE_NAMESPACE = 'write';

    /**
     * Start every test with an empty rate-limit counter.
     *
     * api/index.php rate-limits per client IP (127.0.0.1 for the local test
     * server), so a previous test could otherwise exhaust the window and turn
     * a real assertion into an unexpected 429.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->clearRateCounters();
    }

    /**
     * Leave no exhausted counter behind for the next test class.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->clearRateCounters();
        parent::tearDown();
    }

    /**
     * Path of the rate-limit counter file for a namespace.
     *
     * @param string $namespace Limiter namespace ('read' or 'write')
     * @return string Full path of the limiter counter file
     */
    private function rateCounterFile($namespace)
    {
        return APP_ROOT . 'public' . DS . 'cache' . DS . 'rate_limit' . DS
            . md5($namespace . ':ip:127.0.0.1') . '.ratelimit';
    }

    /**
     * Delete the read and write counter files for 127.0.0.1.
     *
     * @return void
     */
    private function clearRateCounters()
    {
        foreach ([self::READ_NAMESPACE, self::WRITE_NAMESPACE] as $namespace) {
            $file = $this->rateCounterFile($namespace);
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Read the configured CORS allow-list.
     *
     * @return array List of allowed origins (possibly empty)
     */
    private function configuredOrigins()
    {
        $configFile = APP_ROOT . 'config.php';

        if (!is_file($configFile)) {
            return [];
        }

        $config = require $configFile;
        $raw = isset($config['api']['allowed_origins']) ? $config['api']['allowed_origins'] : '';

        return array_values(array_filter(array_map('trim', explode(',', (string)$raw))));
    }

    /**
     * Decode a response body and assert it is a well-formed API envelope.
     *
     * Also asserts the body carries no PHP diagnostics: a fatal error from the
     * entry point would otherwise be rendered as text inside the JSON buffer.
     *
     * @param array $response Response from httpRequest()
     * @param string $label Endpoint label used in failure messages
     * @return array Decoded JSON body
     */
    private function assertJsonEnvelope(array $response, $label)
    {
        foreach (['Fatal error', 'Parse error', 'Uncaught', 'Warning:', 'Notice:', 'Deprecated:'] as $marker) {
            $this->assertStringNotContainsString(
                $marker,
                $response['body'],
                $label . ' leaked a PHP diagnostic'
            );
        }

        $this->assertMatchesRegularExpression(
            '#^application/json#i',
            $response['headers']['content-type'] ?? '',
            $label . ' did not answer with an application/json content type'
        );

        $body = json_decode($response['body'], true);
        $this->assertIsArray($body, $label . ' did not return a JSON object: ' . $response['body']);
        $this->assertArrayHasKey('success', $body, $label . ' envelope is missing "success"');
        $this->assertSame((int)$response['code'], (int)($body['status'] ?? -1), $label . ' envelope status mismatch');

        return $body;
    }

    /**
     * Assert a route is registered in api/index.php and reaches a controller.
     *
     * An unrouted path is answered by ApiRouter with the distinctive
     * "API endpoint not found: <path>" message. A controller-level 404
     * ("Resource not found") therefore still proves the route exists, which
     * keeps this assertion independent of fixture data.
     *
     * @param string $method HTTP method
     * @param string $path Path relative to /api/v1
     * @return void
     */
    private function assertRouteIsWired($method, $path)
    {
        $response = $this->httpRequest($method, $path);
        $label = $method . ' /api/v1' . $path;

        $this->assertNotSame(405, $response['code'], $label . ' answered 405 - route/method not registered');
        $this->assertNotSame(429, $response['code'], $label . ' was rate limited');
        $this->assertLessThan(500, $response['code'], $label . ' raised a server error');

        $body = $this->assertJsonEnvelope($response, $label);

        if ($response['code'] === 404) {
            $message = isset($body['error']['message']) ? (string)$body['error']['message'] : '';
            $this->assertStringStartsNotWith(
                'API endpoint not found',
                $message,
                $label . ' is not registered in the api/index.php route table'
            );
        }
    }

    /**
     * The root endpoint serves the service descriptor.
     *
     * @return void
     */
    public function testRootEndpointReturnsServiceDescriptor()
    {
        $response = $this->httpRequest('GET', '/');
        $body = $this->assertJsonEnvelope($response, 'GET /api/v1');

        $this->assertSame(200, $response['code']);
        $this->assertTrue($body['success']);

        $this->assertSame('Blogware RESTful API', $body['data']['name'] ?? null);
        $this->assertSame('/api/v1', $body['data']['base_url'] ?? null);
        $this->assertArrayHasKey('endpoints', $body['data']);
        $this->assertArrayHasKey('version', $body['data']);

        foreach (['posts', 'categories', 'comments', 'archives'] as $collection) {
            $this->assertArrayHasKey($collection, $body['data']['endpoints'], 'Missing endpoint group: ' . $collection);
        }

        // The relation set and hrefs are asserted exhaustively by
        // ApiHateoasTest::testRootLinks(). Here we only pin the fact that the
        // entry point serializes the HATEOAS block onto the descriptor.
        $this->assertHasLinks($body);
        $this->assertStringContainsString('/api/v1', $body['_links']['self']['href'] ?? '');
    }

    /**
     * The runtime service descriptor and the OpenAPI contract agree.
     *
     * Clients (mobile SDKs in particular) read the version from either
     * source; a mismatch makes feature negotiation unreliable, so both must
     * report the same semantic version.
     *
     * @return void
     */
    public function testRuntimeVersionMatchesOpenApiSpecification()
    {
        $rootResponse = $this->httpRequest('GET', '/');
        $rootBody = $this->assertJsonEnvelope($rootResponse, 'GET /api/v1');

        $specResponse = $this->httpRequest('GET', '/openapi.json');
        $spec = json_decode($specResponse['body'], true);
        $this->assertIsArray($spec);

        $runtimeVersion = $rootBody['data']['version'] ?? null;
        $specVersion = $spec['info']['version'] ?? null;

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', (string)$runtimeVersion);
        $this->assertSame($specVersion, $runtimeVersion, 'Runtime info version must match the OpenAPI spec version');
    }

    /**
     * Every response carries the API version header.
     *
     * @return void
     */
    public function testApiVersionHeaderIsEmitted()
    {
        $response = $this->httpRequest('GET', '/health');

        $this->assertSame(200, $response['code']);
        $this->assertSame('v1', $response['headers']['x-api-version'] ?? null);
    }

    /**
     * The entry point emits its hardening headers on every response.
     *
     * @return void
     */
    public function testSecurityHeadersAreEmitted()
    {
        $response = $this->httpRequest('GET', '/health');
        $headers = $response['headers'];

        $this->assertSame('sameorigin', strtolower($headers['x-frame-options'] ?? ''), 'Missing X-Frame-Options');
        $this->assertSame('nosniff', strtolower($headers['x-content-type-options'] ?? ''), 'Missing X-Content-Type-Options');
        $this->assertSame('strict-origin-when-cross-origin', strtolower($headers['referrer-policy'] ?? ''), 'Missing Referrer-Policy');
        $this->assertSame('*', $headers['timing-allow-origin'] ?? null, 'Missing Timing-Allow-Origin');

        $this->assertArrayHasKey('permissions-policy', $headers, 'Missing Permissions-Policy');
        $this->assertStringContainsString('camera=()', $headers['permissions-policy']);
        $this->assertStringContainsString('microphone=()', $headers['permissions-policy']);
    }

    /**
     * The CSRF helper endpoint issues a 64-character hex token.
     *
     * @return void
     */
    public function testCsrfTokenEndpointIssuesToken()
    {
        $response = $this->httpRequest('GET', '/csrf-token');
        $body = $this->assertJsonEnvelope($response, 'GET /csrf-token');

        $this->assertSame(200, $response['code']);
        $token = $body['data']['csrf_token'] ?? '';

        $this->assertIsString($token);
        $this->assertSame(1, preg_match('/^[a-f0-9]{64}$/', $token), 'CSRF token is not 64 hex characters');
        $this->assertSame(3600, $body['data']['expires_in'] ?? null);
    }

    /**
     * The OpenAPI endpoint serves a decodeable 3.x specification.
     *
     * Regression guard for the entry point's OpenAPI loader: the utility
     * loader already declares generate_openapi_spec() during bootstrap, so a
     * blind require would be a fatal redeclaration.
     *
     * @return void
     */
    public function testOpenApiEndpointServesSpecification()
    {
        $response = $this->httpRequest('GET', '/openapi.json');

        $this->assertSame(200, $response['code']);
        $this->assertMatchesRegularExpression('#^application/json#i', $response['headers']['content-type'] ?? '');

        $spec = json_decode($response['body'], true);
        $this->assertIsArray($spec, 'OpenAPI response is not JSON: ' . substr($response['body'], 0, 200));
        $this->assertArrayHasKey('openapi', $spec);
        $this->assertSame(1, preg_match('/^3\./', (string)$spec['openapi']), 'Unexpected OpenAPI version');
        $this->assertArrayHasKey('paths', $spec);
        $this->assertNotEmpty($spec['paths'], 'OpenAPI specification has no paths');
    }

    /**
     * A client that refuses JSON is rejected with 406 and an Accept hint.
     *
     * @return void
     */
    public function testUnsupportedAcceptHeaderReturns406()
    {
        $response = $this->httpRequest('GET', '/health', ['Accept' => 'text/html']);
        $body = $this->assertJsonEnvelope($response, 'GET /health (Accept: text/html)');

        $this->assertSame(406, $response['code']);
        $this->assertFalse($body['success']);
        $this->assertSame('NOT_ACCEPTABLE', $body['error']['code'] ?? null);
        $this->assertSame('application/json', $response['headers']['accept'] ?? null);
    }

    /**
     * Supported Accept header variants are served normally.
     *
     * @param string $accept Accept header value
     * @return void
     *
     * @dataProvider supportedAcceptHeaderProvider
     */
    public function testSupportedAcceptHeadersAreServed($accept)
    {
        $response = $this->httpRequest('GET', '/health', ['Accept' => $accept]);
        $body = $this->assertJsonEnvelope($response, 'GET /health (Accept: ' . $accept . ')');

        $this->assertSame(200, $response['code']);
        $this->assertTrue($body['success']);
    }

    /**
     * Accept header values that the entry point negotiates successfully.
     *
     * @return array<int, array<int, string>> Data provider rows
     */
    public function supportedAcceptHeaderProvider()
    {
        return [
            'json' => ['application/json'],
            'wildcard' => ['*/*'],
            'json with quality' => ['application/json;q=0.9'],
            'json subtype wildcard' => ['application/*'],
            'json with vendor fallback' => ['text/html, application/json;q=0.8'],
        ];
    }

    /**
     * An unknown path returns the router's 404 envelope.
     *
     * @return void
     */
    public function testUnknownRouteReturns404Envelope()
    {
        $response = $this->httpRequest('GET', '/definitely-not-a-route');
        $body = $this->assertJsonEnvelope($response, 'GET /definitely-not-a-route');

        $this->assertSame(404, $response['code']);
        $this->assertFalse($body['success']);
        $this->assertSame('NOT_FOUND', $body['error']['code'] ?? null);
        $this->assertStringContainsString('/definitely-not-a-route', (string)($body['error']['message'] ?? ''));
    }

    /**
     * A configured origin is reflected with credentials allowed.
     *
     * @return void
     */
    public function testConfiguredOriginIsReflected()
    {
        $origins = $this->configuredOrigins();

        if (empty($origins)) {
            $this->markTestSkipped('No api.allowed_origins configured (config.php / CORS_ALLOWED_ORIGINS).');
        }

        $response = $this->httpRequest('GET', '/health', ['Origin' => $origins[0]]);

        $this->assertSame(200, $response['code']);
        $this->assertSame($origins[0], $response['headers']['access-control-allow-origin'] ?? null);
        $this->assertSame('true', $response['headers']['access-control-allow-credentials'] ?? null);
        $this->assertStringContainsString('Origin', $response['headers']['vary'] ?? '');
    }

    /**
     * An unlisted origin is never echoed back in the CORS header.
     *
     * @return void
     */
    public function testUnlistedOriginIsNotReflected()
    {
        $origins = $this->configuredOrigins();

        if (empty($origins)) {
            $this->markTestSkipped('No api.allowed_origins configured (config.php / CORS_ALLOWED_ORIGINS).');
        }

        $unlisted = 'https://evil.example.test';
        $this->assertNotContains($unlisted, $origins, 'Fixture origin must not be in the allow-list');

        $response = $this->httpRequest('GET', '/health', ['Origin' => $unlisted]);
        $allowed = $response['headers']['access-control-allow-origin'] ?? '';

        $this->assertNotSame($unlisted, $allowed, 'CORS reflected an origin that is not allow-listed');
        $this->assertSame($origins[0], $allowed, 'CORS must fall back to the first configured origin');
    }

    /**
     * Every read route in api/index.php is registered and dispatchable.
     *
     * @param string $method HTTP method (GET or QUERY)
     * @param string $path Path relative to /api/v1
     * @return void
     *
     * @dataProvider readRouteProvider
     */
    public function testReadRoutesAreWired($method, $path)
    {
        $this->assertRouteIsWired($method, $path);
    }

    /**
     * Read routes registered in api/index.php.
     *
     * `openapi.json` is deliberately absent: it answers with a raw specification
     * document instead of the JSON envelope, so it is covered by
     * testOpenApiEndpointServesSpecification().
     *
     * @return array<string, array<int, string>> Data provider rows
     */
    public function readRouteProvider()
    {
        return [
            'health' => ['GET', '/health'],
            'csrf-token' => ['GET', '/csrf-token'],
            'posts' => ['GET', '/posts'],
            'post' => ['GET', '/posts/1'],
            'post comments' => ['GET', '/posts/1/comments'],
            'categories' => ['GET', '/categories'],
            'category' => ['GET', '/categories/1'],
            'category posts' => ['GET', '/categories/1/posts'],
            'comments' => ['GET', '/comments'],
            'comment' => ['GET', '/comments/1'],
            'archives' => ['GET', '/archives'],
            'archive year' => ['GET', '/archives/2026'],
            'archive month' => ['GET', '/archives/2026/11'],
            'search' => ['GET', '/search?q=php'],
            'search posts' => ['GET', '/search/posts?q=php'],
            'search pages' => ['GET', '/search/pages?q=php'],
            'languages' => ['GET', '/languages'],
            'active languages' => ['GET', '/languages/active'],
            'default language' => ['GET', '/languages/default'],
            'language' => ['GET', '/languages/en'],
            'translations' => ['GET', '/translations/en'],
            'translations export' => ['GET', '/translations/en/export'],
            'translation key' => ['GET', '/translations/en/nav.dashboard'],
            'consent status' => ['GET', '/gdpr/consent'],
        ];
    }

    /**
     * The RFC 10008 QUERY routes are registered in the route table.
     *
     * PHP's built-in server answers an unknown method such as QUERY with its
     * own 501 before the entry point runs, so QUERY registration is verified
     * through the OPTIONS handler, which is computed from the same route
     * table.
     *
     * @param string $path Path relative to /api/v1
     * @return void
     *
     * @dataProvider queryRouteProvider
     */
    public function testQueryRoutesAreRegistered($path)
    {
        $response = $this->httpRequest('OPTIONS', $path);

        $this->assertSame(204, $response['code']);

        $allow = $response['headers']['allow'] ?? '';
        $this->assertMatchesRegularExpression('/\bQUERY\b/', $allow, 'QUERY not advertised for /api/v1' . $path . '. Allow: ' . $allow);
    }

    /**
     * Paths served through the RFC 10008 QUERY method.
     *
     * @return array<string, array<int, string>> Data provider rows
     */
    public function queryRouteProvider()
    {
        return [
            'query' => ['/query'],
            'query posts' => ['/query/posts'],
            'query pages' => ['/query/pages'],
        ];
    }

    /**
     * Write routes for posts, categories, comments, media and GDPR are wired.
     *
     * Requests are sent without credentials or a body, so each one is
     * rejected before it can mutate data.
     *
     * @return void
     */
    public function testWriteRoutesAreWiredForContent()
    {
        $routes = [
            ['POST', '/posts'],
            ['PUT', '/posts/1'],
            ['PATCH', '/posts/1'],
            ['DELETE', '/posts/1'],
            ['POST', '/posts/1/unlock'],
            ['POST', '/posts/1/verify'],
            ['POST', '/media/upload'],
            ['POST', '/categories'],
            ['PUT', '/categories/1'],
            ['PATCH', '/categories/1'],
            ['DELETE', '/categories/1'],
            ['POST', '/comments'],
            ['PUT', '/comments/1'],
            ['PATCH', '/comments/1'],
            ['DELETE', '/comments/1'],
            ['POST', '/gdpr/consent'],
        ];

        foreach ($routes as $route) {
            $this->assertRouteIsWired($route[0], $route[1]);
        }
    }

    /**
     * Write routes for languages and translations are wired.
     *
     * @return void
     */
    public function testWriteRoutesAreWiredForI18n()
    {
        $routes = [
            ['POST', '/languages'],
            ['PUT', '/languages/en'],
            ['PATCH', '/languages/en'],
            ['DELETE', '/languages/en'],
            ['PUT', '/languages/en/default'],
            ['PATCH', '/languages/en/default'],
            ['POST', '/translations/en'],
            ['PUT', '/translations/1'],
            ['PATCH', '/translations/1'],
            ['DELETE', '/translations/1'],
            ['POST', '/translations/en/import'],
            ['POST', '/translations/en/cache'],
        ];

        foreach ($routes as $route) {
            $this->assertRouteIsWired($route[0], $route[1]);
        }
    }

    /**
     * The entry point requires its hard dependencies.
     *
     * `require` (not `require_once`) makes a missing dependency fatal instead
     * of a silent skip that later fails as "class not found". The OpenAPI
     * helper is the documented exception: the utility loader already declares
     * it during bootstrap, so it is loaded behind a function_exists() guard.
     *
     * @return void
     */
    public function testEntryPointRequiresItsHardDependencies()
    {
        $source = file_get_contents(APP_ROOT . 'api' . DS . 'index.php');

        $this->assertIsString($source, 'Unable to read api/index.php');

        // Tokenize so comments that mention require_once (this file's own
        // explanation does) are not mistaken for the statement itself.
        $requireOnceCount = 0;
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && $token[0] === T_REQUIRE_ONCE) {
                $requireOnceCount++;
            }
        }

        $this->assertSame(
            0,
            $requireOnceCount,
            'api/index.php must use require for its dependencies (require_once hides missing/broken files)'
        );

        $expected = [
            "require __DIR__ . '/../lib/main.php';",
            "require __DIR__ . '/../lib/core/ApiAuth.php';",
            "require __DIR__ . '/../lib/core/ApiResponse.php';",
            "require __DIR__ . '/../lib/core/ApiRouter.php';",
            "require __DIR__ . '/../lib/controller/ApiController.php';",
            "require __DIR__ . '/../lib/controller/api/PostsApiController.php';",
            "require __DIR__ . '/../lib/utility/rate-limiter.php';",
            "require __DIR__ . '/../lib/core/ApiHateoas.php';",
        ];

        foreach ($expected as $line) {
            $this->assertStringContainsString($line, $source, 'Missing hard dependency load: ' . $line);
        }

        // The OpenAPI helper is declared by the utility loader during
        // bootstrap, so it must stay behind a function_exists() guard.
        $this->assertStringContainsString("if (!function_exists('generate_openapi_spec'))", $source);
        $this->assertStringContainsString("require __DIR__ . '/../lib/utility/generate-openapi-spec.php';", $source);
    }

    /**
     * Rate limiting uses the verified API-key identity, never the raw header.
     *
     * @return void
     */
    public function testRateLimitingUsesVerifiedApiKeyIdentity()
    {
        $source = file_get_contents(APP_ROOT . 'api' . DS . 'index.php');

        $this->assertIsString($source, 'Unable to read api/index.php');
        $this->assertStringContainsString('ApiAuth::getRateLimitIdentity()', $source);
        $this->assertStringContainsString('check($rateKey,', $source);
    }
}
