<?php

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * class PostService
 *
 * @category  Service class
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
use Scriptlog\Dao\PostDao;
use Scriptlog\Dao\TopicDao;

class PostService
{
    /**
     * post's ID
     * @var integer
     */
    private $postId;

    /**
     * post's Image
     * @var integer|string
     */
    private $post_image;

    /**
     * author
     * @var string
     */
    private $author;

    /**
     * post_date
     * @var string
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
     * post's title
     * @var string
     */
    private $title;

    /**
     * post's URL SEO Friendly
     * @var string
     */
    private $slug;

    /**
     * post's content
     * @var string
     */
    private $content;

    /**
     * post's summary
     * it will be used for meta_description tag
     *
     * @var string
     */
    private $meta_desc;

    /**
     * post's status
     * published or save as draft
     *
     * @var string
     */
    private $post_status;

    /**
     * post's visibility
     * visibility as public, private or protected
     * @var string
     */
    private $post_visibility;

    /**
     * post's password
     *
     * @var string
     */
    private $post_password;

    /**
     * post_headlines
     *
     * @var integer
     *
     */
    private $post_headlines;

    /**
     * comment's status
     * is comment opened(allowed) or closed(not allowed)
     *
     * @var string
     */
    private $comment_status;

    /**
     * passphrase key
     *
     * @var string
     */
    private $passphrase;

    /**
     * post's topic
     *
     * @var integer
     */
    private $topics;

    /**
     * post's tags
     *
     * @var integer|string
     *
     */
    private $tags;

    /**
     * post's locale
     *
     * @var string
     */
    private $post_locale;

    /**
     * postDao
     *
     * @var object
     *
     */
    private $postDao;

    /**
     * validator
     *
     * @var object
     *
     */
    private $validator;

    /**
     * sanitizer
     *
     * @var object
     *
     */
    private $sanitizer;

    /**
     * topicDao
     *
     * @var TopicDao
     *
     */
    private $topicDao;

    /**
     * mediaDao
     *
     * @var MediaDao
     *
     */
    private $mediaDao;

    /**
     * Constructor
     *
     * Topic and media DAOs are optional so callers that cannot inject
     * (API controllers are built with no arguments by ApiRouter) keep
     * working; the admin composition root passes them explicitly.
     *
     * @param PostDao $postDao
     * @param FormValidator $validator
     * @param Sanitize $sanitizer
     * @param TopicDao|null $topicDao Data access for post category lookups and writes
     * @param MediaDao|null $mediaDao Data access for post media lookups and writes
     *
     */
    public function __construct(PostDao $postDao, FormValidator $validator, Sanitize $sanitizer, ?TopicDao $topicDao = null, ?MediaDao $mediaDao = null)
    {
        $this->postDao = $postDao;
        $this->validator = $validator;
        $this->sanitizer = $sanitizer;
        $this->topicDao = $topicDao;
        $this->mediaDao = $mediaDao;
    }

    /**
     * set post's ID
     *
     * @param integer $postId
     */
    public function setPostId($postId)
    {
        $this->postId = $postId;
    }

    /**
     * set post's image
     *
     * @param string $post_image
     *
     */
    public function setPostImage($post_image)
    {
        $this->post_image = $post_image;
    }

    /**
     * set post's author
     *
     * @param string $author
     *
     */
    public function setPostAuthor($author)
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
     */
    public function setPostModified($date_modified)
    {
        $this->post_modified = $date_modified;
    }

    /**
     * set post's title
     *
     * @param string $title
     */
    public function setPostTitle($title)
    {
        $this->title = prevent_injection($title);
    }

    /**
     * set post's URL SEO Friendly
     *
     * @param string $slug
     */
    public function setPostSlug($slug)
    {
        $this->slug = make_slug($slug);
    }

    /**
     * set post's content
     *
     * @param string $content
     * @param bool $skipPurify
     */
    public function setPostContent($content, $skipPurify = false)
    {
        $this->content = $skipPurify ? $content : purify_dirty_html($content);
    }

    /**
     * set post's summary as meta_description tag
     *
     * @param string $meta_desc
     */
    public function setMetaDesc($meta_desc)
    {
        $this->meta_desc = prevent_injection($meta_desc);
    }

    /**
     * set post's status
     * published or save as draft
     *
     * @param string $post_status
     */
    public function setPublish($post_status)
    {
        $this->post_status = $post_status;
    }

    /**
     * setVisibility()
     * setup post visibility whether is public, private or protected with password
     *
     * @param string $post_visibility
     *
     */
    public function setVisibility($post_visibility)
    {
        $this->post_visibility = $post_visibility;
    }

    /**
     * setProtected()
     *
     * Post published with visibility protected will be created with it's own password
     * someone know its password only can read whole post protected
     *
     * @param string $post_password
     *
     */
    public function setProtected($post_password)
    {
        $this->post_password = $post_password;
    }

    /**
     * setHeadlines
     *
     * @param int $post_headlines
     *
     */
    public function setHeadlines($post_headlines)
    {
        $this->post_headlines = $post_headlines;
    }

    /**
     * set comment's status
     * comment allowed(open) or not allowed(close)
     *
     * @param string $comment_status
     */
    public function setComment($comment_status)
    {
        $this->comment_status = $comment_status;
    }

    /**
     * setPassPhrase
     *
     * @param string $passphrase
     *
     */
    public function setPassPhrase($passphrase)
    {
        $this->passphrase = hash('sha256', app_key() . $passphrase);
    }

    /**
     * set post's topic
     *
     * @param integer $topics
     *
     */
    public function setTopics($topics)
    {
        $this->topics = $topics;
    }

    /**
     * setPostTags
     *
     * @param string $tags
     *
     */
    public function setPostTags($tags)
    {
        $this->tags = $tags;
    }

    /**
     * setPostLocale
     *
     * @param string $post_locale
     *
     */
    public function setPostLocale($post_locale)
    {
        $this->post_locale = sanitize_locale($post_locale);
    }

    /**
     * Retrieve all posts.
     *
     * @param string $orderBy
     * @param mixed $author
     * @return array|bool|object
     *
     */
    public function grabPosts($orderBy = 'ID', $author = null)
    {
        return $this->postDao->findPosts($orderBy, $author, false);
    }

    /**
     * Retrieve a single post by ID.
     *
     * @param int $postId
     * @return array|bool|object
     */
    public function grabPost($postId)
    {
        return $this->postDao->findPost($postId, $this->sanitizer, null, false);
    }

    /**
     * Get paginated published posts for API
     *
     * @param integer $page
     * @param integer $perPage
     * @param string $sortBy
     * @param string $sortOrder
     * @param int|null $author
     * @return array
     */
    public function getPublishedPostsApi($page = 1, $perPage = 10, $sortBy = 'ID', $sortOrder = 'DESC', $author = null)
    {
        $offset = ($page - 1) * $perPage;
        return $this->postDao->findPublishedPostsPaginated($perPage, $offset, $sortBy, $sortOrder, $author);
    }

    /**
     * Count published posts for API
     *
     * @param int|null $author
     * @return integer
     */
    public function countPublishedPostsApi($author = null)
    {
        return $this->postDao->countPublishedPosts($author);
    }

    /**
     * Get a single published post by ID for API
     *
     * @param integer $postId
     * @return array|false
     */
    public function getPublishedPostApi($postId)
    {
        return $this->postDao->findPublishedPostById($postId);
    }

    /**
     * Insert new post
     *
     * @return integer
     *
     */
    public function addPost()
    {

        $category = $this->topicDao !== null ? $this->topicDao : new TopicDao();

        $this->validator->sanitize($this->author, 'int');
        $this->validator->sanitize($this->post_image, 'int');
        $this->validator->sanitize($this->title, 'string');

        if ((!empty($this->meta_desc)) || (!empty($this->tags))) {
            $this->validator->sanitize($this->meta_desc, 'string');
        }

        $topic_id = $this->topics;

        if ($this->topics == 0) {
            $categoryId = $category->createTopic(['topic_title' => 'Uncategorized', 'topic_slug' => 'uncategorized']);

            $getCategory = $category->findTopicById($categoryId, $this->sanitizer, \PDO::FETCH_ASSOC);

            $topic_id = isset($getCategory['ID']) ? abs((int)$getCategory['ID']) : 0;
        }

        $new_post = [
          'media_id' => $this->post_image,
          'post_author' => $this->author,
          'post_date' => $this->post_date,
          'post_title' => $this->title,
          'post_slug'  => $this->slug,
          'post_content' => $this->content,
          'post_summary' => $this->meta_desc,
          'post_status' => $this->post_status,
          'post_visibility' => $this->post_visibility,
          'post_password' => $this->post_password,
          'post_tags' => $this->tags,
          'post_headlines' => $this->post_headlines,
          'post_locale' => $this->post_locale ?? 'en',
          'comment_status' => $this->comment_status,
          'passphrase' => $this->passphrase
        ];

        return $this->postDao->createPost($new_post, $topic_id);
    }

    /**
     * modifyPost
     *
     * @return void
     *
     */
    public function modifyPost()
    {

        $this->validator->sanitize($this->postId, 'int');
        $this->validator->sanitize($this->author, 'int');
        $this->validator->sanitize($this->post_image, 'int');
        $this->validator->sanitize($this->title, 'string');

        if ((!empty($this->meta_desc)) || (!empty($this->tags))) {
            $this->validator->sanitize($this->meta_desc, 'string');
            $this->validator->sanitize($this->tags, 'string');
        }

        $postData = [
          'post_author' => $this->author,
          'post_modified' => $this->post_modified,
          'post_title' => $this->title,
          'post_slug' => $this->slug,
          'post_content' => $this->content,
          'post_summary' => $this->meta_desc,
          'post_status' => $this->post_status,
          'post_visibility' => $this->post_visibility,
          'post_password' => $this->post_password,
          'post_tags' => $this->tags,
          'post_headlines' => $this->post_headlines,
          'post_locale' => $this->post_locale ?? 'en',
          'comment_status' => $this->comment_status,
          'passphrase' => $this->passphrase
        ];

        if (!empty($this->post_image)) {
            $postData['media_id'] = $this->post_image;
        }

        if (!empty($this->post_date)) {
            $postData['post_date'] = $this->post_date;
        }

        $this->postDao->updatePost($this->sanitizer, $postData, $this->postId, $this->topics);
    }

    /**
     * removePost
     * removing an existing post record
     *
     */
    public function removePost()
    {

        (version_compare(PHP_VERSION, '7.4', '>=')) ? clearstatcache() : clearstatcache(true);

        $this->validator->sanitize($this->postId, 'int');

        $data_post = $this->postDao->findPost($this->postId, $this->sanitizer);
        if (!$data_post) {
            $_SESSION['error'] = "postNotFound";
            direct_page('index.php?load=posts&error=postNotFound', 404);
            return false;
        }

        $media_id = $data_post['media_id'] ?? 0;

        // Handle media operation
        if (class_exists('MediaDao')) {
            $medialib = $this->mediaDao;

            if (method_exists($medialib, 'findMediaBlog') && $media_id) {
                $media_data = $medialib->findMediaBlog((int)$media_id);
                $media_filename = isset($media_data['media_filename']) && preg_match('/^[a-zA-Z0-9_\-\.]+$/', $media_data['media_filename']) ? basename($media_data['media_filename']) : '';
                $media_owner = isset($media_data['media_user']) ? (string)$media_data['media_user'] : '';
                $canDeleteMedia = MediaService::isMediaMutationAllowed(user_privilege(), $media_owner);

                if ($canDeleteMedia && !empty($media_filename)) {
                    // define file path
                    $base_path = __DIR__ . '/../../' . APP_IMAGE;

                    $files_to_delete = [
                      $base_path . $media_filename,
                      $base_path . APP_IMAGE_LARGE . 'large_' . $media_filename,
                      $base_path . APP_IMAGE_MEDIUM . 'medium_' . $media_filename,
                      $base_path . APP_IMAGE_SMALL . 'small_' . $media_filename,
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

        // Delete the post
        $this->postDao->deletePost($this->postId, $this->sanitizer);
    }

    /**
     * Process post image - orchestrates default or uploaded image handling.
     *
     * @param string $file_location
     * @param string $file_type
     * @param string $file_name
     * @param int $file_size
     * @param string $file_extension
     * @param string $new_filename
     * @param int $width
     * @param int $height
     * @param string $media_access
     * @param string $user_level
     * @param array $filtered
     * @param bool $isUpdate
     * @param mixed $oldMediaId
     * @return void
     */
    public function processPostImage($file_location, $file_type, $file_name, $file_size, $file_extension, $new_filename, $width, $height, $media_access, $user_level, array $filtered, $isUpdate = false, $oldMediaId = null)
    {
        if (empty($file_location)) {
            $mediaId = $this->processDefaultImage($filtered, $width, $height, $media_access, $user_level, $isUpdate);
            if ($mediaId !== null) {
                $this->setPostImage($mediaId);
            }
            return;
        }

        $this->processUploadedImage($file_location, $file_type, $file_name, $file_size, $file_extension, $new_filename, $width, $height, $media_access, $user_level, $filtered, $oldMediaId);
    }

    /**
     * Process default image (nophoto or existing image_id).
     *
     * @param array $filtered
     * @param int $width
     * @param int $height
     * @param string $media_access
     * @param string $user_level
     * @param bool $isUpdate
     * @return int|null
     */
    private function processDefaultImage(array $filtered, $width, $height, $media_access, $user_level, $isUpdate = false)
    {
        if (isset($_POST['image_id'])) {
            return (int)$filtered['image_id'];
        }

        if ($isUpdate) {
            return null;
        }

        clearstatcache();
        $mediaLib = $this->mediaDao !== null ? $this->mediaDao : new MediaDao();

        $media_metavalue = array(
          'Origin' => "nophoto.jpg",
          'File type' => "image/jpg",
          'File size' => format_size_unit(filesize(__DIR__ . '/../../' . APP_IMAGE . "nophoto.jpg")),
          'Uploaded at' => date("Y-m-d H:i:s"),
          'Dimension' => $width . 'x' . $height
        );

        $bind_media = [
          'media_filename' => "nophoto.jpg",
          'media_caption' => prevent_injection($filtered['post_title']),
          'media_type' => "image/jpg",
          'media_target' => 'blog',
          'media_user' => $user_level,
          'media_access' => $media_access,
          'media_status' => '1'
        ];

        $append_media = $mediaLib->createMedia($bind_media);
        $mediaLib->createMediaMeta([
          'media_id' => $append_media,
          'meta_key' => "nophoto.jpg",
          'meta_value' => json_encode($media_metavalue)
        ]);

        return $append_media;
    }

    /**
     * Process uploaded image - handles file upload and media record.
     *
     * @param string $file_location
     * @param string $file_type
     * @param string $file_name
     * @param int $file_size
     * @param string $file_extension
     * @param string $new_filename
     * @param int $width
     * @param int $height
     * @param string $media_access
     * @param string $user_level
     * @param array $filtered
     * @param mixed $oldMediaId
     * @return void
     */
    private function processUploadedImage($file_location, $file_type, $file_name, $file_size, $file_extension, $new_filename, $width, $height, $media_access, $user_level, array $filtered, $oldMediaId = null)
    {
        $mediaLib = $this->mediaDao !== null ? $this->mediaDao : new MediaDao();

        if ($oldMediaId) {
            $sanitizer = new Sanitize();
            $oldMedia = $mediaLib->findMediaById($oldMediaId, $sanitizer);
            $oldMediaOwner = isset($oldMedia['media_user']) ? (string)$oldMedia['media_user'] : '';
            if ($oldMedia && !empty($oldMedia['media_filename']) && $oldMedia['media_filename'] !== 'nophoto.jpg'
                && MediaService::isMediaMutationAllowed(user_privilege(), $oldMediaOwner)) {
                $mediaLib->deleteMedia($oldMediaId, $sanitizer);
            }
        }

        $media_metavalue = array();

        if (in_array($file_extension, ['jpeg', 'jpg', 'png', 'gif', 'webp', 'bmp'])) {
            $media_metavalue = array(
              'Origin' => rename_file($file_name),
              'File type' => $file_type,
              'File size' => format_size_unit($file_size),
              'Uploaded at' => date("Y-m-d H:i:s"),
              'Dimension' => $width . 'x' . $height
            );
        }

        if (is_uploaded_file($file_location)) {
            upload_media($file_location, $file_type, $file_size, basename($new_filename));
        }

        $bind_media = [
          'media_filename' => $new_filename,
          'media_caption' => prevent_injection($filtered['post_title']),
          'media_type' => $file_type,
          'media_target' => 'blog',
          'media_user' => $user_level,
          'media_access' => $media_access,
          'media_status' => '1'
        ];

        $append_media = $mediaLib->createMedia($bind_media);
        $mediaLib->createMediaMeta([
          'media_id' => $append_media,
          'meta_key' => $new_filename,
          'meta_value' => json_encode($media_metavalue)
        ]);

        $this->setPostImage($append_media);
    }

    /**
     * postAuthorId
     * Checking whether author cookie_id or session_id exists
     *
     * @return int|false
     *
     */
    public function postAuthorId()
    {

        if (isset(Session::getInstance()->scriptlog_session_id)) {
            return Session::getInstance()->scriptlog_session_id;
        }

        return false;
    }

    /**
     * postAuthorLevel
     *
     * Checking whether author cookie_level or session_level exists.
     *
     * @return string|bool
     *
     */
    public function postAuthorLevel()
    {
        return user_privilege();
    }

    /**
     * Total posts records.
     *
     * @param array $data Optional list where the first element is the author ID.
     * @return int|null
     *
     */
    public function totalPosts(array $data = []): ?int
    {
        $author = isset($data[0]) ? (int)$data[0] : null;

        return $this->postDao->totalPostRecords($author);
    }

    /**
     * Get archive index (distinct year/month with post counts).
     *
     * @return array
     */
    public function getArchiveIndexApi()
    {
        return $this->postDao->findArchiveIndex();
    }

    /**
     * Get published posts by year for API.
     *
     * @param int $year
     * @param int $page
     * @param int $perPage
     * @param string $sortBy
     * @param string $sortOrder
     * @return array
     */
    public function getPostsByYearApi($year, $page = 1, $perPage = 10, $sortBy = 'ID', $sortOrder = 'DESC')
    {
        $offset = ($page - 1) * $perPage;
        return $this->postDao->findPostsByYear($year, $perPage, $offset, $sortBy, $sortOrder);
    }

    /**
     * Count published posts by year for API.
     *
     * @param int $year
     * @return int
     */
    public function countPostsByYearApi($year)
    {
        return $this->postDao->countPostsByYear($year);
    }

    /**
     * Get published posts by year and month for API.
     *
     * @param int $year
     * @param int $month
     * @param int $page
     * @param int $perPage
     * @param string $sortBy
     * @param string $sortOrder
     * @return array
     */
    public function getPostsByYearMonthApi($year, $month, $page = 1, $perPage = 10, $sortBy = 'ID', $sortOrder = 'DESC')
    {
        $offset = ($page - 1) * $perPage;
        return $this->postDao->findPostsByYearMonth($year, $month, $perPage, $offset, $sortBy, $sortOrder);
    }

    /**
     * Count published posts by year and month for API.
     *
     * @param int $year
     * @param int $month
     * @return int
     */
    public function countPostsByYearMonthApi($year, $month)
    {
        return $this->postDao->countPostsByYearMonth($year, $month);
    }

    /**
     * Search posts by keyword for API query endpoint.
     *
     * @param string $keyword
     * @param string $type 'blog', 'page', or 'all'
     * @param int $limit
     * @return array
     */
    public function searchPostsApi($keyword, $type = 'all', $limit = 50)
    {
        return $this->postDao->searchPostsApi($keyword, $type, $limit);
    }

    /**
     * Get active topics for a post.
     *
     * Public API reads must not expose hidden categories, so this delegates to
     * the same active-only lookup used by the frontend themes.
     *
     * @param int $postId
     * @return array
     */
    public function getPostTopicsApi($postId)
    {
        return $this->postDao->findActiveTopicsByPostId((int)$postId);
    }

    /**
     * Set topic relationships for a post.
     *
     * @param int $postId
     * @param array $topicIds
     * @return void
     */
    public function setPostTopicsApi($postId, $topicIds)
    {
        $this->postDao->setPostTopics((int)$postId, (array)$topicIds);
    }

    /**
     * Create a post for the API and return the new ID.
     *
     * @param array $data
     * @return int
     */
    public function createPostApi(array $data)
    {
        return $this->postDao->insertPostApi($data);
    }

    /**
     * Update a post with dynamic fields for the API.
     *
     * @param int $postId
     * @param array $data
     * @return void
     */
    public function updatePostApi($postId, array $data)
    {
        $this->postDao->updatePostApi($postId, $data);
    }

    /**
     * Delete a post and all related data.
     *
     * @param int $postId
     * @return void
     */
    public function removePostApi($postId)
    {
        $this->postDao->deletePostTopics($postId);
        $this->postDao->deletePostComments($postId);
        $this->postDao->deletePost($postId, $this->sanitizer);
    }

    /**
     * Get a post by ID (any status).
     *
     * @param int $postId
     * @return array|false
     */
    public function getPostByIdApi($postId)
    {
        return $this->postDao->getPostById((int)$postId);
    }

    /**
     * Get featured media row for the API.
     *
     * Normalizes the DAO result to null when no media exists so callers
     * never receive false or boolean true.
     *
     * @param int $mediaId
     * @return array|null Media row or null when missing
     */
    public function getFeaturedMediaApi($mediaId): ?array
    {
        $media = $this->mediaDao !== null ? $this->mediaDao->findMediaById((int)$mediaId, $this->sanitizer) : null;

        return is_array($media) ? $media : null;
    }

    /**
     * Get topic checkboxes for the post form.
     *
     * Returns plain HTML so controllers pass data to views instead of DAO
     * objects.
     *
     * @param int|string|null $postId Post ID to pre-check, null for new posts
     * @return string Checkbox HTML
     */
    public function getTopicCheckboxes($postId = null): string
    {
        return $this->topicDao !== null ? $this->topicDao->setCheckBoxTopic($postId) : null;
    }

    /**
     * Get media dropdown for the post form.
     *
     * Returns plain HTML so controllers pass data to views instead of DAO
     * objects.
     *
     * @param int|null $selected Media ID pre-selected in the list
     * @return string Dropdown HTML
     */
    public function getMediaDropdown($selected = null): string
    {
        return $this->mediaDao !== null ? $this->mediaDao->dropDownMediaSelect($selected) : null;
    }

    /**
     * Get media upload field for the post form.
     *
     * Returns plain HTML so controllers pass data to views instead of DAO
     * objects.
     *
     * @param int|null $mediaId Current media ID for existing posts
     * @return string Upload field HTML
     */
    public function getMediaUploadField($mediaId = null): string
    {
        return $this->mediaDao !== null ? $this->mediaDao->imageUploadHandler($mediaId) : null;
    }
}
