<?php

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class MediaService
 *
 * @category Service Class
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.0
 *
 */

use Scriptlog\Core\AppException;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Model\DownloadModel;

final class MediaService
{
    /**
     * Id
     *
     * @var integer
     *
     */
    private $mediaId;

    /**
     * Media's filename
     *
     * @var string
     *
     */
    private $media_filename;

    /**
     * Caption
     *
     * @var string
     *
     */
    private $media_caption;

    /**
     * Media's type
     *
     * @var string
     *
     */
    private $media_type;

    /**
     * Media's target
     *
     * @var string
     *
     */
    private $media_target;

    /**
     * Media's user
     *
     * @var string
     *
     */
    private $media_user;

    /**
     * Media's access
     *
     * @var string
     *
     */
    private $media_access;

    /**
     * Media's status
     *
     * @var string
     *
     */
    private $media_status;

    /**
     * Media metadata key
     *
     * @var string
     *
     */
    private $meta_key;

    /**
     * meta_value
     *
     * @var string
     *
     */
    private $meta_value;

    /**
     * media_identifier
     *
     * @var string
     *
     */
    private $media_identifier;

    /**
     * before_expired
     *
     * @var string
     *
     */
    private $before_expired;

    /**
     * ip_address
     *
     * @var string
     *
     */
    private $ip_address;

    /**
     * mediaDao
     *
     * @var object
     */
    private $mediaDao;

    /**
     * validator
     *
     * @var object
     */
    private $validator;

    /**
     * sanitizer
     *
     * @var object
     */
    private $sanitizer;

    /**
     * downloadModel
     *
     * @var object
     *
     */
    private $downloadModel;

    /**
     * Initialize an intanciates of class properties or method
     *
     * @param MediaDao $mediaDao
     * @param DownloadModel $downloadModel
     * @param FormValidator $validator
     * @param Sanitize $sanitizer
     *
     */
    public function __construct(MediaDao $mediaDao, DownloadModel $downloadModel, FormValidator $validator, Sanitize $sanitizer)
    {

        $this->mediaDao  = $mediaDao;
        $this->validator = $validator;
        $this->sanitizer = $sanitizer;
        $this->downloadModel = $downloadModel;
    }

    /**
     * set media id
     *
     * @param integer $mediaId
     *
     */
    public function setMediaId($mediaId)
    {
        $this->mediaId = $mediaId;
    }

    /**
     * set media filename
     *
     * @param string $filename
     *
     */
    public function setMediaFilename($filename)
    {
        $this->media_filename = $filename;
    }

    /**
     * set media caption
     *
     * @param string $caption
     *
     */
    public function setMediaCaption($caption)
    {
        $this->media_caption = $caption;
    }

    /**
     * Set media type
     *
     * @param string $type
     *
     */
    public function setMediaType($type)
    {
        $this->media_type = $type;
    }

    /**
     * Set media target
     *
     * @param string $target
     *
     */
    public function setMediaTarget($target)
    {
        $this->media_target = $target;
    }

    /**
     * Set media user
     *
     * @param string $user
     *
     */
    public function setMediaUser($user)
    {
        $this->media_user = $user;
    }

    /**
     * Set media access
     *
     * @param mixed $access
     *
     */
    public function setMediaAccess($access)
    {
        $this->media_access = $access;
    }

    /**
     * Set media status
     *
     * @param string $status
     *
     */
    public function setMediaStatus($status)
    {
        $this->media_status = $status;
    }

    /**
     * Set media metadata key
     *
     * @param string $meta_key
     *
     */
    public function setMediaKey($meta_key)
    {
        $this->meta_key = $meta_key;
    }

    /**
     * Set media metadata value
     *
     * @param string $value
     *
     */
    public function setMediaValue($value)
    {
        $this->meta_value = $value;
    }

    /**
     * setMediaIdentifier
     *
     * @param string $media_identifier
     *
     */
    public function setMediaIdentifier($media_identifier)
    {
        $this->media_identifier = $media_identifier;
    }

    /**
     * setBeforeExpired
     *
     * @param string $before_expired
     *
     */
    public function setBeforeExpired($before_expired)
    {
        $this->before_expired = $before_expired;
    }

    /**
     * setIpAddress
     *
     * @param string $ip_address
     *
     */
    public function setIpAddress($ip_address)
    {
        $this->ip_address = $ip_address;
    }

    /**
     * Grab all media
     * retrieve all media records
     *
     * @param string $orderBy
     *
     */
    public function grabAllMedia($orderBy = 'ID', $user_level = null)
    {
        $orderBySanitized = function_exists('sanitize_sql_orderby') ? sanitize_sql_orderby($orderBy) : "";
        return $this->mediaDao->findAllMedia($orderBySanitized, $user_level);
    }

    /**
     * GrabMedia
     * retrieve a single record of media
     *
     * @param integer $id
     * @return mixed
     *
     */
    public function grabMedia($id)
    {
        return $this->mediaDao->findMediaById($id, $this->sanitizer);
    }

    /**
     * Grab media meta
     * retrieve a single record of media properties(meta)
     *
     * @param integer $id
     * @return mixed
     *
     */
    public function grabMediaMeta($id, $filename)
    {
        return $this->mediaDao->findMediaMetaValue($id, $filename, $this->sanitizer);
    }

    /**
     * Add media
     * create new media record
     *
     * @return mixed
     *
     */
    public function addMedia()
    {

        $this->validator->sanitize($this->media_caption, 'string');
        $this->validator->sanitize($this->media_filename, 'string');
        $this->validator->sanitize($this->media_user, 'string');

        return $this->mediaDao->createMedia([
          'media_filename' => $this->media_filename,
          'media_caption' => $this->media_caption,
          'media_type' => $this->media_type,
          'media_target' => $this->media_target,
          'media_user' => $this->media_user,
          'media_access' => $this->media_access,
          'media_status' => $this->media_status
        ]);
    }

    /**
     * AddMediaMeta()
     *
     */
    public function addMediaMeta()
    {
        $this->validator->sanitize($this->mediaId, 'int');
        $this->validator->sanitize($this->meta_key, 'string');
        $this->validator->sanitize($this->meta_value, 'string');

        return $this->mediaDao->createMediaMeta([
          'media_id' => $this->mediaId,
          'meta_key' => $this->meta_key,
          'meta_value' => $this->meta_value
        ]);
    }

    /**
     * addMediaDownload
     *
     */
    public function addMediaDownload()
    {

        $this->validator->sanitize($this->mediaId, 'int');

        return $this->downloadModel->createMediaDownload([
           'media_id' => $this->mediaId,
           'media_identifier' => $this->media_identifier,
           'before_expired' => $this->before_expired,
           'ip_address' => $this->ip_address
         ]);
    }

    /**
     * Decide whether an acting user may mutate a media record.
     *
     * Administrators and managers may mutate any media record; every other
     * acting user may mutate only media they own. An empty or unknown acting
     * level is denied.
     *
     * @param mixed $actingLevel Acting user's privilege level
     * @param mixed $mediaUser Media record owner level
     * @return bool True when the mutation is allowed
     */
    public static function isMediaMutationAllowed($actingLevel, $mediaUser): bool
    {
        if (!is_string($actingLevel) || $actingLevel === '') {
            return false;
        }

        if (in_array($actingLevel, array('administrator', 'manager'), true)) {
            return true;
        }

        return is_string($mediaUser) && $actingLevel === $mediaUser;
    }

    /**
     * Authorize the acting user to mutate the media record.
     *
     * Administrators and managers may mutate any media record; the owner of
     * the media record may mutate their own record. Any other acting user is
     * denied with a typed domain exception (RCE remediation plan - Phase 5).
     *
     * @return void
     * @throws AppException When the acting user is not allowed to mutate media
     */
    private function assertMediaMutationAllowed(): void
    {
        $actingLevel = user_privilege();
        $media = $this->mediaDao->findMediaById($this->mediaId, $this->sanitizer);
        $ownerLevel = (is_array($media) && isset($media['media_user'])) ? (string) $media['media_user'] : '';

        if (!self::isMediaMutationAllowed($actingLevel, $ownerLevel)) {
            throw new AppException('You do not have permission to modify this media.');
        }
    }

    /**
     * Updating media record
     *
     * @return object
     *
     */
    public function modifyMedia()
    {

        $this->validator->sanitize($this->mediaId, 'int');
        $this->validator->sanitize($this->media_caption, 'string');

        $this->assertMediaMutationAllowed();

        if (empty($this->media_filename)) {
            return $this->mediaDao->updateMedia($this->sanitizer, [
                'media_caption' => $this->media_caption,
                'media_target' => $this->media_target,
                'media_access' => $this->media_access,
                'media_status' => $this->media_status
            ], $this->mediaId);
        }

        return $this->mediaDao->updateMedia($this->sanitizer, [
            'media_filename' => $this->media_filename,
            'media_caption' => $this->media_caption,
            'media_type'   => $this->media_type,
            'media_target' => $this->media_target,
            'media_access' => $this->media_access,
            'media_status' => $this->media_status
        ], $this->mediaId);
    }

    /**
     * ModifyMetaMedia()
     *
     * @return mixed
     *
     */
    public function modifyMediaMeta()
    {
        $this->validator->sanitize($this->mediaId, 'int');

        $this->assertMediaMutationAllowed();

        if (!empty($this->meta_key)) {
            return $this->mediaDao->updateMediaMeta($this->sanitizer, [
                'meta_key' => $this->meta_key,
                'meta_value' => $this->meta_value
            ], $this->mediaId);
        }
    }

    /**
     * modifyMediaDownload
     *
     */
    public function modifyMediaDownload()
    {
        $this->validator->sanitize($this->mediaId, 'int');

        $this->assertMediaMutationAllowed();

        return $this->downloadModel->updateMediaDownload($this->sanitizer, [
          'media_identifier' => $this->media_identifier,
          'before_expired' => $this->before_expired,
          'ip_address' => $this->ip_address
        ], $this->mediaId);
    }

    /**
     * Removes media record
     * if there is a file inside media directory, delete it
     *
     */
    public function removeMedia()
    {

        $this->validator->sanitize($this->mediaId, 'int');

        $data_media = $this->mediaDao->findMediaById($this->mediaId, $this->sanitizer);
        if (!$data_media) {
            direct_page('index.php?load=media&error=mediaNotFound', 404);
        }

        $this->assertMediaMutationAllowed();

        $filename = basename($data_media['media_filename']);
        $filetype = $data_media['media_type'];

        if ($filename !== '') {
            if (!preg_match('/^(?:[a-z0-9_-]|\.(?!\.))+$/iD', $filename)) {
                scriptlog_error("Bad filename", E_USER_WARNING);
            }

            $group = get_mime_group($filetype);

            switch ($group) {
                case 'audio':
                    if (is_readable(__DIR__ . '/../../public/files/audio/' . $filename)) {
                        unlink(__DIR__ . '/../../public/files/audio/' . $filename);
                    }

                    break;

                case 'doc':
                    if (is_readable(__DIR__ . '/../../public/files/docs/' . $filename)) {
                        unlink(__DIR__ . '/../../public/files/docs/' . $filename);
                    }

                    break;

                case 'video':
                    if (is_readable(__DIR__ . '/../../public/files/video/' . $filename)) {
                        unlink(__DIR__ . '/../../public/files/video/' . $filename);
                    }

                    break;

                default:
                    # default delete file image

                    if (is_readable(__DIR__ . '/../../public/files/pictures/' . $filename)) {
                        // get file basename for remove webp image format
                        $file_basename = substr($filename, 0, strripos($filename, '.'));

                        unlink(__DIR__ . '/../../' . APP_IMAGE . $filename);
                        unlink(__DIR__ . '/../../' . APP_IMAGE_LARGE . 'large_' . $filename);
                        unlink(__DIR__ . '/../../' . APP_IMAGE_MEDIUM . 'medium_' . $filename);
                        unlink(__DIR__ . '/../../' . APP_IMAGE_SMALL . 'small_' . $filename);
                        unlink(__DIR__ . '/../../' . APP_IMAGE . $file_basename . '.webp');
                        unlink(__DIR__ . '/../../' . APP_IMAGE_LARGE . 'large_' . $file_basename . '.webp');
                        unlink(__DIR__ . '/../../' . APP_IMAGE_MEDIUM . 'medium_' . $file_basename . '.webp');
                        unlink(__DIR__ . '/../../' . APP_IMAGE_SMALL . 'small_' . $file_basename . '.webp');
                    }

                    break;
            }
        }

        return $this->mediaDao->deleteMedia($this->mediaId, $this->sanitizer);
    }

    /**
     * Drop down media target
     *
     * @param string $selected
     * @return string
     *
     */
    public function mediaTargetDropDown($selected = "")
    {
        return $this->mediaDao->dropDownMediaTarget($selected);
    }

    /**
     * Drop down media access
     *
     * @param string $selected
     * @return string
     *
     */
    public function mediaAccessDropDown($selected = "")
    {
        return $this->mediaDao->dropDownMediaAccess($selected);
    }

    /**
     * Drop down media status
     *
     * @param string $selected
     * @return string
     *
     */
    public function mediaStatusDropDown($selected = "")
    {
        return $this->mediaDao->dropDownMediaStatus($selected);
    }

    /**
     * isMediaUser
     *
     * Checking if user's session level available then return it
     *
     * @return string
     *
     */
    public function isMediaUser()
    {
        return user_privilege();
    }

    /**
     * Total media libray on database record
     *
     * @param array $data default value = null
     * @return integer|number
     *
     */
    public function totalMedia(array $data = [])
    {
        return $this->mediaDao->totalMediaRecords($data);
    }
}
