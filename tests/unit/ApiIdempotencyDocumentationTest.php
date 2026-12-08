<?php

/**
 * API Idempotency Documentation Unit Tests
 *
 * Guards the contract between the implemented Idempotency-Key behaviour and
 * the documents clients generate code from:
 * - openapi.json (served by GET /api/v1/openapi.json)
 * - docs/dev-docs/API_OPENAPI.yaml (source of truth) and its JSON twin
 * - docs/dev-docs/API_DOCUMENTATION.md (human readable guide)
 */

use PHPUnit\Framework\TestCase;

/**
 * Verifies that idempotency headers and 409 responses are documented.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 */
class ApiIdempotencyDocumentationTest extends TestCase
{
    /**
     * Absolute path to the project root.
     *
     * @var string
     */
    private $baseDir;

    /**
     * Decoded runtime specification.
     *
     * @var array
     */
    private $runtimeSpec = [];

    /**
     * Operations that actually implement Idempotency-Key replay semantics.
     *
     * @var array
     */
    private const IDEMPOTENT_OPERATIONS = [
        'POST /posts',
        'DELETE /posts/{id}',
        'POST /comments',
        'DELETE /comments/{id}',
        'DELETE /categories/{id}',
        'POST /gdpr/consent',
        'POST /languages',
        'POST /translations/{code}',
        'POST /media/upload',
    ];

    /**
     * Load the runtime specification.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->baseDir = dirname(__DIR__) . '/..';
        $spec = json_decode((string)file_get_contents($this->baseDir . '/openapi.json'), true);
        $this->runtimeSpec = is_array($spec) ? $spec : [];
    }

    /**
     * Resolve an operation by its "METHOD /path" identifier.
     *
     * @param string $identifier Operation identifier
     * @return array Operation object
     */
    private function resolveOperation(string $identifier): array
    {
        list($method, $path) = explode(' ', $identifier, 2);

        $this->assertArrayHasKey($path, $this->runtimeSpec['paths'] ?? [], $identifier);
        $this->assertArrayHasKey(strtolower($method), $this->runtimeSpec['paths'][$path], $identifier);

        return $this->runtimeSpec['paths'][$path][strtolower($method)];
    }

    /**
     * The runtime spec must expose a reusable Idempotency-Key header parameter.
     *
     * @return void
     */
    public function testRuntimeSpecDeclaresReusableIdempotencyKeyHeader(): void
    {
        $parameters = $this->runtimeSpec['components']['parameters'] ?? [];

        $this->assertArrayHasKey('IdempotencyKey', $parameters);

        $header = $parameters['IdempotencyKey'];
        $this->assertSame('Idempotency-Key', $header['name'] ?? null);
        $this->assertSame('header', $header['in'] ?? null);
        $this->assertSame('string', $header['schema']['type'] ?? null);
        $this->assertSame(1, $header['schema']['minLength'] ?? null);
        $this->assertSame(255, $header['schema']['maxLength'] ?? null);
        $this->assertStringContainsString('replay', (string)($header['description'] ?? ''));
    }

    /**
     * Every idempotent write must reference the header parameter.
     *
     * @return void
     */
    public function testRuntimeSpecDocumentsHeaderOnEverySupportedWrite(): void
    {
        foreach (self::IDEMPOTENT_OPERATIONS as $identifier) {
            $operation = $this->resolveOperation($identifier);
            $references = [];

            foreach ($operation['parameters'] ?? [] as $parameter) {
                $references[] = $parameter['$ref'] ?? '';
            }

            $this->assertContains(
                '#/components/parameters/IdempotencyKey',
                $references,
                $identifier . ' must document the Idempotency-Key header'
            );
        }
    }

    /**
     * Every idempotent write must document the 409 conflict response.
     *
     * @return void
     */
    public function testRuntimeSpecDocumentsConflictOnEverySupportedWrite(): void
    {
        $responses = $this->runtimeSpec['components']['responses'] ?? [];
        $this->assertArrayHasKey('Conflict', $responses);

        foreach (self::IDEMPOTENT_OPERATIONS as $identifier) {
            $operation = $this->resolveOperation($identifier);
            $this->assertSame(
                '#/components/responses/Conflict',
                $operation['responses']['409']['$ref'] ?? null,
                $identifier . ' must document a 409 response'
            );
        }
    }

    /**
     * The spec description must explain retry, scope and conflict behaviour.
     *
     * @return void
     */
    public function testRuntimeSpecExplainsIdempotentRetrySemantics(): void
    {
        $description = (string)($this->runtimeSpec['info']['description'] ?? '');

        $this->assertStringContainsString('## Idempotent Writes', $description);
        $this->assertStringContainsString('Idempotency-Key', $description);
        $this->assertStringContainsString('409', $description);
        $this->assertStringContainsString('fingerprint', $description);
        $this->assertStringContainsString('user', $description);
    }

    /**
     * The spec generator must preserve the idempotency documentation.
     *
     * @return void
     */
    public function testGeneratorPreservesIdempotencyDocumentation(): void
    {
        require_once $this->baseDir . '/lib/utility/generate-openapi-spec.php';

        // PHPUnit has already written to STDOUT, so the generator's header()
        // calls would become warnings; suppress them for this assertion only.
        set_error_handler(function () {
            return true;
        });

        try {
            ob_start();
            generate_openapi_spec();
            $output = (string)ob_get_clean();
        } finally {
            restore_error_handler();
        }

        $generated = json_decode($output, true);
        $this->assertIsArray($generated, 'Generated spec must be valid JSON');
        $this->assertArrayHasKey('IdempotencyKey', $generated['components']['parameters'] ?? []);
        $this->assertArrayHasKey('Conflict', $generated['components']['responses'] ?? []);
    }

    /**
     * The human-readable guide must describe both the header and 409 handling.
     *
     * @return void
     */
    public function testDeveloperGuideDocumentsIdempotency(): void
    {
        $guide = (string)file_get_contents($this->baseDir . '/docs/dev-docs/API_DOCUMENTATION.md');

        $this->assertStringContainsString('### Idempotent Writes', $guide);
        $this->assertStringContainsString('`Idempotency-Key`', $guide);
        $this->assertStringContainsString('409', $guide);
        $this->assertStringContainsString('replay', $guide);
        $this->assertStringContainsString('fingerprint', $guide);
    }

    /**
     * The dev-docs JSON twin must stay byte-identical to the runtime spec.
     *
     * @return void
     */
    public function testDevDocsJsonTwinMatchesRuntimeSpec(): void
    {
        $this->assertSame(
            (string)file_get_contents($this->baseDir . '/openapi.json'),
            (string)file_get_contents($this->baseDir . '/docs/dev-docs/API_OPENAPI.json')
        );
    }

    /**
     * The YAML source of truth must document the same contract.
     *
     * @return void
     */
    public function testYamlSourceDocumentsIdempotencyContract(): void
    {
        $yaml = (string)file_get_contents($this->baseDir . '/docs/dev-docs/API_OPENAPI.yaml');

        $this->assertStringContainsString('name: Idempotency-Key', $yaml);
        $this->assertStringContainsString('## Idempotent Writes', $yaml);
        $this->assertStringContainsString('Conflict:', $yaml);
    }
}
