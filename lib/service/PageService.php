<?php

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class PageService
 *
 * @category  Service Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Core\Session;
use Scriptlog\Dao\MediaDao;
use Scriptlog\Dao\PageDao;

final class PageService
{
    /**
     * page's ID
     *
     * @var integer
     *
     */
    private $pageId;

    /**
     * page's image
     * @var integer
     *
     */
    private $post_image;

    /**
     * Author
     *
     * @var string
     *
     */
    private $author;

    /**
     * post_date
     *
     * @var string
     *
     */
    private $post_date;

    /**
     * post_modified
     *
     * @var string
     *
     */
    private $post_modified;

    /**
     * page's title
     *
     * @var string
     *
     */
    private $title;

    /**
     * Slug
     * property of URL SEO friendly
     *
     * @var string
     *
     */
    private $slug;

    /**
     * Content
     *
     * @var string
     *
     */
    private $content;

    /**
     * Meta description
     *
     * @var string
     *
     */
    private $meta_desc;

    /**
     * post's tags
     *
     * @var string
     *
     */
    private $post_tags;

    /**
     * Page's status
     *
     * @var string
     *
     */
    private $page_status;

    /**
     * Stick to the top of the blog
     *
     * @var string|int
     *
     */
    private $page_sticky;

    /**
     * Post type
     *
     * @var string
     *
     */
    private $post_type;

    /**
     * Comment's status
     *
     * @var string
     *
     */
    private $comment_status;

    /**
     * Page's locale
     *
     * @var string
     *
     */
    private $page_locale;

    /**
     * PageDao
     *
     * @var object
     *
     */
    private $pageDao;

    /**
     * Validator
     *
     * @var object
     *
     */
    private $validator;

    /**
     * Sanitizer
     *
     * @var object
     *
     */
    private $sanitizer;

    /**
     * MediaDao
     *
     * @var MediaDao
     *
     */
    private $mediaDao;

    /**
     * Initialize or instanstiate of class propertis
     *
     * @param PageDao $pageDao Data access for page records
     * @param FormValidator $validator Input validator
     * @param Sanitize $sanitizer Input sanitizer
     * @param MediaDao $mediaDao Data access for page media lookups and writes
     */
    public function __construct(PageDao $pageDao, FormValidator $validator, Sanitize $sanitizer, MediaDao $mediaDao)
    {
        $this->pageDao = $pageDao;
        $this->validator = $validator;
        $this->sanitizer = $sanitizer;
        $this->mediaDao = $mediaDao;
    }

    /**
     * set page id
     *
     * @param integer $pageId
     *
     */
    public function setPageId($pageId)
    {
        $this->pageId = $pageId;
    }

    /**
     * setPageAuthor
     *
     * @param string $author
     *
     */
    public function setPageAuthor($author)
    {
        $this->author = $author;
    }

    /**
     * setPostDate
     *
     * @param string $date_created
     *
     */
    public function setPostDate($date_created)
    {
        $this->post_date = $date_created;
    }

    /**
     * setPostModified
     *
     * @param string $date_modified
     *
     *
     */
    public function setPostModified($date_modified)
    {
        $this->post_modified = $date_modified;
    }

    /**
     * SetPageImage
     *
     * @param integer $post_image
     *
     */
    public function setPageImage($post_image)
    {
        $this->post_image = $post_image;
    }

    /**
     * set page title
     *
     * @param string $title
     *
     */
    public function setPageTitle($title)
    {
        $this->title = prevent_injection($title);
    }

    /**
     * set page slug
     *
     * @param string $slug
     *
     */
    public function setPageSlug($slug)
    {
        $this->slug = make_slug($slug);
    }

    /**
     * set page content
     *
     * @param string $content
     *
     */
    public function setPageContent($content)
    {
        $this->content = purify_dirty_html($content);
    }

    /**
     * set meta description
     *
     * @param string $meta_desc
     *
     */
    public function setMetaDesc($meta_desc)
    {
        $this->meta_desc = prevent_injection($meta_desc);
    }

    /**
     * set page status
     *
     * @param string $page_status
     *
     */
    public function setPublish($page_status)
    {
        $this->page_status = $page_status;
    }

    /**
     * Set post type
     *
     * @param string $post_type
     *
     */
    public function setPostType($post_type)
    {
        $this->post_type = $post_type;
    }

    /**
     * setSticky
     *
     * stick to the top of the blog
     *
     * @param int $page_sticky
     *
     */
    public function setSticky($page_sticky)
    {
        $this->page_sticky = $page_sticky;
    }

    /**
     * setComment
     *
     * @param string $comment_status
     *
     */
    public function setComment($comment_status)
    {
        $this->comment_status = $comment_status;
    }

    /**
     * setPageLocale
     *
     * @param string $page_locale
     *
     */
    public function setPageLocale($page_locale)
    {
        $this->page_locale = sanitize_locale($page_locale);
    }

    /**
     * grabPages
     *
     * @param string $type
     * @return mixed
     *
     */
    public function grabPages($type, $orderBy = 'ID', $author = null)
    {
        return $this->pageDao->findPages($type, $orderBy, $author);
    }

    /**
     * grabPage
     *
     * @param int|number $id
     * @return mixed
     *
     */
    public function grabPage($id)
    {
        return $this->pageDao->findPageById($id, $this->sanitizer);
    }

    /**
     * addPage
     *
     */
    public function addPage()
    {

        $this->validator->sanitize($this->author, 'int');
        $this->validator->sanitize($this->title, 'string');
        $this->validator->sanitize($this->post_image, 'int');

        if ((!empty($this->meta_desc)) || (!empty($this->post_tags))) {
            $this->validator->sanitize($this->meta_desc, 'string');
            $this->validator->sanitize($this->post_tags, 'string');
        }

        $pageData = [
          'post_author' => $this->author,
          'post_date' => date_for_database($this->post_date),
          'post_title' => $this->title,
          'post_slug' => $this->slug,
          'post_content' => $this->content,
          'post_summary' => $this->meta_desc,
          'post_status' => $this->page_status,
          'post_sticky' => $this->page_sticky,
          'post_type' => $this->post_type,
          'post_locale' => $this->page_locale ?? 'en',
          'comment_status' => $this->comment_status
        ];

        if (!empty($this->post_image)) {
            $pageData['media_id'] = $this->post_image;
        }

        $this->pageDao->createPage($pageData);
    }

    /**
     * modifyPage
     *
     * Updating an existing page record
     *
     */
    public function modifyPage()
    {

        $this->validator->sanitize($this->pageId, 'int');
        $this->validator->sanitize($this->author, 'int');
        $this->validator->sanitize($this->post_image, 'int');
        $this->validator->sanitize($this->title, 'string');

        if ((!empty($this->meta_desc)) || (!empty($this->post_tags))) {
            $this->validator->sanitize($this->meta_desc, 'string');
            $this->validator->sanitize($this->post_tags, 'string');
        }

        $pageData = [
          'post_author' => $this->author,
          'post_modified' => date_for_database($this->post_modified),
          'post_title' => $this->title,
          'post_slug' => $this->slug,
          'post_content' => $this->content,
          'post_summary' => $this->meta_desc,
          'post_tags' => $this->post_tags,
          'post_status' => $this->page_status,
          'post_sticky' => $this->page_sticky,
          'post_type' => $this->post_type,
          'post_locale' => $this->page_locale ?? 'en'
        ];

        if (!empty($this->post_image)) {
            $pageData['media_id'] = $this->post_image;
        }

        $this->pageDao->updatePage($this->sanitizer, $pageData, $this->pageId);
    }

    /**
     * removePage
     *
     */
    public function removePage()
    {

        $this->validator->sanitize($this->pageId, 'int');

        $data_page = $this->pageDao->findPageById($this->pageId, $this->post_type, $this->sanitizer);
        if (!$data_page) {
            direct_page('index.php?load=pages&error=pageNotFound', 404);
        }

        $media_id = $data_page['media_id'] ?? 0;

        if (class_exists('MediaDao')) {
            $medialib = $this->mediaDao;

            if (method_exists($medialib, 'findMediaById') && $media_id) {
                $media_data = $medialib->findMediaById((int)$media_id, $this->sanitizer);
                $page_image = isset($media_data['media_filename']) && preg_match('/^[a-zA-Z0-9_\-\.]+$/', $media_data['media_filename']) ? basename($media_data['media_filename']) : '';
                $media_owner = isset($media_data['media_user']) ? (string)$media_data['media_user'] : '';
                $canDeleteMedia = MediaService::isMediaMutationAllowed(user_privilege(), $media_owner);

                if ($canDeleteMedia && !empty($page_image)) {
                    // define image base path
                    $base_path = __DIR__ . '/../../'  . APP_IMAGE;

                    $files_to_delete = [
                      $base_path . $page_image,
                      $base_path . APP_IMAGE_LARGE  . 'large_' . $page_image,
                      $base_path . APP_IMAGE_MEDIUM . 'medium_' . $page_image,
                      $base_path . APP_IMAGE_SMALL  . 'small_' . $page_image
                    ];

                    foreach ($files_to_delete as $file) {
                        if (file_exists($file) && is_writable($file)) {
                            unlink($file);
                        }
                    }

                    // Delete media record
                    if (method_exists($medialib, 'deleteMedia')) {
                        $medialib->deleteMedia((int) $media_id, $this->sanitizer);
                    }
                }
            }
        }

        // Delete page
        $this->pageDao->deletePage($this->pageId, $this->sanitizer, $this->post_type);
    }

    /**
     * postStatusDropDown()
     *
     * select box post status
     *
     * @param string $selected
     * @return string
     *
     */
    public function postStatusDropDown($selected = "")
    {
        return $this->pageDao->dropDownPostStatus($selected);
    }

    /**
     * commentStatusDropDown()
     *
     * @param string $selected
     * @return string
     *
     */
    public function commentStatusDropDown($selected = "")
    {
        return $this->pageDao->dropDownCommentStatus($selected);
    }

    /**
     * localeDropDown()
     *
     * @param string $selected
     * @return string
     *
     */
    public function localeDropDown($selected = "")
    {
        return $this->pageDao->dropDownLocale($selected);
    }

    /**
     * getImageRadioButton()
     *
     * Featured-image radio list for the page form, delegated to MediaDao
     * so controllers never build a DAO themselves.
     *
     * @param int|null $checked Media ID pre-selected in the list
     * @return string HTML radio list
     *
     */
    public function getImageRadioButton($checked = null): string
    {
        return $this->mediaDao->imageRadioButton($checked);
    }

    /**
     * createPageMedia()
     *
     * Persist a page media record through the injected MediaDao.
     *
     * @param array $bind Media column values
     * @return string New media ID as returned by the DAO
     *
     */
    public function createPageMedia(array $bind): string
    {
        return $this->mediaDao->createMedia($bind);
    }

    /**
     * createPageMediaMeta()
     *
     * Persist a page media meta record through the injected MediaDao.
     *
     * @param array $bind Media meta column values
     * @return void
     *
     */
    public function createPageMediaMeta(array $bind): void
    {
        $this->mediaDao->createMediaMeta($bind);
    }

    /**
     * pageAuthorId
     *
     * @return void|bool if true it will be return session otherwise it will be false
     *
     */
    public function pageAuthorId()
    {

        if (isset(Session::getInstance()->scriptlog_session_id)) {
            return Session::getInstance()->scriptlog_session_id;
        }

        return false;
    }

    /**
     * pageAuthorLevel
     *
     * @return void|bool - return bool - false if it is not session
     *
     */
    public function pageAuthorLevel()
    {
        return user_privilege();
    }

    /**
     * totalPages
     *
     * @param array $data
     * @return integer|null
     */
    public function totalPages(array $data = []): ?int
    {
        return $this->pageDao->totalPageRecords($data);
    }
}
