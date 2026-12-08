<?php
/**
 * Media Authorization Tests
 *
 * Security regression coverage for the RCE remediation plan -
 * Phase 5 (finding F7): media updates must be keyed on the verified URL
 * media id and must never be selected through a client-supplied media id.
 *
 * @package Scriptlog\Tests
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\AppException;

class MediaAuthorizationTest extends TestCase
{
    /**
     * Media service under test.
     *
     * @var MediaService
     */
    private $mediaService;

    /**
     * Media DAO mock.
     *
     * @var MediaDao
     */
    private $mediaDaoMock;

    /**
     * Download model mock.
     *
     * @var DownloadModel
     */
    private $downloadModelMock;

    /**
     * Form validator mock.
     *
     * @var FormValidator
     */
    private $validatorMock;

    /**
     * Sanitize mock.
     *
     * @var Sanitize
     */
    private $sanitizeMock;

    /**
     * PHPUnit setup.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->mediaDaoMock = $this->createMock(\MediaDao::class);
        $this->downloadModelMock = $this->createMock(\DownloadModel::class);
        $this->validatorMock = $this->createMock(\FormValidator::class);
        $this->sanitizeMock = $this->createMock(\Sanitize::class);

        $this->mediaService = new \MediaService(
            $this->mediaDaoMock,
            $this->downloadModelMock,
            $this->validatorMock,
            $this->sanitizeMock
        );
    }

    /**
     * The media update flow must key the service on the verified URL media
     * id and never on a client-supplied media id from the POST body.
     *
     * @return void
     */
    public function testMediaUpdateUsesVerifiedUrlMediaId(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/controller/MediaController.php');

        $this->assertStringNotContainsString(
            "setMediaId(distill_post_request(\$filters)['media_id'])",
            $source,
            'Media updates must not select the record via the client-supplied media id.'
        );
    }

    /**
     * An author may not update media owned by another user.
     *
     * @return void
     */
    public function testAuthorCannotUpdateAnotherAuthorsMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $this->mediaDaoMock->method('findMediaById')
            ->willReturn(['ID' => 7, 'media_user' => 'editor', 'media_filename' => 'photo.jpg']);

        $this->mediaService->setMediaId(7);

        $this->expectException(AppException::class);

        $this->mediaService->modifyMedia();
    }

    /**
     * The media owner may update their own media.
     *
     * @return void
     */
    public function testOwnerCanUpdateOwnMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'editor';

        $this->mediaDaoMock->method('findMediaById')
            ->willReturn(['ID' => 7, 'media_user' => 'editor', 'media_filename' => 'photo.jpg']);

        $this->mediaService->setMediaId(7);
        $this->mediaService->setMediaFilename('photo.jpg');

        $this->mediaDaoMock->expects($this->once())->method('updateMedia')->willReturn(null);

        $this->mediaService->modifyMedia();
    }

    /**
     * An administrator may update any media record.
     *
     * @return void
     */
    public function testAdministratorCanUpdateAnyMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'administrator';

        $this->mediaDaoMock->method('findMediaById')
            ->willReturn(['ID' => 7, 'media_user' => 'author', 'media_filename' => 'photo.jpg']);

        $this->mediaService->setMediaId(7);
        $this->mediaService->setMediaFilename('photo.jpg');

        $this->mediaDaoMock->expects($this->once())->method('updateMedia')->willReturn(null);

        $this->mediaService->modifyMedia();
    }

    /**
     * A media update must be rejected when the POST media id differs from the
     * verified URL media id.
     *
     * @return void
     */
    public function testMediaUpdateRejectsMismatchedPostAndUrlMediaId(): void
    {
        $source = file_get_contents(__DIR__ . '/../../lib/controller/MediaController.php');

        $this->assertStringContainsString(
            'isset($_POST[\'media_id\']) && (int)$_POST[\'media_id\'] !== (int)$id',
            $source,
            'Media update must reject a POST media id that differs from the verified URL media id.'
        );
    }
}
