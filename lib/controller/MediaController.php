<?php

namespace Scriptlog\Controller;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class MediaController
 *
 * @category Class MediaController extends BaseApp
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.0
 * @SuppressWarnings(PHPMD.ElseExpression)
 *
 */

use Scriptlog\Core\ActionConst;
use Scriptlog\Core\AppException;
use Scriptlog\Core\BaseApp;
use Scriptlog\Core\LogError;
use Scriptlog\Core\Sanitize;
use Scriptlog\Core\View;
use Scriptlog\Service\MediaService;

final class MediaController extends BaseApp
{
    /**
     * View
     *
     * @var object
     *
     */
    private $view;

    /**
     * MediaService
     *
     * @var object
     *
     */
    private $mediaService;

    public const TIME_BEFORE_EXPIRED = 8;

    /**
     * Initialize object properties
     *
     * @param MediaService $mediaService
     *
     */
    public function __construct(MediaService $mediaService)
    {
        $this->mediaService = $mediaService;
    }

    /**
     * Retrieve all media items
     *
     * @inheritDoc
     * @see BaseApp::listItems()
     *
     */
    public function listItems()
    {

        $errors = array();
        $status = array();
        $checkError = true;
        $checkStatus = false;

        if (isset($_SESSION['error'])) {
            $checkError = false;
            ($_SESSION['error'] == 'mediaNotFound') ? array_push($errors, "Error: Media Not Found") : "";
            unset($_SESSION['error']);
        }

        if (isset($_SESSION['status'])) {
            $checkStatus = true;
            ($_SESSION['status'] == 'mediaAdded') ? array_push($status, "New media added") : "";
            ($_SESSION['status'] == 'mediaUpdated') ? array_push($status, "Media has been updated") : "";
            ($_SESSION['status'] == 'mediaDeleted') ? array_push($status, "Media deleted") : "";
            unset($_SESSION['status']);
        }

        $this->setView('all-media');
        $this->setPageTitle('Media Library');
        $this->view->set('pageTitle', $this->getPageTitle());

        if (!$checkError) {
            $this->view->set('errors', $errors);
        }

        if ($checkStatus) {
            $this->view->set('status', $status);
        }

        if ($this->mediaService->isMediaUser() == 'administrator') {
            $this->view->set('mediaTotal', $this->mediaService->totalMedia());
            $this->view->set('mediaLib', $this->mediaService->grabAllMedia());
        }

        if ($this->mediaService->isMediaUser() !== 'administrator') {
            $this->view->set('mediaTotal', $this->mediaService->totalMedia([$this->mediaService->isMediaUser()]));
            $this->view->set('mediaLib', $this->mediaService->grabAllMedia('ID', $this->mediaService->isMediaUser()));
        }

        return $this->view->render();
    }

    /**
     * insert
     *
     * {@inheritDoc}
     * @see BaseApp::insert()
     *
     */
    public function insert()
    {
        $errors = array();
        $checkError = true;

        if (isset($_POST['mediaFormSubmit'])) {
            $file_location = isset($_FILES['media']['tmp_name']) ? $_FILES['media']['tmp_name'] : null;
            $file_type = isset($_FILES['media']['type']) ? $_FILES['media']['type'] : null;
            $file_name = isset($_FILES['media']['name']) ? $_FILES['media']['name'] : null;
            $file_size = isset($_FILES['media']['size']) ? $_FILES['media']['size'] : null;
            $file_error = isset($_FILES['media']['error']) ? $_FILES['media']['error'] : null;

            $filters = ['media_caption' => FILTER_SANITIZE_SPECIAL_CHARS,
                        'media_target' => isset($_POST['media_target']) ? Sanitize::mildSanitizer($_POST['media_target']) : "",
                        'media_access' => isset($_POST['media_access']) ? Sanitize::mildSanitizer($_POST['media_access']) : ""
                      ];

            $form_fields = ['media_caption' => 200];

            $new_filename = generate_filename($file_name)['new_filename'];
            $file_extension = generate_filename($file_name)['file_extension'];

            try {
                $checkError = $this->validateMediaUpload($file_location, $file_error, $file_size, $filters, $form_fields, $errors, $checkError);

                if (!$checkError) {
                    $this->renderUploadForm($errors, $_POST);
                    return $this->view->render();
                }

                $media_metavalue = $this->buildMediaMetadata($file_extension, $file_name, $file_type, $file_size, $file_location);

                if (is_uploaded_file($file_location)) {
                    if ((false === check_file_extension($file_name)) || (false === check_mime_type(mime_type_dictionary(), $file_location))) {
                        $checkError = false;
                        array_push($errors, "Invalid file format");
                    } else {
                        upload_media($file_location, $file_type, $file_size, basename($new_filename));
                    }
                }

                if (!$checkError) {
                    $this->renderUploadForm($errors, $_POST);
                    return $this->view->render();
                }

                $this->saveMediaRecord($new_filename, $file_type, $filters, $media_metavalue);

                $_SESSION['status'] = "mediaAdded";
                direct_page('index.php?load=medialib&status=mediaAdded', 302);
            } catch (\Throwable $th) {
                LogError::setStatusCode(http_response_code());
                LogError::exceptionHandler($th);
            } catch (AppException $e) {
                LogError::setStatusCode(http_response_code());
                LogError::exceptionHandler($e);
            }
        }

        $this->renderUploadForm();
        return $this->view->render();
    }

    private function validateMediaUpload($file_location, $file_error, $file_size, $filters, $form_fields, &$errors, $checkError)
    {
        if (!csrf_check_token('csrfToken', $_POST, 60 * 10)) {
            header(($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1") . " 400 Bad Request", true, 400);
            $checkError = false;
            array_push($errors, "Sorry, unpleasant attempt detected!");
        }

        if ((! empty($_POST['media_caption'])) && (true === form_size_validation($form_fields))) {
            $checkError = false;
            array_push($errors, "Form data is longer than allowed");
        }

        if (false === sanitize_selection_box(distill_post_request($filters)['media_target'], ['blog' => 'Blog', 'download' => 'Download', 'gallery' => 'Gallery', 'page' => 'Page'])) {
            $checkError = false;
            array_push($errors, "Please choose the available value provided!");
        }

        if (false === sanitize_selection_box(distill_post_request($filters)['media_access'], ['public' => 'Public', 'private' => 'Private'])) {
            $checkError = false;
            array_push($errors, "Please choose the available value provided!");
        }

        if (!isset($file_error) || is_array($file_error)) {
            $checkError = false;
            array_push($errors, "Invalid paramenter");
        }

        switch ($file_error) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                $checkError = false;
                array_push($errors, "No file uploaded");
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $checkError = false;
                array_push($errors, "Exceeded filesize limit");
                break;
            default:
                $checkError = false;
                array_push($errors, "Unknown errors");
                break;
        }

        if ($file_size > APP_FILE_SIZE) {
            $checkError = false;
            array_push($errors, "Exceeded file size limit. Maximum file size is. " . format_size_unit(APP_FILE_SIZE));
        }

        if (false === check_file_name($file_location)) {
            $checkError = false;
            array_push($errors, "file name is not valid");
        }

        if (true === check_file_length($file_location)) {
            $checkError = false;
            array_push($errors, "file name is too long");
        }

        return $checkError;
    }

    private function buildMediaMetadata($file_extension, $file_name, $file_type, $file_size, $file_location)
    {
        if ($file_extension === "jpeg" || $file_extension === "jpg" || $file_extension === "png" || $file_extension === "gif" || $file_extension === "webp" || $file_extension === "bmp") {
            list($width, $height) = ($file_location) ? getimagesize($file_location) : null;

            $media_metavalue = array(
                 'Origin' => rename_file($file_name),
                 'File type' => $file_type,
                 'File size' => format_size_unit($file_size),
                 'Uploaded at' => date("Y-m-d H:i:s"),
                 'Dimension' => $width . 'x' . $height
               );
        } else {
            $media_metavalue = array(
               'Origin' => rename_file($file_name),
               'File type' => $file_type,
               'File size' => format_size_unit($file_size),
               'Uploaded at' => date("Y-m-d H:i:s"));
        }

        return $media_metavalue;
    }

    private function saveMediaRecord($new_filename, $file_type, $filters, $media_metavalue)
    {
        $this->mediaService->setMediaFilename($new_filename);
        $this->mediaService->setMediaCaption(prevent_injection(distill_post_request($filters)['media_caption']));
        $this->mediaService->setMediaType($file_type);
        $this->mediaService->setMediaTarget(distill_post_request($filters)['media_target']);
        $this->mediaService->setMediaUser($this->mediaService->isMediaUser());
        $this->mediaService->setMediaAccess(distill_post_request($filters)['media_access']);
        $this->mediaService->setMediaStatus('1');

        $media_id = $this->mediaService->addMedia();

        if ($media_id) {
            $this->mediaService->setMediaId($media_id);
            $this->mediaService->setMediaKey($new_filename);
            $this->mediaService->setMediaValue(json_encode($media_metavalue));
            $this->mediaService->addMediaMeta();

            if (isset($_POST['media_target']) && $_POST['media_target'] == 'download') {
                $this->mediaService->setMediaId($media_id);
                $this->mediaService->setMediaIdentifier(generate_media_identifier());
                $this->mediaService->setBeforeExpired(time() + self::TIME_BEFORE_EXPIRED * 60 * 60);
                $this->mediaService->setIpAddress(get_ip_address());
                $this->mediaService->addMediaDownload();
            }
        }
    }

    private function renderUploadForm($errors = array(), $formData = null)
    {
        $this->setView('edit-media');
        $this->setPageTitle('Upload New Media');
        $this->setFormAction(ActionConst::NEWMEDIA);
        $this->view->set('pageTitle', $this->getPageTitle());
        $this->view->set('formAction', $this->getFormAction());
        $this->view->set('mediaTarget', $this->mediaService->mediaTargetDropDown());
        $this->view->set('mediaAccess', $this->mediaService->mediaAccessDropDown());
        $this->view->set('csrfToken', csrf_generate_token('csrfToken'));

        if (!empty($errors)) {
            $this->view->set('errors', $errors);
        }

        if ($formData !== null) {
            $this->view->set('formData', $formData);
        }
    }

    /**
     * update
     *
     * @inheritDoc
     * @uses BaseApp::update()
     * @param int $id
     *
     */
    public function update($id)
    {
        $errors = array();
        $checkError = true;

        $getMedia = $this->mediaService->grabMedia($id);
        if (!$getMedia) {
            $_SESSION['error'] = "mediaNotFound";
            direct_page('index.php?load=medialib&error=mediaNotFound', 404);
        }

        $ownerLevel = isset($getMedia['media_user']) ? (string) $getMedia['media_user'] : '';
        if (!MediaService::isMediaMutationAllowed(user_privilege(), $ownerLevel)) {
            direct_page('index.php?load=403&forbidden=' . forbidden_id(), 403);
            return;
        }

        $data_media = array(
          'ID' => $getMedia['ID'],
          'media_filename' => $getMedia['media_filename'],
          'media_caption' => $getMedia['media_caption'],
          'media_type' => $getMedia['media_type'],
          'media_target' => $getMedia['media_target'],
          'media_user' => $getMedia['media_user'],
          'media_access' => $getMedia['media_access'],
          'media_status' => $getMedia['media_status']
        );

        $getMediaMeta = $this->mediaService->grabMediaMeta($getMedia['ID'], $getMedia['media_filename']);
        if (empty($getMediaMeta)) {
            $_SESSION['error'] = "mediaNotFound";
            direct_page('index.php?load=medialib&error=mediaNotFound', 404);
        }

        $media_properties = array(
          'ID' => $getMediaMeta['ID'],
          'media_id' => $getMediaMeta['media_id'],
          'meta_key' => $getMediaMeta['meta_key'],
          'meta_value' => $getMediaMeta['meta_value']
        );

        if (isset($_POST['mediaFormSubmit'])) {
            $file_location = isset($_FILES['media']['tmp_name']) ? $_FILES['media']['tmp_name'] : '';
            $file_type = isset($_FILES['media']['type']) ? $_FILES['media']['type'] : '';
            $file_name = isset($_FILES['media']['name']) ? $_FILES['media']['name'] : '';
            $file_size = isset($_FILES['media']['size']) ? $_FILES['media']['size'] : '';
            $file_error = isset($_FILES['media']['error']) ? $_FILES['media']['error'] : '';

            $filters = [
              'media_caption' => FILTER_SANITIZE_SPECIAL_CHARS,
              'media_target' => isset($_POST['media_target']) ? Sanitize::mildSanitizer($_POST['media_target']) : "",
              'media_access' => isset($_POST['media_access']) ? Sanitize::mildSanitizer($_POST['media_access']) : "",
              'media_status' => FILTER_SANITIZE_NUMBER_INT,
              'media_id' => FILTER_SANITIZE_NUMBER_INT
            ];

            $form_fields = ['media_caption' => 200];
            $new_filename = generate_filename($file_name)['new_filename'];
            $file_extension = generate_filename($file_name)['file_extension'];

            try {
                if (!csrf_check_token('csrfToken', $_POST, 60 * 10)) {
                    header(($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1") . " 400 Bad Request", true, 400);
                    throw new AppException("Sorry, unpleasant attempt detected!");
                }

                if (isset($_POST['media_id']) && (int)$_POST['media_id'] !== (int)$id) {
                    header(($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1") . " 400 Bad Request", true, 400);
                    throw new AppException("Sorry, unpleasant attempt detected!");
                }

                $checkError = $this->validateMediaEdit($filters, $form_fields, $errors, $checkError);

                if (!$checkError) {
                    $this->renderEditForm($errors, $data_media, $media_properties, $getMedia);
                    return $this->view->render();
                }

                $checkError = $this->handleMediaFileUpdate($file_location, $file_error, $file_size, $file_name, $file_type, $file_extension, $new_filename, $filters, $id, $errors, $checkError);

                if (!$checkError) {
                    $this->renderEditForm($errors, $data_media, $media_properties, $getMedia);
                    return $this->view->render();
                }

                $this->mediaService->modifyMedia();
                $_SESSION['status'] = "mediaUpdated";
                direct_page('index.php?load=medialib&status=mediaUpdated', 302);
            } catch (\Throwable $th) {
                LogError::setStatusCode(http_response_code());
                LogError::exceptionHandler($th);
            } catch (AppException $e) {
                LogError::setStatusCode(http_response_code());
                LogError::exceptionHandler($e);
            }
        }

        $this->renderEditForm(null, $data_media, $media_properties, $getMedia);
        return $this->view->render();
    }

    private function validateMediaEdit($filters, $form_fields, &$errors, $checkError)
    {
        if ((! empty($_POST['media_caption'])) && (true === form_size_validation($form_fields))) {
            $checkError = false;
            array_push($errors, "Form data is longer than allowed");
        }

        if (false === sanitize_selection_box(distill_post_request($filters)['media_target'], ['blog' => 'Blog', 'download' => 'Download', 'gallery' => 'Gallery', 'page' => 'Page'])) {
            $checkError = false;
            array_push($errors, "Please choose the available value provided!");
        }

        if (false === sanitize_selection_box(distill_post_request($filters)['media_access'], ['public' => 'Public', 'private' => 'Private'])) {
            $checkError = false;
            array_push($errors, "Please choose the available value provided!");
        }

        if (false === sanitize_selection_box(distill_post_request($filters)['media_status'], ['Enabled', 'Disabled'])) {
            $checkError = false;
            array_push($errors, "Please choose the available value provided!");
        }

        return $checkError;
    }

    /** @SuppressWarnings(PHPMD.ExcessiveParameterList) */
    private function handleMediaFileUpdate($file_location, $file_error, $file_size, $file_name, $file_type, $file_extension, $new_filename, $filters, $mediaId, &$errors, $checkError)
    {
        if (empty($file_location)) {
            $this->updateMediaMetaOnly($filters, $mediaId);
            return $checkError;
        }

        if (is_array($file_error)) {
            $checkError = false;
            array_push($errors, "Invalid paramenter");
        }

        switch ($file_error) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $checkError = false;
                array_push($errors, "Exceeded filesize limit");
                break;
            default:
                $checkError = false;
                array_push($errors, "Unknown errors");
                break;
        }

        if ($file_size > APP_FILE_SIZE) {
            $checkError = false;
            array_push($errors, "Exceeded file size limit. Maximum file size is. " . format_size_unit(APP_FILE_SIZE));
        }

        if (false === check_file_name($file_location)) {
            $checkError = false;
            array_push($errors, "file name is not valid");
        }

        if (true === check_file_length($file_location)) {
            $checkError = false;
            array_push($errors, "file name is too long");
        }

        if (!$checkError) {
            return $checkError;
        }

        $media_metavalue = $this->buildMediaMetadata($file_extension, $file_name, $file_type, $file_size, $file_location);

        if (is_uploaded_file($file_location)) {
            if ((false === check_mime_type(mime_type_dictionary(), $file_location)) || (false === check_file_extension($file_name))) {
                $checkError = false;
                array_push($errors, "Invalid file format");
                return $checkError;
            }

            upload_media($file_location, $file_type, $file_size, basename($new_filename));
        }

        $this->updateMediaWithFile($new_filename, $file_type, $filters, $media_metavalue, $mediaId);

        return $checkError;
    }

    private function updateMediaWithFile($new_filename, $file_type, $filters, $media_metavalue, $mediaId)
    {
        $this->mediaService->setMediaFilename($new_filename);
        $this->mediaService->setMediaCaption(prevent_injection(distill_post_request($filters)['media_caption']));
        $this->mediaService->setMediaType($file_type);
        $this->mediaService->setMediaTarget(distill_post_request($filters)['media_target']);
        $this->mediaService->setMediaAccess(distill_post_request($filters)['media_access']);
        $this->mediaService->setMediaStatus(distill_post_request($filters)['media_status']);
        $this->mediaService->setMediaId($mediaId);

        $this->mediaService->setMediaKey($new_filename);
        $this->mediaService->setMediaValue(json_encode($media_metavalue));
        $this->mediaService->modifyMediaMeta();

        if (isset($_POST['media_target']) && $_POST['media_target'] == 'download') {
            $this->mediaService->setMediaId($mediaId);
            $this->mediaService->setMediaIdentifier(generate_media_identifier());
            $this->mediaService->setBeforeExpired(time() + self::TIME_BEFORE_EXPIRED * 60 * 60);
            $this->mediaService->setIpAddress(get_ip_address());
            $this->mediaService->modifyMediaDownload();
        }
    }

    private function updateMediaMetaOnly($filters, $mediaId)
    {
        $this->mediaService->setMediaCaption(prevent_injection(distill_post_request($filters)['media_caption']));
        $this->mediaService->setMediaTarget(distill_post_request($filters)['media_target']);
        $this->mediaService->setMediaAccess(distill_post_request($filters)['media_access']);
        $this->mediaService->setMediaStatus(distill_post_request($filters)['media_status']);
        $this->mediaService->setMediaId($mediaId);
    }

    private function renderEditForm($errors = null, $data_media = null, $media_properties = null, $getMedia = null)
    {
        $this->setView('edit-media');
        $this->setPageTitle('Edit Media');
        $this->setFormAction(ActionConst::EDITMEDIA);
        $this->view->set('pageTitle', $this->getPageTitle());
        $this->view->set('formAction', $this->getFormAction());

        if ($errors !== null) {
            $this->view->set('errors', $errors);
        }

        if ($data_media !== null) {
            $this->view->set('mediaData', $data_media);
            $this->view->set('mediaTarget', $this->mediaService->mediaTargetDropDown($getMedia['media_target']));
            $this->view->set('mediaAccess', $this->mediaService->mediaAccessDropDown($getMedia['media_access']));
            $this->view->set('mediaStatus', $this->mediaService->mediaStatusDropDown($getMedia['media_status']));
            $this->view->set('mediaProperties', $media_properties);
        }

        $this->view->set('csrfToken', csrf_generate_token('csrfToken'));
    }

    /**
     * remove
     *
     * {@inheritDoc}
     * @see BaseApp::remove()
     * @param int $id
     *
     */
    public function remove($id)
    {
        $checkError = true;
        $errors = array();

        if (!isset($_GET['Id'])) {
            return;
        }

        $getMedia = $this->mediaService->grabMedia($id);

        try {
            if (!filter_input(INPUT_GET, 'Id', FILTER_SANITIZE_NUMBER_INT)) {
                header(($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1") . " 400 Bad Request", true, 400);
                throw new AppException("Sorry, unpleasant attempt detected!");
            }

            if (!filter_var($id, FILTER_VALIDATE_INT)) {
                header(($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1") . " 400 Bad Request", true, 400);
                throw new AppException("Sorry, unpleasant attempt detected!");
            }

            if (!$getMedia) {
                $checkError = false;
                array_push($errors, 'Error: Media not found');
            }

            if (!$checkError) {
                $this->setView('all-media');
                $this->setPageTitle('Media not found');
                $this->view->set('pageTitle', $this->getPageTitle());
                $this->view->set('errors', $errors);

                if ($this->mediaService->isMediaUser() == 'administrator') {
                    $this->view->set('mediaTotal', $this->mediaService->totalMedia());
                    $this->view->set('mediaLib', $this->mediaService->grabAllMedia());
                }

                if ($this->mediaService->isMediaUser() !== 'administrator') {
                    $this->view->set('mediaTotal', $this->mediaService->totalMedia([$this->mediaService->isMediaUser()]));
                    $this->view->set('mediaLib', $this->mediaService->grabAllMedia('ID', $this->mediaService->isMediaUser()));
                }

                return $this->view->render();
            }

            $ownerLevel = isset($getMedia['media_user']) ? (string) $getMedia['media_user'] : '';
            if (!MediaService::isMediaMutationAllowed(user_privilege(), $ownerLevel)) {
                direct_page('index.php?load=403&forbidden=' . forbidden_id(), 403);
                return;
            }

            $this->mediaService->setMediaId($id);
            $this->mediaService->removeMedia();
            $_SESSION['status'] = "mediaDeleted";
            direct_page('index.php?load=medialib&status=mediaDeleted', 302);
        } catch (\Throwable $th) {
            LogError::setStatusCode(http_response_code());
            LogError::exceptionHandler($th);
        } catch (AppException $e) {
            LogError::setStatusCode(http_response_code());
            LogError::exceptionHandler($e);
        }
    }

    /**
     * setView
     *
     * @param string $viewName
     *
     */
    protected function setView($viewName)
    {
        $this->view = new View('admin', 'ui', 'medialib', $viewName);
    }
}
