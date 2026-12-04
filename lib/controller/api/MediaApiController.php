<?php

namespace Scriptlog\Controller\Api;

// Psalm folds this guard to true because lib/common.php declares SCRIPTLOG;
// it still protects direct HTTP access, where the bootstrap never ran.
/** @psalm-suppress ParadoxicalCondition */
defined('SCRIPTLOG') || die("Direct access not permitted");

use Scriptlog\Controller\ApiController;
use Scriptlog\Core\ApiAuth;
use Scriptlog\Core\ApiHateoas;
use Scriptlog\Core\ApiResponse;
use Scriptlog\Core\ScriptlogCryptonize;
use Scriptlog\Dao\ApiIdempotencyDao;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Dao\UserDao;

final class MediaApiController extends ApiController
{
    /**
     * Upload authentication is enforced per action, not by the base gate.
     *
     * A browser/Summernote client authenticates with an admin session while a
     * mobile authoring client presents an API key or Bearer token. Both are
     * valid, so upload() decides instead of the constructor's blanket 401.
     *
     * @var bool
     */
    protected $requiresAuth = false;

    /**
     * @var MediaDao
     */
    private $mediaDao;

    /**
     * @var UserDao
     */
    private $userDao;

    /**
     * Constructor
     *
     * All dependencies are optional so ApiRouter can keep building this
     * controller with no arguments; tests pass mocks instead.
     *
     * @param MediaDao|null $mediaDao Data access for media records
     * @param UserDao|null $userDao Data access for user lookups
     */
    public function __construct(?MediaDao $mediaDao = null, ?UserDao $userDao = null)
    {
        parent::__construct();

        $this->mediaDao = $mediaDao !== null ? $mediaDao : new MediaDao();
        $this->userDao = $userDao !== null ? $userDao : new UserDao();
    }

    /**
     * Upload image for Summernote
     *
     * POST /api/v1/media/upload
     */
    public function upload()
    {
        // Accept either a browser admin session (Summernote) or an API-key /
        // Bearer identity (mobile authoring clients).
        if (!$this->authenticateRequest()) {
            ApiResponse::unauthorized('Authentication required: admin session, API key, or Bearer token');
            return;
        }

        // Verify user level (must be at least contributor)
        $allowedLevels = ['administrator', 'manager', 'editor', 'author', 'contributor'];
        if (!in_array(ApiAuth::getUserLevel(), $allowedLevels)) {
            ApiResponse::forbidden('Insufficient permissions');
            return;
        }

        // CSRF validation via ApiAuth
        ApiAuth::validateCsrfForWrite();

        // Idempotency-Key: replay the original upload outcome on safe retries,
        // or reject the retry when the payload differs from the stored one.
        $idempotencyKey = $this->getIdempotencyKey();

        if ($idempotencyKey !== null) {
            $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
            $storedCreateRecord = $this->findIdempotencyRecord($idempotencyKey);
            $action = $this->evaluateIdempotency($storedCreateRecord, $createFingerprint);

            if ($action === 'replay') {
                $this->replayIdempotentCreate($storedCreateRecord);
                return;
            }

            if ($action === 'conflict') {
                ApiResponse::conflict('Idempotency-Key was already used with a different request payload');
                return;
            }
        }

        // Get post_id if provided (for linking image to post)
        $postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : null;

        // Check if file was uploaded
        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            ApiResponse::badRequest('No image uploaded or upload error');
            return;
        }

        $file = $_FILES['image'];

        // Validate file type
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];
        $fileType = mime_content_type($file['tmp_name']);

        if (!in_array($fileType, $allowedTypes)) {
            ApiResponse::badRequest('Invalid file type. Only JPEG, PNG, GIF, WebP, and BMP are allowed.');
            return;
        }

        // Validate file size (max 5MB)
        $maxSize = 5 * 1024 * 1024;
        if ($file['size'] > $maxSize) {
            ApiResponse::badRequest('File size exceeds maximum allowed (5MB)');
            return;
        }

        // Generate unique filename
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $newFilename = uniqid() . '_' . time() . '.' . $fileExtension;

        // Use existing upload_photo() function to resize to 3 sizes + WebP
        upload_photo(
            $file['tmp_name'],
            $file['size'],
            $fileType,
            $newFilename
        );

        // Save to database via MediaDao
        $mediaId = $this->mediaDao->createMedia([
            'media_filename' => $newFilename,
            'media_caption' => '',
            'media_type' => 'image',
            'media_target' => 'blog',
            'media_user' => ApiAuth::getUserLogin(),
            'media_access' => 'public',
            'media_status' => 1
        ]);

        // Link image to post via tbl_mediameta (only if post_id provided)
        if (!empty($postId)) {
            $this->mediaDao->createMediaMeta([
                'media_id' => $mediaId,
                'meta_key' => 'post_id',
                'meta_value' => (string)$postId
            ]);
        }

        // Return direct filesystem URL for fast loading
        $imageUrl = app_url() . '/public/files/pictures/' . $newFilename;
        $createdPayload = [
            'url' => $imageUrl,
            'filename' => $newFilename,
            'media_id' => $mediaId,
            'post_id' => $postId
        ];

        // Persist the upload outcome so safe retries can replay it.
        if ($idempotencyKey !== null) {
            $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
            $idempotencyDao = $this->getIdempotencyDao();
            $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
            $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_CREATED, json_encode($createdPayload), $mediaId);
        }

        $hateoas = new ApiHateoas($this->getAppUrl());
        ApiResponse::created($createdPayload, 'Image uploaded successfully', $hateoas->rootLinks());
    }

    /**
     * Allow multipart/form-data uploads.
     *
     * The base controller only accepts JSON and urlencoded bodies; image
     * uploads are multipart by definition, so this endpoint adds that content
     * type and delegates everything else to the base rules.
     *
     * {@inheritDoc}
     * @see ApiController::validateContentType()
     *
     * @return void
     */
    protected function validateContentType()
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (stripos($contentType, 'multipart/form-data') !== false) {
            return;
        }

        parent::validateContentType();
    }

    /**
     * Authenticate an upload request from any supported credential.
     *
     * The base controller already resolved an API-key or Bearer identity when
     * one was presented, so that identity is accepted as-is. Otherwise the
     * browser path (admin session or encrypted auth cookie) is tried.
     *
     * @return bool True when the request carries a usable identity
     */
    private function authenticateRequest()
    {
        if ($this->isAuthenticated()) {
            return true;
        }

        return $this->authenticateAdminSession();
    }

    /**
     * Authenticate via admin session or auth cookie
     *
     * Sets ApiAuth state on success so that ApiAuth::getUser()
     * and related methods work consistently.
     *
     * @return bool
     */
    private function authenticateAdminSession()
    {
        $userLogin = null;
        $userLevel = null;

        // Method 1: Check session variables
        if (isset($_SESSION['scriptlog_session_login']) && !empty($_SESSION['scriptlog_session_login'])) {
            $userLogin = $_SESSION['scriptlog_session_login'];
            $userLevel = $_SESSION['scriptlog_session_level'] ?? '';
        }
        // Method 2: Check auth cookie (for AJAX requests from admin panel)
        elseif (isset($_COOKIE['scriptlog_auth']) && !empty($_COOKIE['scriptlog_auth'])) {
            try {
                $cipherKey = ScriptlogCryptonize::scriptlogCipherKey();
                $userLogin = ScriptlogCryptonize::scriptlogDecipher($_COOKIE['scriptlog_auth'], $cipherKey);
                if (!empty($userLogin)) {
                    $user = $this->userDao->getUserByLogin($userLogin);
                    if ($user) {
                        $userLevel = $user['user_level'];
                    }
                }
            } catch (\Throwable $e) {
                return false;
            }
        }

        if (empty($userLogin)) {
            return false;
        }

        ApiAuth::setSessionUser([
            'user_login' => $userLogin,
            'user_level' => $userLevel ?? ''
        ]);

        return true;
    }
}
