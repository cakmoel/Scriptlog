<?php

/**
 * Tastybites Theme Media Helpers
 *
 * Slideshow, gallery, secure-download, and thumbnail helpers for the
 * Bootstrap Tastybites theme. Logic matches public/themes/blog/functions-media.php.
 * All functions use function_exists() guards to avoid redeclaration errors.
 *
 * @category Theme Function
 * @package Scriptlog
 */

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Get published posts with public media for the slideshow.
 *
 * @param int $limit Maximum number of slides.
 * @return array<int, array<string, mixed>> Slideshow rows.
 */
if (!function_exists('get_slideshow')) {
    function get_slideshow($limit = 5)
    {
        if (function_exists('medoo_init')) {
            $database = medoo_init();
            return $database->select('tbl_posts', [
                '[>]tbl_media' => ['media_id' => 'ID'],
                '[>]tbl_users' => ['post_author' => 'ID']
            ], [
                'tbl_posts.ID(post_id)',
                'tbl_posts.post_title',
                'tbl_posts.post_content',
                'tbl_posts.post_slug',
                'tbl_posts.post_summary',
                'tbl_posts.post_date(created_at)',
                'tbl_posts.post_modified(modified_at)',
                'tbl_media.media_filename',
                'tbl_media.media_caption',
                'tbl_users.user_fullname',
                'tbl_users.user_login'
            ], [
                'tbl_posts.post_status' => 'publish',
                'tbl_posts.post_type' => 'blog',
                'tbl_media.media_target' => 'blog',
                'tbl_media.media_access' => 'public',
                'tbl_media.media_status' => 1,
                'tbl_users.user_banned' => 0,
                'ORDER' => ['tbl_posts.post_date' => 'DESC'],
                'LIMIT' => $limit
            ]);
        }
        return [];
    }
}

/**
 * Get a gallery page through the frontend model.
 *
 * @param int $start Gallery offset.
 * @param int $limit Maximum number of galleries.
 * @return iterable<mixed> Gallery rows, or an empty array when unavailable.
 */
if (!function_exists('display_galleries')) {
    function display_galleries($start, $limit)
    {
        $showcase = class_exists('FrontContentModel') ? FrontContentModel::frontGalleries(initialize_gallery(), $start, $limit) : "";
        return is_iterable($showcase) ? $showcase : array();
    }
}

/**
 * Resolve download page data through the download controller.
 *
 * @param string $identifier Secure download identifier.
 * @return array<string, mixed> Download page data or an error payload.
 */
if (!function_exists('get_download_page_data')) {
    function get_download_page_data($identifier)
    {
        if (empty($identifier)) {
            return ['error' => 'Invalid download identifier'];
        }

        try {
            $downloadController = class_exists('Registry') ? Registry::get('downloadController') : null;
            if (!$downloadController instanceof DownloadController) {
                if (!class_exists('DownloadService') || !class_exists('DownloadModel') || !class_exists('MediaDao')) {
                    return ['error' => 'Download system not available'];
                }
                $downloadController = new DownloadController(new DownloadService(new DownloadModel(), new MediaDao()));
            }
            return $downloadController->getDownloadPage($identifier);
        } catch (Exception $e) {
            error_log('Download page error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return ['error' => 'Unable to retrieve download information'];
        }
    }
}

/**
 * Render a responsive post thumbnail with a safe fallback image.
 *
 * @param string $post_img Stored media filename or "NULL"
 * @param string $post_title Post title used for fallback alt text
 * @param string $img_alt Optional alt text for an existing image
 * @return string Escaped image markup
 */
if (!function_exists('get_post_thumbnail')) {
    function get_post_thumbnail($post_img, $post_title, $img_alt = '')
    {
        if (empty($post_img) || $post_img === 'NULL') {
            return '<img src="' . app_url() . '/public/files/pictures/nophoto.jpg" alt="' . theme_escape_html($post_title) . '" width="730" height="486" class="img-fluid" loading="lazy" decoding="async">';
        }

        $image_check = invoke_image_uploaded($post_img, true);

        if ($image_check !== false) {
            return invoke_responsive_image($post_img, 'medium', true, !empty($img_alt) ? $img_alt : $post_title, 'img-fluid', true, 'lazy', 'eager');
        }

        return '<img src="' . app_url() . '/public/files/pictures/nophoto.jpg" alt="' . theme_escape_html($post_title) . '" width="730" height="486" class="img-fluid" loading="lazy" decoding="async">';
    }
}
