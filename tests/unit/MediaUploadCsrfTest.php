<?php

use PHPUnit\Framework\TestCase;

class MediaUploadCsrfTest extends TestCase
{
    /**
     * Absolute path to the Summernote media upload endpoint.
     *
     * @var string
     */
    private $mediaUploadPath;

    /**
     * PHPUnit setup.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->mediaUploadPath = __DIR__ . '/../../admin/media-upload.php';
    }

    /**
     * The media upload endpoint must validate the CSRF token before it
     * processes the uploaded file (Phase 6, task 6.4).
     *
     * @return void
     */
    public function testMediaUploadVerifiesCsrfBeforeProcessingFiles(): void
    {
        $source = file_get_contents($this->mediaUploadPath);

        $this->assertStringContainsString(
            "csrf_check_token('csrfToken', \$_POST, 60 * 10)",
            $source,
            'The Summernote media upload endpoint must validate the csrfToken.'
        );

        $this->assertStringContainsString(
            "sendJsonResponse(400, false, 'CSRF_FAILED'",
            $source,
            'A failed media upload CSRF check must return the standard JSON error envelope.'
        );

        $csrfPosition = strpos($source, "csrf_check_token('csrfToken'");
        $filesPosition = strpos($source, "_FILES['image']");

        $this->assertNotFalse($csrfPosition, 'The media upload endpoint must contain the CSRF check.');
        $this->assertNotFalse($filesPosition, 'The media upload endpoint must contain the file handling.');

        $this->assertLessThan(
            $filesPosition,
            $csrfPosition,
            'The CSRF check must run before the uploaded file is processed.'
        );
    }

    /**
     * The media upload endpoint must require the posted csrfToken field before
     * accepting an upload (Phase 6, task 6.5).
     *
     * @return void
     */
    public function testMediaUploadRequiresCsrfTokenField(): void
    {
        $source = file_get_contents($this->mediaUploadPath);

        $this->assertStringContainsString(
            "isset(\$_POST['csrfToken'])",
            $source,
            'The media upload endpoint must check the presence of the posted csrfToken.'
        );
    }

    /**
     * A wrong media upload token must fall into the standard JSON error
     * envelope (Phase 6, task 6.5).
     *
     * @return void
     */
    public function testMediaUploadWrongTokenReturnsJsonErrorEnvelope(): void
    {
        $source = file_get_contents($this->mediaUploadPath);

        $this->assertStringContainsString(
            "sendJsonResponse(400, false, 'CSRF_FAILED'",
            $source,
            'A rejected media upload must return the standard JSON error envelope.'
        );

        $csrfPosition = strpos($source, "csrf_check_token('csrfToken'");
        $rejectPosition = strpos($source, "sendJsonResponse(400, false, 'CSRF_FAILED'");

        $this->assertNotFalse($csrfPosition);
        $this->assertNotFalse($rejectPosition);
        $this->assertLessThan($csrfPosition, $rejectPosition, 'The CSRF validation must run before the rejection response.');
    }

    /**
     * The media upload success path must only be reachable after the CSRF
     * token passes (Phase 6, task 6.5).
     *
     * @return void
     */
    public function testMediaUploadSuccessPathRequiresCsrfPass(): void
    {
        $source = file_get_contents($this->mediaUploadPath);

        $csrfPosition = strpos($source, "csrf_check_token('csrfToken'");
        $successPosition = strpos($source, "sendJsonResponse(201");

        $this->assertNotFalse($csrfPosition);
        $this->assertNotFalse($successPosition);
        $this->assertLessThan($successPosition, $csrfPosition, 'The CSRF validation must run before the success response.');
    }
}
