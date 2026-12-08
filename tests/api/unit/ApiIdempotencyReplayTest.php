<?php

/**
 * API Idempotency Replay Unit Tests
 *
 * End-to-end coverage of the three retry outcomes promised by the API:
 * - same key + identical payload replays the original create without a second write
 * - same key + different payload returns 409 CONFLICT without a second write
 * - a different key creates a second resource
 *
 * Controller actions call ApiResponse::send() (which exits), so each action
 * runs in an isolated subprocess against the seeded test database via
 * ApiTestCase::runController().
 */

require_once __DIR__ . '/../ApiTestCase.php';
require_once __DIR__ . '/../fixtures/ApiDataFixture.php';

use Scriptlog\Controller\Api\PostsApiController;

/**
 * Verifies idempotent create outcomes through the controller boundary.
 *
 * @category UnitTests
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 */
class ApiIdempotencyReplayTest extends ApiTestCase
{
    /**
     * Seed a known dataset and skip when the test database is unavailable.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (!ApiDataFixture::isAvailable()) {
            $this->markTestSkipped('Test database unavailable');
        }

        ApiDataFixture::seed();
    }

    /**
     * Run POST /posts with an Idempotency-Key header.
     *
     * @param array  $post Payload fields
     * @param string $key  Idempotency key
     * @return array Subprocess result
     */
    private function createPost(array $post, string $key): array
    {
        return $this->runController(
            PostsApiController::class,
            'store',
            [],
            [
                'api_key' => ApiDataFixture::getApiKey(),
                'server' => [
                    'REQUEST_METHOD' => 'POST',
                    'REQUEST_URI' => '/api/v1/posts',
                    'HTTP_IDEMPOTENCY_KEY' => $key,
                ],
                'post' => $post,
            ]
        );
    }

    /**
     * Extract the created post id from either response envelope shape.
     *
     * @param array $body Decoded response body
     * @return int Post id, or 0 when absent
     */
    private function createdPostId(array $body): int
    {
        return (int)($body['data']['id'] ?? $body['id'] ?? 0);
    }

    /**
     * Count persisted posts with an exact title.
     *
     * @param string $title Post title
     * @return int Matching row count
     */
    private function countPostsWithTitle(string $title): int
    {
        $pdo = ApiDataFixture::connect();
        $statement = $pdo->prepare('SELECT COUNT(*) FROM tbl_posts WHERE post_title = ?');
        $statement->execute([$title]);

        return (int)$statement->fetchColumn();
    }

    /**
     * A retry with the same key and payload replays the original outcome.
     *
     * @return void
     */
    public function testSameKeyAndPayloadReplaysOriginalCreateWithoutSecondWrite(): void
    {
        $token = bin2hex(random_bytes(6));
        $key = 'replay-' . $token;
        $payload = [
            'post_title' => 'Idempotent Replay ' . $token,
            'post_content' => '<p>Replay body</p>',
        ];

        $firstBody = $this->assertApiResponse($this->createPost($payload, $key), 201);

        // A replay echoes the stored DTO payload (not the create envelope), so
        // assert status and resource identity rather than the success flag.
        $retryResult = $this->createPost($payload, $key);
        $this->assertSame(
            201,
            (int)$retryResult['code'],
            'Raw output: ' . ($retryResult['raw_output'] ?? '')
        );
        $retryBody = json_decode((string)($retryResult['body'] ?? ''), true);
        $this->assertIsArray($retryBody);
        $this->assertArrayHasKey('_links', $retryBody);

        $this->assertGreaterThan(0, $this->createdPostId($firstBody));
        $this->assertSame($this->createdPostId($firstBody), $this->createdPostId($retryBody));
        $this->assertSame(1, $this->countPostsWithTitle($payload['post_title']));
    }

    /**
     * Reusing a key with a different payload returns 409 and writes nothing.
     *
     * @return void
     */
    public function testSameKeyWithDifferentPayloadReturnsConflict(): void
    {
        $token = bin2hex(random_bytes(6));
        $key = 'conflict-' . $token;
        $firstPayload = [
            'post_title' => 'Idempotent Conflict ' . $token,
            'post_content' => '<p>Original body</p>',
        ];
        $secondPayload = [
            'post_title' => 'Idempotent Conflict ' . $token,
            'post_content' => '<p>Different body</p>',
        ];

        $this->assertApiResponse($this->createPost($firstPayload, $key), 201);

        $conflictResult = $this->createPost($secondPayload, $key);
        $conflictBody = $this->assertApiResponse($conflictResult, 409, false);

        $this->assertSame('CONFLICT', $conflictBody['error']['code'] ?? null);
        $this->assertSame(1, $this->countPostsWithTitle($firstPayload['post_title']));
    }

    /**
     * A different key is a distinct write and creates a second resource.
     *
     * @return void
     */
    public function testNewKeyCreatesNewResource(): void
    {
        $token = bin2hex(random_bytes(6));
        $payload = [
            'post_title' => 'Idempotent New Key ' . $token,
            'post_content' => '<p>Shared body</p>',
        ];

        $firstBody = $this->assertApiResponse($this->createPost($payload, 'new-key-one-' . $token), 201);
        $secondBody = $this->assertApiResponse($this->createPost($payload, 'new-key-two-' . $token), 201);

        $this->assertNotSame($this->createdPostId($firstBody), $this->createdPostId($secondBody));
        $this->assertSame(2, $this->countPostsWithTitle($payload['post_title']));
    }
}
