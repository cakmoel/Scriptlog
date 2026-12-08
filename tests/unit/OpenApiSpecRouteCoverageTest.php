<?php
/**
 * OpenApiSpecRouteCoverageTest
 *
 * Contract test between the route table declared in api/index.php and the
 * OpenAPI specification stored in openapi.json, which GET /api/v1/openapi.json
 * serves verbatim.
 *
 * Both artefacts are maintained by hand, so they can drift independently: a
 * `$router->post()` that never reaches the specification, or a documented path
 * whose handler was removed. This test compares them in both directions, path
 * by path and HTTP method by HTTP method, and verifies that every `{parameter}`
 * in a documented path is declared by the operations below it.
 *
 * The API router keeps each pattern in named-group form
 * (`posts/(?P<id>[0-9]+)`); the specification uses the OpenAPI template form
 * (`/posts/{id}`). normalisePathPattern() performs that translation and
 * testParserExtractsTheRouteTable() fails loudly if the translation ever leaves
 * raw regex behind, so a parser regression cannot silently pass.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.2
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Route table <-> OpenAPI specification parity test.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.10.2
 */
class OpenApiSpecRouteCoverageTest extends TestCase
{
    /**
     * Operations OpenAPI 3.0 allows at path-item level.
     *
     * @var string[]
     */
    private const OPENAPI_OPERATIONS = [
        'get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace',
    ];

    /**
     * ApiRouter builder methods mapped to the HTTP method they register.
     *
     * @var array<string, string>
     */
    private const ROUTER_METHODS = [
        'get' => 'GET',
        'post' => 'POST',
        'put' => 'PUT',
        'patch' => 'PATCH',
        'delete' => 'DELETE',
        'query' => 'QUERY',
    ];

    /**
     * Paths that must exist on both sides.
     *
     * A stable subset of the route table, used to prove the parser still reads
     * api/index.php rather than returning an empty map (which would make every
     * other assertion in this class pass vacuously).
     *
     * @var string[]
     */
    private const SENTINEL_PATHS = [
        '/', '/posts', '/health', '/openapi.json', '/csrf-token', '/query',
    ];

    /**
     * Decoded openapi.json document.
     *
     * @var array<string, mixed>
     */
    private $spec;

    /**
     * Routes registered in api/index.php: path => sorted HTTP methods.
     *
     * @var array<string, string[]>
     */
    private $routerRoutes;

    /**
     * Operations documented in openapi.json: path => sorted HTTP methods.
     *
     * @var array<string, string[]>
     */
    private $documentedRoutes;

    /**
     * Load both sides of the contract.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->spec = $this->loadSpecification();
        $this->routerRoutes = $this->parseRouterRoutes($this->loadRouterSource());
        $this->documentedRoutes = $this->parseSpecificationPaths($this->spec);
    }

    /**
     * The parser must read the route table and normalise it safely.
     *
     * @return void
     */
    public function testParserExtractsTheRouteTable()
    {
        $this->assertNotEmpty($this->routerRoutes, 'No routes parsed from api/index.php');
        $this->assertNotEmpty($this->documentedRoutes, 'No operations parsed from openapi.json paths');

        foreach (self::SENTINEL_PATHS as $path) {
            $this->assertArrayHasKey($path, $this->routerRoutes, 'Sentinel path ' . $path . ' not parsed from api/index.php');
            $this->assertArrayHasKey($path, $this->documentedRoutes, 'Sentinel path ' . $path . ' not documented in openapi.json');
        }

        foreach (array_keys($this->routerRoutes) as $path) {
            $this->assertSame(
                1,
                preg_match('#^/[A-Za-z0-9._/{}-]*$#', (string)$path),
                'Route pattern was not normalised into an OpenAPI path template: ' . $path
            );
        }
    }

    /**
     * Every path registered in api/index.php must be documented.
     *
     * @return void
     */
    public function testEveryRegisteredPathIsDocumented()
    {
        $missing = array_diff_key($this->routerRoutes, $this->documentedRoutes);

        $this->assertSame(
            [],
            $missing,
            'Paths registered in api/index.php but absent from openapi.json "paths":'
            . PHP_EOL . $this->describeRoutes($missing)
        );
    }

    /**
     * Every documented path must still have a route in api/index.php.
     *
     * @return void
     */
    public function testEveryDocumentedPathIsRegistered()
    {
        $orphaned = array_diff_key($this->documentedRoutes, $this->routerRoutes);

        $this->assertSame(
            [],
            $orphaned,
            'Paths documented in openapi.json but not registered in api/index.php:'
            . PHP_EOL . $this->describeRoutes($orphaned)
        );
    }

    /**
     * The set of HTTP methods must match for every shared path.
     *
     * Path names alone are not enough: registering PATCH without documenting
     * it (or the reverse) is exactly the drift this test exists to catch.
     *
     * @return void
     */
    public function testHttpMethodsMatchForEachPath()
    {
        $paths = array_keys($this->routerRoutes + $this->documentedRoutes);
        sort($paths);

        $mismatches = [];

        foreach ($paths as $path) {
            $registered = isset($this->routerRoutes[$path]) ? $this->routerRoutes[$path] : [];
            $documented = isset($this->documentedRoutes[$path]) ? $this->documentedRoutes[$path] : [];

            if ($registered !== $documented) {
                $mismatches[] = sprintf(
                    '%s registered [%s] but documented [%s]',
                    $path,
                    implode(', ', $registered),
                    implode(', ', $documented)
                );
            }
        }

        $this->assertSame(
            [],
            $mismatches,
            'HTTP method mismatch between api/index.php and openapi.json:'
            . PHP_EOL . implode(PHP_EOL, $mismatches)
        );
    }

    /**
     * QUERY routes are documented through the x-query extension field.
     *
     * OpenAPI 3.0 defines no `query` operation type, so the specification
     * carries them under `x-query`. Documenting them as GET instead would
     * misdescribe the wire protocol.
     *
     * @return void
     */
    public function testQueryRoutesAreDocumentedAsXQueryExtension()
    {
        $queryPaths = [];

        foreach ($this->routerRoutes as $path => $methods) {
            if (in_array('QUERY', $methods, true)) {
                $queryPaths[] = $path;
            }
        }

        $this->assertNotEmpty($queryPaths, 'No QUERY route registered in api/index.php');

        foreach ($queryPaths as $path) {
            $item = isset($this->spec['paths'][$path]) ? $this->spec['paths'][$path] : [];

            $this->assertArrayHasKey(
                'x-query',
                (array)$item,
                'QUERY route ' . $path . ' must be documented under the x-query extension'
            );

            foreach (self::OPENAPI_OPERATIONS as $operation) {
                $this->assertArrayNotHasKey(
                    $operation,
                    (array)$item,
                    'QUERY route ' . $path . ' must not be documented as ' . strtoupper($operation)
                );
            }
        }
    }

    /**
     * Every `{parameter}` in a documented path must be declared by its operations.
     *
     * Path parameters are resolved through `$ref` into
     * `components/parameters`, must be `in: path`, and must set
     * `required: true` as OpenAPI 3.0 mandates.
     *
     * @return void
     */
    public function testPathParametersAreDeclaredByEveryOperation()
    {
        $problems = [];

        foreach ($this->spec['paths'] as $path => $item) {
            if (!is_array($item)) {
                continue;
            }

            if (preg_match_all('#\{([A-Za-z_][A-Za-z0-9_]*)\}#', (string)$path, $matches) === 0) {
                continue;
            }

            $templates = $matches[1];
            $pathLevel = $this->collectPathParameters(
                isset($item['parameters']) ? (array)$item['parameters'] : [],
                (string)$path,
                '(path item)',
                $problems
            );

            foreach ($item as $key => $operation) {
                if ($key === 'parameters' || !is_array($operation)) {
                    continue;
                }

                $declared = $pathLevel;

                if (isset($operation['parameters']) && is_array($operation['parameters'])) {
                    $declared = array_merge(
                        $declared,
                        $this->collectPathParameters(
                            $operation['parameters'],
                            (string)$path,
                            (string)$key,
                            $problems
                        )
                    );
                }

                foreach ($templates as $name) {
                    if (!in_array($name, $declared, true)) {
                        $problems[] = sprintf(
                            '%s [%s] does not declare path parameter {%s}',
                            $path,
                            $key,
                            $name
                        );
                    }
                }

                foreach ($declared as $name) {
                    if (!in_array($name, $templates, true)) {
                        $problems[] = sprintf(
                            '%s [%s] declares path parameter "%s" which is absent from the path template',
                            $path,
                            $key,
                            $name
                        );
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $problems,
            'OpenAPI path parameter problems:'
            . PHP_EOL . implode(PHP_EOL, $problems)
        );
    }

    /**
     * Collect the path-parameter names declared by a parameter list.
     *
     * Resolves `$ref` entries, records `required: true` violations, and skips
     * query/header/cookie parameters.
     *
     * @param array $parameters Parameter or parameter-reference list
     * @param string $path Path being inspected, used in messages
     * @param string $operation Operation key being inspected, used in messages
     * @param string[] $problems Accumulator for violations
     * @return string[] Declared path-parameter names
     */
    private function collectPathParameters(array $parameters, $path, $operation, array &$problems)
    {
        $names = [];

        foreach ($parameters as $parameter) {
            $resolved = $this->resolveParameter($parameter);

            if (!is_array($resolved)) {
                $problems[] = sprintf(
                    '%s [%s] declares an unresolvable parameter reference',
                    $path,
                    $operation
                );
                continue;
            }

            if (!isset($resolved['in']) || $resolved['in'] !== 'path') {
                continue;
            }

            $name = isset($resolved['name']) ? (string)$resolved['name'] : '';
            $names[] = $name;

            if (empty($resolved['required'])) {
                $problems[] = sprintf(
                    '%s [%s] path parameter "%s" must set required: true',
                    $path,
                    $operation,
                    $name
                );
            }
        }

        return $names;
    }

    /**
     * Resolve a parameter or parameter reference to its definition.
     *
     * @param mixed $parameter Parameter array or `$ref` array
     * @return array|null Resolved definition, or null when unresolvable
     */
    private function resolveParameter($parameter)
    {
        if (!is_array($parameter)) {
            return null;
        }

        if (!isset($parameter['$ref'])) {
            return $parameter;
        }

        $reference = (string)$parameter['$ref'];
        $prefix = '#/components/parameters/';

        if (strpos($reference, $prefix) !== 0) {
            return null;
        }

        $name = substr($reference, strlen($prefix));

        if ($name === '' || !isset($this->spec['components']['parameters'][$name])) {
            return null;
        }

        return $this->resolveParameter($this->spec['components']['parameters'][$name]);
    }

    /**
     * Parse the route table out of the api/index.php source.
     *
     * @param string $source api/index.php source code
     * @return array<string, string[]> Path => sorted HTTP methods
     */
    private function parseRouterRoutes($source)
    {
        $found = preg_match_all(
            '/\$router->(get|post|put|patch|delete|query)\(\s*\'([^\']*)\'/',
            (string)$source,
            $matches,
            PREG_SET_ORDER
        );

        if (!is_int($found) || $found === 0) {
            return [];
        }

        $routes = [];

        foreach ($matches as $match) {
            $method = self::ROUTER_METHODS[$match[1]];
            $path = $this->normalisePathPattern($match[2]);

            if (!isset($routes[$path])) {
                $routes[$path] = [];
            }

            $routes[$path][$method] = true;
        }

        return $this->sortRoutes($routes);
    }

    /**
     * Collect the documented operations out of a decoded specification.
     *
     * @param array<string, mixed> $spec Decoded specification
     * @return array<string, string[]> Path => sorted HTTP methods
     */
    private function parseSpecificationPaths(array $spec)
    {
        if (!isset($spec['paths']) || !is_array($spec['paths'])) {
            return [];
        }

        $routes = [];

        foreach ($spec['paths'] as $path => $item) {
            if (!is_array($item)) {
                continue;
            }

            foreach ($item as $key => $operation) {
                if ($key === 'x-query') {
                    $routes[$path]['QUERY'] = true;
                    continue;
                }

                if (in_array($key, self::OPENAPI_OPERATIONS, true)) {
                    $routes[$path][strtoupper((string)$key)] = true;
                }
            }
        }

        return $this->sortRoutes($routes);
    }

    /**
     * Translate an ApiRouter pattern into an OpenAPI path template.
     *
     * `posts/(?P<id>[0-9]+)` becomes `/posts/{id}`; the empty pattern and `/`
     * both become `/`.
     *
     * @param string $pattern Route pattern as registered on the router
     * @return string OpenAPI path template
     */
    private function normalisePathPattern($pattern)
    {
        $normalised = preg_replace(
            '/\(\?P<([A-Za-z_][A-Za-z0-9_]*)>[^)]*\)/',
            '{$1}',
            (string)$pattern
        );

        if (!is_string($normalised)) {
            return (string)$pattern;
        }

        if ($normalised === '' || $normalised === '/') {
            return '/';
        }

        if (substr($normalised, 0, 1) !== '/') {
            return '/' . $normalised;
        }

        return $normalised;
    }

    /**
     * Sort route maps so comparisons are deterministic.
     *
     * @param array<string, array<string, bool>> $routes Path => method set
     * @return array<string, string[]> Path => sorted method list
     */
    private function sortRoutes(array $routes)
    {
        ksort($routes);

        $sorted = [];

        foreach ($routes as $path => $methods) {
            $names = array_keys($methods);
            sort($names);
            $sorted[$path] = $names;
        }

        return $sorted;
    }

    /**
     * Render a route map as one "path [METHODS]" line per entry.
     *
     * @param array<string, string[]> $routes Path => sorted method list
     * @return string Human readable route map
     */
    private function describeRoutes(array $routes)
    {
        $lines = [];

        foreach ($routes as $path => $methods) {
            $lines[] = $path . ' [' . implode(', ', $methods) . ']';
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * Read the api/index.php source.
     *
     * @return string Source code
     */
    private function loadRouterSource()
    {
        $path = realpath(__DIR__ . '/../../api/index.php');

        $this->assertNotFalse($path, 'api/index.php must exist');
        $this->assertIsString($path, 'api/index.php path must resolve to a string');

        $source = file_get_contents($path);

        $this->assertIsString($source, 'api/index.php must be readable');

        return $source;
    }

    /**
     * Read and decode openapi.json from the project root.
     *
     * @return array<string, mixed> Decoded specification
     */
    private function loadSpecification()
    {
        $path = realpath(__DIR__ . '/../../openapi.json');

        $this->assertNotFalse($path, 'openapi.json must exist at the project root');
        $this->assertIsString($path, 'openapi.json path must resolve to a string');

        $raw = file_get_contents($path);

        $this->assertIsString($raw, 'openapi.json must be readable');

        $spec = json_decode($raw, true);

        $this->assertIsArray($spec, 'openapi.json must decode into an object');
        $this->assertArrayHasKey('paths', $spec, 'openapi.json must declare "paths"');

        return $spec;
    }
}
