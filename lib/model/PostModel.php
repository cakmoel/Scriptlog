<?php

namespace Scriptlog\Model;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * class PostModel extends Dao
 *
 * @category Model class
 * @author M.Noermoehammad
 * @license MIT
 * @version 1.0
 *
 */

use Scriptlog\Core\BaseModel;
use Scriptlog\Core\Paginator;
use Scriptlog\Core\Sanitize;

class PostModel extends BaseModel
{
    /**
     * linkPosts
     * alias for link property from BaseModel
     *
     * @var object
     */
    private $linkPosts;

    /**
     * getPostFeeds
     *
     * Retrieve posts records for sharing post on post feeds
     *
     * @param integer $limit
     * @return bool|array
     *
     */
    public function getPostFeeds($limit)
    {

        $sql =  "SELECT p.ID, p.media_id, p.post_author,
                  p.post_date, p.post_modified, p.post_title,
                  p.post_slug, p.post_content, p.post_type,
                  p.post_status, p.post_tags, 
                  p.post_sticky, u.user_fullname, u.user_login
            FROM tbl_posts AS p
            INNER JOIN tbl_users AS u ON p.post_author = u.ID
            WHERE p.post_type = 'blog' AND p.post_status = 'publish'
            AND p.post_visibility = 'public'
            ORDER BY p.ID DESC LIMIT :limit";

        $data = array(':limit' => $limit);

        $this->setSQL($sql);

        $feeds = $this->findAll($data);

        return (empty($feeds)) ?: $feeds;
    }

    /**
     * getLatesetPosts
     *
     * retrieves latest posts and display it on homepage
     *
     * @param int|string $limit
     * @return mixed
     *
     */
    public function getLatestPosts($limit)
    {

        $sql = "SELECT p.ID, p.media_id, p.post_author,
            p.post_date AS created_at, p.post_modified AS modified_at,
            p.post_title, p.post_slug, p.post_content, p.post_summary,
            p.post_keyword, p.post_status, p.post_tags,
            p.post_type, p.comment_status,
            m.media_filename, m.media_caption, m.media_access,
            u.user_fullname, u.user_login,
            (SELECT COUNT(c.ID) FROM " . $this->table('tbl_comments') . " c WHERE c.comment_post_id = p.ID AND c.comment_status = 'approved') AS total_comments,
            (SELECT GROUP_CONCAT(CONCAT(t.ID, ':', t.topic_title, ':', t.topic_slug) SEPARATOR '|') 
             FROM " . $this->table('tbl_post_topic') . " pt 
             JOIN " . $this->table('tbl_topics') . " t ON pt.topic_id = t.ID 
             WHERE pt.post_id = p.ID AND t.topic_status = 'Y') AS topics_data
            FROM " . $this->table('tbl_posts') . " AS p
            LEFT JOIN " . $this->table('tbl_media') . " AS m ON p.media_id = m.ID
                AND m.media_target = 'blog'
                AND m.media_access = 'public'
                AND m.media_status = '1'
            INNER JOIN " . $this->table('tbl_users') . " AS u ON p.post_author = u.ID
            WHERE p.post_status = 'publish'
            AND p.post_type = 'blog'
            AND p.post_visibility = 'public'
            AND u.user_banned = '0'
            ORDER BY p.post_date DESC LIMIT :limit";

        $this->setSQL($sql);

        $latestPosts = $this->findAll([':limit' => $limit]);

        return (empty($latestPosts)) ?: $latestPosts;
    }
    /**
     * getAllBlogPosts
     *
     * @param object $sanitize
     * @param Paginator $perPage
     * @return bool|array
     *
     */
    public function getAllBlogPosts($sanitize, Paginator $perPage)
    {
        $entries = [];

        $this->linkPosts = $perPage;

        $stmt = $this->dbc->dbQuery("SELECT ID FROM tbl_posts WHERE post_type = 'blog' AND post_visibility = 'public'");

        $this->linkPosts->set_total($stmt->rowCount());

        $sql = "SELECT p.ID, p.media_id, p.post_author,
            p.post_date AS created_at,
            p.post_modified AS modified_at,
            p.post_title, p.post_slug, p.post_content, p.post_summary,
            p.post_keyword, p.post_type, p.post_status, p.post_sticky,
            u.user_login, u.user_fullname,
            m.media_filename, m.media_caption,
            (SELECT COUNT(c.ID) FROM " . $this->table('tbl_comments') . " c WHERE c.comment_post_id = p.ID AND c.comment_status = 'approved') AS total_comments,
            (SELECT GROUP_CONCAT(CONCAT(t.ID, ':', t.topic_title, ':', t.topic_slug) SEPARATOR '|') 
             FROM " . $this->table('tbl_post_topic') . " pt 
             JOIN " . $this->table('tbl_topics') . " t ON pt.topic_id = t.ID 
             WHERE pt.post_id = p.ID AND t.topic_status = 'Y') AS topics_data
    FROM " . $this->table('tbl_posts') . " AS p
    INNER JOIN " . $this->table('tbl_users') . " AS u ON p.post_author = u.ID
        LEFT JOIN " . $this->table('tbl_media') . " AS m ON p.media_id = m.ID
            AND m.media_target = 'blog'
            AND m.media_status = '1'
    WHERE p.post_type = 'blog'
        AND p.post_status = 'publish'
        AND p.post_visibility = 'public'
        AND u.user_banned = '0'
    ORDER BY p.ID DESC " . $this->linkPosts->get_limit($sanitize);
        $this->setSQL($sql);

        $entries = $this->findAll([]);

        $this->pagination = $this->linkPosts->page_links($sanitize);

        return (empty($entries)) ?: ['blogPosts' => $entries, 'paginationLink' => $this->pagination];
    }

    /**
     * getPostById
     *
     * retrieving detail post record by Id
     *
     * @param int|string $id
     * @return boolean|array|object|mixed
     *
     */
    public function getPostById($id)
    {
        $sql = "SELECT p.ID, p.media_id, p.post_author, p.post_date, p.post_modified, p.post_title, 
          p.post_slug, p.post_content, p.post_summary, p.post_keyword, p.post_status, p.post_sticky, 
          p.post_type, p.post_visibility, p.post_password, p.comment_status AS comment_permit, 
          m.media_filename, m.media_caption, m.media_target, 
          m.media_access, m.media_status, u.user_login, u.user_fullname
          FROM tbl_posts p
          LEFT JOIN tbl_media m ON p.media_id = m.ID AND m.media_target = 'blog' AND m.media_access = 'public' AND m.media_status = '1'
          LEFT JOIN tbl_users u ON p.post_author = u.ID
          WHERE p.ID = :ID 
          AND p.post_status = 'publish'
          AND p.post_visibility IN ('public', 'protected')
          AND p.post_type = 'blog'";

        $sanitizeid = Sanitize::severeSanitizer($id);
        $this->setSQL($sql);
        $item = $this->findRow([':ID' => $sanitizeid]);

        return (empty($item)) ?: $item;
    }

    /**
     * getPostBySlug
     *
     * retrieving post record by slug
     *
     * @param string $slug
     * @param int|null $fetchMode
     * @return array|false Post row, or false when no post matches
     *
     */
    public function getPostBySlug($slug, $fetchMode = null)
    {

        $sql = "SELECT p.ID, p.media_id, p.post_author,
                 p.post_date, p.post_modified, p.post_title,
                 p.post_slug, p.post_content, p.post_summary,
                 p.post_keyword, p.post_status, p.post_sticky, 
                 p.post_type, p.comment_status, 
                 m.media_filename, m.media_caption, m.media_target, m.media_access,
                 u.user_login, u.user_fullname
          FROM tbl_posts AS p
          INNER JOIN tbl_users AS u ON p.post_author = u.ID
          LEFT JOIN tbl_media AS m ON p.media_id = m.ID
              AND m.media_target = 'blog'
              AND m.media_access = 'public'
              AND m.media_status = '1'
          WHERE p.post_slug = :slug 
          AND p.post_status = 'publish'
          AND p.post_type = 'blog'";

        $slug_sanitized = Sanitize::severeSanitizer($slug);

        $this->setSQL($sql);

        $postBySlug = is_null($fetchMode) ? $this->findRow([':slug' => $slug_sanitized]) : $this->findRow([':slug' => $slug_sanitized], $fetchMode);

        return (empty($postBySlug)) ? false : $postBySlug;
    }

    /**
     * getPostByAuthor
     *
     * retrieving post records based on author
     *
     * @param string $author
     * @return mixed
     *
     */
    public function getPostByAuthor($author)
    {

        $sql = "SELECT p.ID, p.media_id, p.post_author,
                 p.post_date, p.post_modified, p.post_title,
                 p.post_slug, p.post_content, p.post_summary,
                 p.post_keyword, 
                 p.post_status, p.post_sticky, 
                 p.post_type, p.comment_status, 
                 m.media_filename, m.media_caption, m.media_target, m.media_access,
                 u.user_fullname, u.user_login
          FROM tbl_posts AS p
          INNER JOIN tbl_user AS u ON p.post_author = u.ID
          LEFT JOIN tbl_media AS m ON p.media_id = m.ID
              AND m.media_target = 'blog'
              AND m.media_access = 'public'
              AND m.media_status = '1'
          WHERE u.user_fullname = :author AND p.post_status = 'publish'
          AND p.post_type = 'blog'";

        $this->setSQL($sql);

        $postByAuthor = $this->findRow([':author' => $author]);

        return (empty($postByAuthor)) ?: $postByAuthor;
    }

    /**
     * getRandomHeadlinesPosts
     *
     * retrieving random headlines
     *
     * @method public getRandomHeadlinesPosts()
     * @return mixed
     *
     */
    public function getRandomHeadlines()
    {
        $candidateIds = $this->fetchRecentPostIds(
            "post_type = 'blog' AND post_status = 'publish' AND post_headlines = '1'",
            50
        );

        if (empty($candidateIds)) {
            // Same empty-result value as the (empty($x)) ?: $x idiom below.
            return true;
        }

        $pickedIds = $this->drawRandomIds($candidateIds, 5);
        $idParams = array();
        $placeholders = array();
        foreach (array_values($pickedIds) as $i => $pickedId) {
            $key = ':pid' . $i;
            $placeholders[] = $key;
            $idParams[$key] = $pickedId;
        }
        $inList = implode(',', $placeholders);

        $sql = "SELECT p.ID, p.media_id, p.post_author,
        p.post_date, p.post_modified, p.post_title,
        p.post_slug, p.post_content, p.post_summary,
        p.post_keyword, p.post_sticky, p.post_type, p.post_status, 
        p.post_tags, u.user_login, u.user_fullname,
        m.media_filename, m.media_caption, m.media_type, m.media_target, m.media_access
        FROM tbl_posts AS p
        INNER JOIN tbl_users AS u ON p.post_author = u.ID
        LEFT JOIN tbl_media AS m ON p.media_id = m.ID
            AND m.media_target = 'blog' 
        WHERE p.post_type = 'blog'
        AND p.post_status = 'publish' 
        AND p.post_headlines = '1'
        AND p.ID IN ($inList)";

        $this->setSQL($sql);

        $headlines = $this->findAll($idParams);

        return (empty($headlines)) ?: $headlines;
    }

    /**
     * getRelatedPosts
     *
     * retrieving related post records
     *
     * @param string $post_title
     * @return array Related posts (empty array when none match)
     *
     */
    public function getRelatedPosts($post_title)
    {

        $sql = "SELECT ID, media_id, post_author, post_date, post_modified,
                 post_title, post_slug, post_content,
                 MATCH(post_tags, post_title, post_content) AGAINST(?) AS score
          FROM tbl_posts
          WHERE MATCH(post_tags, post_title, post_content) AGAINST(?)
          ORDER BY score DESC LIMIT 3";

        $this->setSQL($sql);

        $relatedPosts = $this->findAll([$post_title, $post_title]);

        return (empty($relatedPosts)) ? [] : $relatedPosts;
    }

    /**
     * getRandomPosts
     *
     * retrieving random posts and display it on homepage
     *
     * @param int|string $start
     * @param int|string $end
     * @return mixed
     *
     */
    public function getRandomPosts($start, $end)
    {
        $candidateIds = $this->fetchRecentPostIds(
            "post_type = 'blog' AND post_status = 'publish' AND post_visibility = 'public'",
            50
        );

        if (empty($candidateIds)) {
            // Same empty-result value as the (empty($x)) ?: $x idiom below.
            return true;
        }

        $pickedIds = $this->drawRandomIds($candidateIds, 3);
        $idParams = array();
        $placeholders = array();
        foreach (array_values($pickedIds) as $i => $pickedId) {
            $key = ':pid' . $i;
            $placeholders[] = $key;
            $idParams[$key] = $pickedId;
        }
        $inList = implode(',', $placeholders);

        $sql = "SELECT p.ID, p.media_id, p.post_author, p.post_date, p.post_modified,
                   p.post_title, p.post_slug, p.post_content,
                   m.media_filename, m.media_caption, u.user_login, u.user_fullname,
                   (SELECT COUNT(c.ID) FROM " . $this->table('tbl_comments') . " c WHERE c.comment_post_id = p.ID AND c.comment_status = 'approved') AS total_comments,
                   (SELECT GROUP_CONCAT(CONCAT(t.ID, ':', t.topic_title, ':', t.topic_slug) SEPARATOR '|') 
                    FROM " . $this->table('tbl_post_topic') . " pt 
                    JOIN " . $this->table('tbl_topics') . " t ON pt.topic_id = t.ID 
                    WHERE pt.post_id = p.ID AND t.topic_status = 'Y') AS topics_data
          FROM " . $this->table('tbl_posts') . " AS p
          INNER JOIN " . $this->table('tbl_users') . " AS u ON p.post_author = u.ID
          LEFT JOIN " . $this->table('tbl_media') . " AS m ON p.media_id = m.ID
              AND m.media_target = 'blog'
          WHERE p.post_type = 'blog'
          AND p.post_status = 'publish'
          AND p.post_visibility = 'public'
          AND p.ID IN ($inList)
          LIMIT :position, :end";

        $this->setSQL($sql);

        $data = array_merge($idParams, array(':position' => $start, ':end' => $end));

        $randomPosts = $this->findAll($data);

        return (empty($randomPosts)) ?: $randomPosts;
    }
    /**
     * getPostsOnSidebar
     *
     * @param int|string $limit
     * @return array
     *
     */
    public function getPostsOnSidebar($limit)
    {

        $sql = "SELECT p.ID, p.media_id, p.post_author, p.post_date, p.post_modified, p.post_title,
               p.post_slug, p.post_content, p.post_summary,
               p.post_keyword, p.post_sticky,
               p.post_type, p.post_status, u.user_login, u.user_fullname,
               (SELECT COUNT(c.ID) FROM " . $this->table('tbl_comments') . " c WHERE c.comment_post_id = p.ID AND c.comment_status = 'approved') AS total_comments
            FROM tbl_posts AS p
            INNER JOIN tbl_users AS u ON p.post_author = u.ID
            WHERE p.post_type = 'blog' 
            AND p.post_status = 'publish'
            AND p.post_visibility = 'public'
            ORDER BY p.post_date DESC LIMIT :limit ";

        $this->setSQL($sql);

        $sidebar_posts = $this->findAll([':limit' => $limit]);

        return (empty($sidebar_posts)) ?: ['sidebarPosts' => $sidebar_posts];
    }

    /**
     * fetchRecentPostIds
     *
     * Fetch candidate post IDs from a bounded recent window using the
     * indexed ID DESC path (no full-table random ordering scan).
     *
     * @param string $where WHERE clause without the WHERE keyword.
     * @param int $window Maximum candidates to consider.
     * @return array List of post IDs.
     */
    private function fetchRecentPostIds($where, $window)
    {
        $window = max(1, (int)$window);
        $sql = "SELECT ID FROM " . $this->table('tbl_posts')
            . " WHERE " . $where . " ORDER BY ID DESC LIMIT " . $window;

        $this->setSQL($sql);
        $rows = $this->findAll(array());

        $ids = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $id = is_array($row) ? (isset($row['ID']) ? $row['ID'] : null) : (isset($row->ID) ? $row->ID : null);
                if ($id !== null) {
                    $ids[] = (int)$id;
                }
            }
        }

        return $ids;
    }

    /**
     * drawRandomIds
     *
     * Pick up to $need IDs from the candidate window using random_int()
     * (PHP 7.4 compatible). Spread is spot-checked, not guaranteed uniform
     * over huge tables, which is fine for sidebar widgets.
     *
     * @param array $candidateIds Candidate post IDs.
     * @param int $need Number of IDs to draw.
     * @return array Drawn post IDs.
     */
    private function drawRandomIds(array $candidateIds, $need)
    {
        $total = count($candidateIds);
        $need = min(max(1, (int)$need), $total);

        for ($i = $total - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $candidateIds[$i];
            $candidateIds[$i] = $candidateIds[$j];
            $candidateIds[$j] = $tmp;
        }

        return array_slice($candidateIds, 0, $need);
    }
}
