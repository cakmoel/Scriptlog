<?php
/**
 * MediaApiController Test
 *
 * Unit tests for Scriptlog\Controller\Api\MediaApiController driven through
 * the subprocess runner (ApiTestCase::runController). Controller actions
 * terminate the process via ApiResponse::send(), so each action runs in an
 * isolated PHP process against the seeded test database.
 *
 * Auth: upload() accepts either an admin session (browser/Summernote) or a
 * valid API-key / Bearer identity (mobile authoring clients). The controller
 * therefore disables the base-class requiresAuth gate and enforces the
 * session-or-token choice itself, which keeps the 401 envelope for callers
 * that present neither.
 *
 * Implementation notes (deviations from the plan table): invalid upload types
 * return 400 (not 422), and unauthenticated uploads are rejected with 401.
 * A successful upload writes image files to public/files/pictures/, so it is
 * intentionally not exercised at the unit level to avoid filesystem side
 * effects.
 *
 * @package Scriptlog\Tests
 */

require_once __DIR__ . '/../ApiTestCase.php';
require_once __DIR__ . '/../fixtures/ApiDataFixture.php';

class MediaApiControllerTest extends ApiTestCase
{
    /**
     * @var string Fully-qualified controller class under test.
     */
    private const CONTROLLER = \Scriptlog\Controller\Api\MediaApiController::class;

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
     * Build the admin session payload used by authenticateAdminSession().
     *
     * @return array
     */
    private function adminSession()
    {
        return [
            'scriptlog_session_login' => 'administrator',
            'scriptlog_session_level' => 'administrator',
        ];
    }

    /**
     * upload() returns 401 when no admin session is present.
     *
     * @return void
     */
    public function testUploadRejectsUnauthenticatedRequest()
    {
        $result = $this->runController(
            self::CONTROLLER,
            'upload',
            [],
            ['server' => ['REQUEST_METHOD' => 'POST']]
        );

        $body = $this->assertApiResponse($result, 401, false);
        $this->assertSame('UNAUTHORIZED', $body['error']['code'] ?? null);
    }

    /**
     * upload() returns 400 when no file is attached.
     *
     * @return void
     */
    public function testUploadReturns400WithoutFile()
    {
        $result = $this->runController(
            self::CONTROLLER,
            'upload',
            [],
            [
                'api_key' => ApiDataFixture::getApiKey(),
                'session' => $this->adminSession(),
                'server' => ['REQUEST_METHOD' => 'POST'],
            ]
        );

        $body = $this->assertApiResponse($result, 400, false);
        $this->assertSame('BAD_REQUEST', $body['error']['code'] ?? null);
    }

    /**
     * upload() accepts an API-key identity without any admin session.
     *
     * Mobile authoring clients authenticate with a header-based credential,
     * not a browser session. Reaching the file validation stage (400) proves
     * the API-key path passed authentication instead of failing with 401.
     *
     * @return void
     */
    public function testUploadAcceptsApiKeyWithoutAdminSession()
    {
        $result = $this->runController(
            self::CONTROLLER,
            'upload',
            [],
            [
                'api_key' => ApiDataFixture::getApiKey(),
                'server' => ['REQUEST_METHOD' => 'POST'],
            ]
        );

        $body = $this->assertApiResponse($result, 400, false);
        $this->assertSame('BAD_REQUEST', $body['error']['code'] ?? null);
    }

    /**
     * upload() accepts an admin session without an API key.
     *
     * Browser/Summernote clients authenticate with the admin session only and
     * must send the session CSRF token, which the runner installs here.
     *
     * @return void
     */
    public function testUploadAcceptsAdminSessionWithoutApiKey()
    {
        $result = $this->runController(
            self::CONTROLLER,
            'upload',
            [],
            [
                'session' => array_merge($this->adminSession(), ['csrf_api_write' => 'session-csrf-token']),
                'server' => [
                    'REQUEST_METHOD' => 'POST',
                    'HTTP_X_CSRF_TOKEN' => 'session-csrf-token',
                ],
            ]
        );

        $body = $this->assertApiResponse($result, 400, false);
        $this->assertSame('BAD_REQUEST', $body['error']['code'] ?? null);
    }

    /**
     * upload() keeps CSRF protection for session-authenticated writes.
     *
     * @return void
     */
    public function testUploadRequiresCsrfTokenForSessionAuth()
    {
        $result = $this->runController(
            self::CONTROLLER,
            'upload',
            [],
            [
                'session' => $this->adminSession(),
                'server' => ['REQUEST_METHOD' => 'POST'],
            ]
        );

        $body = $this->assertApiResponse($result, 403, false);
        $this->assertSame('CSRF_MISSING', $body['error']['code'] ?? null);
    }

    /**
     * upload() accepts multipart/form-data bodies.
     *
     * The base controller only allows JSON and urlencoded writes; the upload
     * endpoint must not reject a browser/mobile multipart request with 415.
     *
     * @return void
     */
    public function testUploadAcceptsMultipartFormData()
    {
        $result = $this->runController(
            self::CONTROLLER,
            'upload',
            [],
            [
                'api_key' => ApiDataFixture::getApiKey(),
                'server' => [
                    'REQUEST_METHOD' => 'POST',
                    'CONTENT_TYPE' => 'multipart/form-data; boundary=----phpunit',
                ],
            ]
        );

        $body = $this->assertApiResponse($result, 400, false);
        $this->assertSame('BAD_REQUEST', $body['error']['code'] ?? null);
    }

    /**
     * upload() returns 400 for an unsupported file type.
     *
     * @return void
     */
    public function testUploadRejectsInvalidFileType()
    {
        $badFile = tempnam(sys_get_temp_dir(), 'api-media');
        file_put_contents($badFile, 'MZ fake executable content');

        try {
            $result = $this->runController(
                self::CONTROLLER,
                'upload',
                [],
                [
                    'api_key' => ApiDataFixture::getApiKey(),
                    'session' => $this->adminSession(),
                    'files' => [
                        'image' => [
                            'name' => 'bad.exe',
                            'type' => 'application/octet-stream',
                            'tmp_name' => $badFile,
                            'error' => UPLOAD_ERR_OK,
                            'size' => filesize($badFile),
                        ],
                    ],
                    'server' => ['REQUEST_METHOD' => 'POST'],
                ]
            );
        } finally {
            @unlink($badFile);
        }

        $body = $this->assertApiResponse($result, 400, false);
        $this->assertSame('BAD_REQUEST', $body['error']['code'] ?? null);
    }
}
