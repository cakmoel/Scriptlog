<?php
/**
 * Media Authorization Tests
 *
 * Security regression coverage for media ownership enforcement:
 * - Phase 5 (finding F7): media updates must be keyed on the verified URL
 *   media id and must never be selected through a client-supplied media id.
 * - December 2026 audit finding `media/delete-idor`: owners may delete only
 *   their own media, while administrators and managers may delete any media.
 * - Sibling media mutation, post media-cleanup and upload-owner paths use the
 *   same role-level ownership rule.
 *
 * @package Scriptlog\Tests
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\AppException;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Dao\PostDao;
use Scriptlog\Model\DownloadModel;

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
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Cookie snapshot.
     *
     * @var array
     */
    private $cookieSnapshot;

    /**
     * PHPUnit setup.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->cookieSnapshot = $_COOKIE;
        $_SESSION = array();
        $_COOKIE = array();

        $this->mediaDaoMock = $this->createMock(MediaDao::class);
        $this->downloadModelMock = $this->createMock(DownloadModel::class);
        $this->validatorMock = $this->createMock(FormValidator::class);
        $this->sanitizeMock = $this->createMock(Sanitize::class);

        $this->mediaService = new MediaService(
            $this->mediaDaoMock,
            $this->downloadModelMock,
            $this->validatorMock,
            $this->sanitizeMock
        );
    }

    /**
     * Restore global state after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = $this->sessionSnapshot;
        $_COOKIE = $this->cookieSnapshot;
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

    /**
     * An author may not delete media owned by another user.
     *
     * @return void
     */
    public function testAuthorCannotDeleteAnotherAuthorsMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $this->mediaDaoMock->method('findMediaById')->willReturn([
            'ID' => 7,
            'media_user' => 'administrator',
            'media_filename' => 'admin-photo.jpg',
            'media_type' => 'image/jpeg'
        ]);

        $this->mediaDaoMock->expects($this->never())->method('deleteMedia');

        $this->mediaService->setMediaId(7);

        $this->expectException(AppException::class);

        $this->mediaService->removeMedia();
    }

    /**
     * The media owner may delete their own media.
     *
     * @return void
     */
    public function testOwnerCanDeleteOwnMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $this->mediaDaoMock->method('findMediaById')->willReturn([
            'ID' => 7,
            'media_user' => 'author',
            'media_filename' => 'author-missing-photo.jpg',
            'media_type' => 'image/jpeg'
        ]);

        $this->mediaDaoMock->expects($this->once())
            ->method('deleteMedia')
            ->with(7, $this->sanitizeMock)
            ->willReturn(null);

        $this->mediaService->setMediaId(7);

        $this->assertNull($this->mediaService->removeMedia());
    }

    /**
     * An administrator may delete any media record.
     *
     * @return void
     */
    public function testAdministratorCanDeleteAnyMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'administrator';

        $this->mediaDaoMock->method('findMediaById')->willReturn([
            'ID' => 7,
            'media_user' => 'author',
            'media_filename' => 'admin-missing-photo.jpg',
            'media_type' => 'image/jpeg'
        ]);

        $this->mediaDaoMock->expects($this->once())
            ->method('deleteMedia')
            ->with(7, $this->sanitizeMock)
            ->willReturn(null);

        $this->mediaService->setMediaId(7);

        $this->assertNull($this->mediaService->removeMedia());
    }

    /**
     * A manager may delete media owned by another user.
     *
     * @return void
     */
    public function testManagerCanDeleteAnotherUsersMedia(): void
    {
        $_SESSION['scriptlog_session_level'] = 'manager';

        $this->mediaDaoMock->method('findMediaById')->willReturn([
            'ID' => 7,
            'media_user' => 'administrator',
            'media_filename' => 'manager-missing-photo.jpg',
            'media_type' => 'image/jpeg'
        ]);

        $this->mediaDaoMock->expects($this->once())
            ->method('deleteMedia')
            ->with(7, $this->sanitizeMock)
            ->willReturn(null);

        $this->mediaService->setMediaId(7);

        $this->assertNull($this->mediaService->removeMedia());
    }

    /**
     * Sibling media metadata mutations reject a non-owner.
     *
     * @return void
     */
    public function testAuthorCannotModifyAnotherUsersMediaMeta(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $this->mediaDaoMock->method('findMediaById')
            ->willReturn(['ID' => 7, 'media_user' => 'administrator', 'media_filename' => 'photo.jpg']);

        $this->mediaService->setMediaId(7);

        $this->expectException(AppException::class);

        $this->mediaService->modifyMediaMeta();
    }

    /**
     * Sibling media download mutations reject a non-owner.
     *
     * @return void
     */
    public function testAuthorCannotModifyAnotherUsersMediaDownload(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $this->mediaDaoMock->method('findMediaById')
            ->willReturn(['ID' => 7, 'media_user' => 'administrator', 'media_filename' => 'photo.jpg']);

        $this->mediaService->setMediaId(7);

        $this->expectException(AppException::class);

        $this->mediaService->modifyMediaDownload();
    }

    /**
     * The shared mutation predicate allows only owners and privileged roles.
     *
     * @return void
     */
    public function testMediaMutationPredicate(): void
    {
        $this->assertTrue(MediaService::isMediaMutationAllowed('administrator', 'author'));
        $this->assertTrue(MediaService::isMediaMutationAllowed('manager', 'administrator'));
        $this->assertTrue(MediaService::isMediaMutationAllowed('author', 'author'));
        $this->assertFalse(MediaService::isMediaMutationAllowed('author', 'administrator'));
        $this->assertFalse(MediaService::isMediaMutationAllowed('editor', 'author'));
        $this->assertFalse(MediaService::isMediaMutationAllowed('', ''));
        $this->assertFalse(MediaService::isMediaMutationAllowed(false, 'author'));
    }

    /**
     * Deleting a post must not delete media owned by another user.
     *
     * @return void
     */
    public function testRemovePostSkipsForeignOwnedMediaCleanup(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $postDao = $this->createMock(PostDao::class);
        $mediaDao = $this->createMock(MediaDao::class);
        $validator = $this->createMock(FormValidator::class);
        $sanitizer = $this->createMock(Sanitize::class);

        $postDao->method('findPost')->willReturn(['ID' => 12, 'media_id' => 7]);
        $mediaDao->method('findMediaBlog')->with(7)->willReturn([
            'ID' => 7,
            'media_filename' => 'foreign-post-photo.jpg',
            'media_user' => 'administrator'
        ]);
        $mediaDao->expects($this->never())->method('deleteMedia');
        $postDao->expects($this->once())->method('deletePost')->with(12, $sanitizer);

        $postService = new PostService($postDao, $validator, $sanitizer, null, $mediaDao);
        $postService->setPostId(12);
        $postService->removePost();
    }

    /**
     * Deleting a post still cleans up media owned by the acting author.
     *
     * @return void
     */
    public function testRemovePostDeletesOwnedMediaCleanup(): void
    {
        $_SESSION['scriptlog_session_level'] = 'author';

        $postDao = $this->createMock(PostDao::class);
        $mediaDao = $this->createMock(MediaDao::class);
        $validator = $this->createMock(FormValidator::class);
        $sanitizer = $this->createMock(Sanitize::class);

        $postDao->method('findPost')->willReturn(['ID' => 12, 'media_id' => 7]);
        $mediaDao->method('findMediaBlog')->with(7)->willReturn([
            'ID' => 7,
            'media_filename' => 'owned-post-photo.jpg',
            'media_user' => 'author'
        ]);
        $mediaDao->expects($this->once())->method('deleteMedia')->with(7, $sanitizer);
        $postDao->expects($this->once())->method('deletePost')->with(12, $sanitizer);

        $postService = new PostService($postDao, $validator, $sanitizer, null, $mediaDao);
        $postService->setPostId(12);
        $postService->removePost();
    }

    /**
     * Media upload endpoints must persist the uploader's role level as owner.
     *
     * Ownership checks compare user_privilege() against media_user, so storing
     * a login name there would break owner-scoped listing and mutation.
     *
     * @return void
     */
    public function testUploadEndpointsPersistRoleLevelAsMediaOwner(): void
    {
        $adminUpload = file_get_contents(__DIR__ . '/../../admin/media-upload.php');
        $apiUpload = file_get_contents(__DIR__ . '/../../lib/controller/api/MediaApiController.php');

        $this->assertStringContainsString("'media_user' => \$userLevel,", $adminUpload);
        $this->assertStringNotContainsString("'media_user' => \$session->scriptlog_session_login,", $adminUpload);
        $this->assertStringContainsString("'media_user' => ApiAuth::getUserLevel(),", $apiUpload);
        $this->assertStringNotContainsString("'media_user' => ApiAuth::getUserLogin(),", $apiUpload);
    }
}
