<?php

/**
 * Tastybites Theme Post Helpers
 *
 * Post/page/archive/topic/tag retrieval helpers for the Bootstrap Tastybites
 * theme. Extracted from the monolithic functions.php (module split
 * remediation). All functions use function_exists() guards to avoid
 * redeclaration errors.
 *
 * @category Theme Function
 * @package Scriptlog
 */

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Create a PageModel when available.
 *
 * @return PageModel|string Page model, or an empty string when unavailable.
 */
if (!function_exists('initialize_page')) {
    function initialize_page()
    {
        return class_exists('PageModel') ? new PageModel() : "";
    }
}

/**
 * Create a PostModel when available.
 *
 * @return PostModel|string Post model, or an empty string when unavailable.
 */
if (!function_exists('initialize_post')) {
    function initialize_post()
    {
        return class_exists('PostModel') ? new PostModel() : "";
    }
}

/**
 * Create a CommentModel when available.
 *
 * @return CommentModel|string Comment model, or an empty string when unavailable.
 */
if (!function_exists('initialize_comment')) {
    function initialize_comment()
    {
        return class_exists('CommentModel') ? new CommentModel() : "";
    }
}

/**
 * Create an ArchivesModel when available.
 *
 * @return ArchivesModel|string Archive model, or an empty string when unavailable.
 */
if (!function_exists('initialize_archive')) {
    function initialize_archive()
    {
        return class_exists('ArchivesModel') ? new ArchivesModel() : "";
    }
}

/**
 * Create a TopicModel when available.
 *
 * @return TopicModel|string Topic model, or an empty string when unavailable.
 */
if (!function_exists('initialize_topic')) {
    function initialize_topic()
    {
        return class_exists('TopicModel') ? new TopicModel() : "";
    }
}

/**
 * Create a TagModel when available.
 *
 * @return TagModel|string Tag model, or an empty string when unavailable.
 */
if (!function_exists('initialize_tag')) {
    function initialize_tag()
    {
        return class_exists('TagModel') ? new TagModel() : "";
    }
}

/**
 * Create a GalleryModel when available.
 *
 * @return GalleryModel|string Gallery model, or an empty string when unavailable.
 */
if (!function_exists('initialize_gallery')) {
    function initialize_gallery()
    {
        return class_exists('GalleryModel') ? new GalleryModel() : "";
    }
}

/**
 * Get random featured posts for the hero area.
 *
 * @return iterable<mixed> Featured post rows.
 */
if (!function_exists('featured_post')) {
    function featured_post()
    {
        $headlines = class_exists('FrontContentModel') ? FrontContentModel::frontRandomHeadlines(initialize_post()) : "";
        return is_iterable($headlines) ? $headlines : array();
    }
}

/**
 * Get a random sticky page.
 *
 * @return iterable<mixed> Sticky page rows.
 */
if (!function_exists('sticky_page')) {
    function sticky_page()
    {
        $sticky_page = class_exists('FrontContentModel') ? FrontContentModel::frontRandomStickyPage(initialize_page()) : "";
        return is_iterable($sticky_page) ? $sticky_page : array();
    }
}

/**
 * Get a range of random posts.
 *
 * @param int $start Start offset.
 * @param int $end End offset.
 * @return iterable<mixed> Random post rows.
 */
if (!function_exists('random_posts')) {
    function random_posts($start, $end)
    {
        $random_posts = class_exists('FrontContentModel') ? FrontContentModel::frontRandomPosts($start, $end, initialize_post()) : "";
        return is_iterable($random_posts) ? $random_posts : array();
    }
}

/**
 * Get the latest published posts.
 *
 * @param int $limit Maximum number of posts.
 * @param string|null $position Optional widget position.
 * @return iterable<mixed> Latest post rows.
 */
if (!function_exists('latest_posts')) {
    function latest_posts($limit, $position = null)
    {
        $latest_posts = class_exists('FrontContentModel') ? FrontContentModel::frontLatestPosts($limit, initialize_post(), $position) : "";
        return is_iterable($latest_posts) ? $latest_posts : array();
    }
}

/**
 * Normalize sidebar aggregates into a display-ready SidebarViewModel.
 *
 * Latest posts, categories, archives and tags are gathered once through the
 * existing theme helpers, escaped at this boundary, and handed to the shared
 * ViewModel factory. Sidebar templates therefore render prepared values only
 * and do not repeat database lookups or permalink() calls per item.
 *
 * @return \Scriptlog\Core\Theme\SidebarViewModel Prepared sidebar data.
 */
if (!function_exists('prepare_sidebar')) {
    function prepare_sidebar(): \Scriptlog\Core\Theme\SidebarViewModel
    {
        $latest = array();

        if (function_exists('latest_posts')) {
            $posts = latest_posts(5, 'sidebar');
            $items = (isset($posts['sidebarPosts']) && is_array($posts['sidebarPosts']))
                ? $posts['sidebarPosts']
                : array();

            foreach ($items as $latest_post) {
                $post_id = isset($latest_post['ID']) ? abs((int)$latest_post['ID']) : 0;
                $author = (isset($latest_post['user_fullname']) && $latest_post['user_fullname'] !== '')
                    ? theme_escape_title($latest_post['user_fullname'])
                    : ((isset($latest_post['user_login']) && $latest_post['user_login'] !== '')
                        ? theme_escape_title($latest_post['user_login'])
                        : '');

                if (isset($latest_post['total_comments']) && is_numeric($latest_post['total_comments'])) {
                    $comments = (string)(int)$latest_post['total_comments'];
                } elseif ($post_id > 0 && function_exists('total_comment')) {
                    $commentCount = total_comment($post_id);
                    $comments = isset($commentCount['total']) ? (string)(int)$commentCount['total'] : '0';
                } else {
                    $comments = '0';
                }

                $latest[] = \Scriptlog\Core\Theme\ThemeHelper::factory()->makePostFromPrepared(array(
                    'id'       => (string)$post_id,
                    'title'    => isset($latest_post['post_title']) ? theme_escape_title($latest_post['post_title']) : '',
                    'url'      => $post_id > 0 ? theme_post_url($latest_post) : '#',
                    'author'   => $author,
                    'comments' => $comments,
                ));
            }
        }

        $categories = array();
        if (function_exists('sidebar_topics')) {
            foreach (sidebar_topics() as $category) {
                $categories[] = array(
                    'title' => isset($category['topic_title']) ? theme_escape_title($category['topic_title']) : '',
                    'url'   => (isset($category['ID']) && (int)$category['ID'] > 0) ? theme_topic_url($category) : '#',
                    'count' => isset($category['total_posts']) ? theme_escape_html((string)$category['total_posts']) : '',
                );
            }
        }

        $archives = array();
        if (function_exists('retrieve_archives')) {
            foreach (retrieve_archives() as $archive) {
                $month = isset($archive['month_archive']) ? (string)$archive['month_archive'] : '';
                $year = isset($archive['year_archive']) ? (string)$archive['year_archive'] : '';
                $archives[] = array(
                    'label' => theme_escape_html(theme_month_name($month) . ' ' . $year),
                    'url'   => theme_archive_url($month, $year),
                    'count' => isset($archive['total_archive']) ? theme_escape_html((string)$archive['total_archive']) : '',
                );
            }
        }

        $tags = array();
        $frontService = function_exists('front_service') ? front_service() : null;
        if ($frontService && method_exists($frontService, 'getTagLists')) {
            foreach ($frontService->getTagLists() as $tag) {
                $tag = (string)$tag;
                $tags[] = array(
                    'label' => theme_escape_html(theme_text($tag)),
                    'url'   => theme_tag_url($tag),
                );
            }
        }

        return \Scriptlog\Core\Theme\ThemeHelper::factory()->makeSidebarFromPrepared(array(
            'latest_posts'  => $latest,
            'categories'    => $categories,
            'archives'      => $archives,
            'tags'          => $tags,
            'search_action' => function_exists('theme_search_url') ? theme_search_url() : (string)app_url() . DS,
        ));
    }
}

if (!function_exists('format_topics')) {
/**
 * Format topics data into HTML category links
 *
 * Parses pipe-delimited topic strings (id:title:slug) from the database
 * and returns comma-separated HTML anchor links. Handles colons in
 * topic titles by extracting ID from the start and slug from the end.
 *
 * @param string|null $topics_data Pipe-delimited topic data from GROUP_CONCAT
 * @return string HTML links joined by ', ' or empty string
 */
    function format_topics($topics_data)
    {
        if (empty($topics_data)) {
            return "";
        }

        $topics = explode('|', $topics_data);
        $links = [];

        foreach ($topics as $topic) {
            $topic = trim($topic, " \t\n\r\0\x0B");

            if ($topic === '') {
                continue;
            }

            $parts = explode(':', $topic);

            if (count($parts) < 3) {
                continue;
            }

            $id = array_shift($parts);
            $slug = array_pop($parts);
            $title = implode(':', $parts);

            if ($id === '' || $slug === '') {
                continue;
            }

            $permalink = theme_topic_url(array('ID' => $id, 'topic_slug' => $slug));

            $title_esc = theme_escape_title($title);
            $links[] = "<a href='{$permalink}'>{$title_esc}</a>";
        }

        return $links ? implode(' ', $links) : "";
    }
}

/**
 * retrieves_topic_simple() - Get topic links for post
 */
if (!function_exists('retrieves_topic_simple')) {
    /**
     * Render active topic links for one post.
     *
     * Uses PostDao instead of raw theme SQL and composes URLs with
     * theme_topic_url() so a listing of posts no longer performs one
     * database-backed permalinks() call per topic.
     *
     * @param int $id Post identifier.
     * @return string HTML anchor links, or an empty string on failure.
     */
    function retrieves_topic_simple($id)
    {
        $topics = tastybites_post_topics((int)$id);

        return tastybites_topic_links($topics);
    }
}

/**
 * retrieves_topic_prepared() - Get topic links with status check
 */
if (!function_exists('retrieves_topic_prepared')) {
    /**
     * Render active topic links for one post (prepared-statement compatibility).
     *
     * Kept for backward compatibility with templates that call the legacy
     * helper name. Both functions now share the DAO-backed implementation.
     *
     * @param int $id Post identifier.
     * @return string HTML anchor links, or an empty string on failure.
     */
    function retrieves_topic_prepared($id)
    {
        return retrieves_topic_simple($id);
    }
}

/**
 * Fetch active topics attached to a post through the DAO layer.
 *
 * @param int $postId Post identifier.
 * @return array<int, array<string, mixed>> Active topic rows.
 */
if (!function_exists('tastybites_post_topics')) {
    function tastybites_post_topics(int $postId): array
    {
        if ($postId <= 0 || !class_exists('Scriptlog\\Dao\\PostDao')) {
            return [];
        }

        try {
            $dao = new \Scriptlog\Dao\PostDao();
            $topics = $dao->findActiveTopicsByPostId($postId);
        } catch (Throwable $e) {
            return [];
        }

        return is_array($topics) ? $topics : [];
    }
}

/**
 * Convert active topic rows to escaped HTML links.
 *
 * @param array<int, array<string, mixed>> $topics Active topic rows.
 * @return string HTML anchor links joined without separators.
 */
if (!function_exists('tastybites_topic_links')) {
    function tastybites_topic_links(array $topics): string
    {
        $categories = [];

        foreach ($topics as $topic) {
            $url = theme_topic_url(array(
                'ID' => isset($topic['ID']) ? $topic['ID'] : 0,
                'topic_slug' => isset($topic['topic_slug']) ? $topic['topic_slug'] : '',
            ));

            $title = theme_escape_title(isset($topic['topic_title']) ? $topic['topic_title'] : '');
            $categories[] = "<a href='{$url}'>{$title}</a>";
        }

        return implode('', $categories);
    }
}

/**
 * Get topics for the sidebar widget.
 *
 * @return iterable<mixed> Topic rows.
 */
if (!function_exists('sidebar_topics')) {
    function sidebar_topics()
    {
        $sidebar_topics = class_exists('FrontContentModel') ? FrontContentModel::frontSidebarTopics(initialize_topic()) : "";
        return is_iterable($sidebar_topics) ? $sidebar_topics : array();
    }
}

/**
 * Get tag links for the sidebar widget.
 *
 * @return string|array<int, string> Rendered tag links or tag values.
 */
if (!function_exists('retrieve_tags')) {
    function retrieve_tags()
    {
        return (function_exists('outputting_tags')) ? outputting_tags() : "";
    }
}

/**
 * Build a tag link for a post.
 *
 * @param int|string $id Post identifier or tag value.
 * @return string Rendered tag link.
 */
if (!function_exists('link_tag')) {
    function link_tag($id)
    {
        return (class_exists('FrontContentModel')) ? FrontContentModel::frontLinkTag($id, initialize_tag()) : "";
    }
}

/**
 * Build a topic link for a post.
 *
 * @param int $id Topic identifier.
 * @return string Rendered topic link.
 */
if (!function_exists('link_topic')) {
    function link_topic($id)
    {
        return (class_exists('FrontContentModel')) ? FrontContentModel::frontLinkTopic($id, initialize_topic()) : "";
    }
}

/**
 * Get all posts for the blog listing.
 *
 * @return iterable<mixed> Blog post rows.
 */
if (!function_exists('retrieve_blog_posts')) {
    function retrieve_blog_posts()
    {
        $posts = class_exists('FrontContentModel') ? FrontContentModel::frontBlogPosts(initialize_post()) : "";
        return is_iterable($posts) ? $posts : array();
    }
}

/**
 * Get a single post by identifier.
 *
 * @param int $id Post identifier.
 * @return iterable<mixed> Matching post rows.
 */
if (!function_exists('retrieve_detail_post')) {
    function retrieve_detail_post($id)
    {
        $detail_post = class_exists('FrontContentModel') ? FrontContentModel::frontPostById($id, initialize_post()) : "";
        return is_iterable($detail_post) ? $detail_post : array();
    }
}

/**
 * Get posts for a monthly archive.
 *
 * @param array<string, mixed> $values Archive month and year values.
 * @return iterable<mixed> Archive post rows.
 */
if (!function_exists('posts_by_archive')) {
    function posts_by_archive(array $values)
    {
        $archives = class_exists('FrontContentModel') ? FrontContentModel::frontPostsByArchive($values, initialize_archive()) : "";
        return is_iterable($archives) ? $archives : array();
    }
}

/**
 * Get the archive index rows.
 *
 * @return iterable<mixed> Archive rows.
 */
if (!function_exists('archive_index')) {
    function archive_index()
    {
        $archives = class_exists('FrontContentModel') ? FrontContentModel::frontArchiveIndex(initialize_archive()) : "";
        return is_iterable($archives) ? $archives : array();
    }
}

/**
 * Get posts for a tag archive.
 *
 * @param string $tag Tag slug.
 * @return iterable<mixed> Tagged post rows.
 */
if (!function_exists('posts_by_tag')) {
    function posts_by_tag($tag)
    {
        $tags = class_exists('FrontContentModel') ? FrontContentModel::frontPostsByTag($tag, initialize_tag()) : "";
        return is_iterable($tags) ? $tags : array();
    }
}

/**
 * Search posts by tag through the frontend service.
 *
 * @param string $tag Tag value.
 * @return iterable<mixed> Matching post rows.
 */
if (!function_exists('searching_by_tag')) {
    function searching_by_tag($tag)
    {
        $frontService = function_exists('front_service') ? front_service() : null;
        $tags = $frontService ? $frontService->searchTag($tag) : "";
        return is_iterable($tags) ? $tags : array();
    }
}

/**
 * Get posts and pagination for a category archive.
 *
 * @param int $topicId Topic identifier.
 * @return array<string, mixed> Entries and pagination payload.
 */
if (!function_exists('posts_by_category')) {
    function posts_by_category($topicId)
    {
        $result = class_exists('FrontContentModel')
            ? FrontContentModel::frontPostsByTopic($topicId, initialize_topic())
            : array();
        $entries = isset($result['entries']) ? $result['entries'] : array();
        $pagination = isset($result['pagination']) ? $result['pagination'] : "";

        return is_iterable($entries) ? array('entries' => $entries, 'pagination' => $pagination) : array();
    }
}

/**
 * Build a permalink-aware post URL from an already-prepared post row.
 *
 * This replaces a per-card permalinks() lookup. The slug is taken from the
 * prepared row, so list templates do not trigger an extra database query per
 * card. The result is escaped once at this boundary.
 *
 * @param array<string, mixed> $row Prepared post row containing ID + post_slug.
 * @return string Escaped absolute post URL, or "#" when the ID is unusable.
 */
if (!function_exists('theme_post_url')) {
    function theme_post_url(array $row): string
    {
        static $base = null;
        static $rewrite = null;

        if (isset($row['url']) && $row['url'] !== '') {
            return theme_escape_html((string)$row['url']);
        }

        $id = isset($row['ID']) ? (int)$row['ID'] : 0;

        if ($id <= 0) {
            return "#";
        }

        if ($base === null) {
            $base = (string)app_url();
            $rewrite = (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes');
        }

        if ($rewrite) {
            $slug = isset($row['post_slug']) ? (string)$row['post_slug'] : '';
            $url = $base . DS . 'post' . DS . $id . ($slug !== '' ? DS . $slug : '');
        } else {
            $url = $base . DS . '?p=' . $id;
        }

        return theme_escape_html($url);
    }
}

/**
 * Build a permalink-aware static page URL from a prepared row.
 *
 * @param array<string, mixed> $row Prepared page row (ID, post_slug).
 * @return string Escaped absolute page URL, or "#" when no usable ID.
 */
if (!function_exists('theme_page_url')) {
    function theme_page_url(array $row): string
    {
        static $base = null;
        static $rewrite = null;

        $id = isset($row['ID']) ? (int)$row['ID'] : 0;

        if ($id <= 0) {
            return "#";
        }

        if ($base === null) {
            $base = (string)app_url();
            $rewrite = (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes');
        }

        if ($rewrite) {
            $slug = isset($row['post_slug']) ? (string)$row['post_slug'] : '';
            $url = $base . DS . 'page' . DS . ($slug !== '' ? $slug : $id);
        } else {
            $url = $base . DS . '?pg=' . $id;
        }

        return theme_escape_html($url);
    }
}

/**
 * Build a permalink-aware category URL from a prepared topic row.
 *
 * @param array<string, mixed> $row Prepared topic row (ID, topic_slug).
 * @return string Escaped absolute category URL, or "#" when no usable ID.
 */
if (!function_exists('theme_topic_url')) {
    function theme_topic_url(array $row): string
    {
        static $base = null;
        static $rewrite = null;

        $id = isset($row['ID']) ? (int)$row['ID'] : 0;

        if ($id <= 0) {
            return "#";
        }

        if ($base === null) {
            $base = (string)app_url();
            $rewrite = (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes');
        }

        if ($rewrite) {
            $slug = isset($row['topic_slug']) ? (string)$row['topic_slug'] : '';
            $url = $base . DS . 'category' . DS . ($slug !== '' ? $slug : $id);
        } else {
            $url = $base . DS . '?cat=' . $id;
        }

        return theme_escape_html($url);
    }
}

/**
 * Build a permalink-aware tag archive URL.
 *
 * @param string $tag Raw tag value (display form).
 * @return string Escaped absolute tag URL.
 */
if (!function_exists('theme_tag_url')) {
    function theme_tag_url(string $tag): string
    {
        static $base = null;
        static $rewrite = null;

        if ($base === null) {
            $base = (string)app_url();
            $rewrite = (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes');
        }

        $encoded_tag = rawurlencode($tag);
        $url = $rewrite
            ? $base . DS . 'tag' . DS . $encoded_tag
            : $base . DS . '?tag=' . $encoded_tag;

        return theme_escape_html($url);
    }
}

/**
 * Build a permalink-aware monthly archive URL.
 *
 * @param string $month Two-digit month number.
 * @param string $year Four-digit year.
 * @return string Escaped absolute archive URL.
 */
if (!function_exists('theme_archive_url')) {
    function theme_archive_url(string $month, string $year): string
    {
        static $base = null;
        static $rewrite = null;

        if ($base === null) {
            $base = (string)app_url();
            $rewrite = (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes');
        }

        $padded = str_pad($month, 2, '0', STR_PAD_LEFT);

        $url = $rewrite
            ? $base . DS . 'archive' . DS . $padded . DS . $year
            : $base . DS . '?a=' . $year . $padded;

        return theme_escape_html($url);
    }
}

/**
 * Translate a two-digit month number to its English name.
 *
 * @param string $month Month number (01-12).
 * @return string Month name, or the original value when it is invalid.
 */
if (!function_exists('theme_month_name')) {
    function theme_month_name(string $month): string
    {
        $dateTime = DateTime::createFromFormat('!m', $month);

        return $dateTime instanceof DateTime ? $dateTime->format('F') : $month;
    }
}

/**
 * Build the frontend search-page URL for the active permalink setting.
 *
 * With SEO permalinks enabled the search page is /search; with query-string
 * routing the app root handles ?q=. The value is returned raw so each caller
 * can escape it in its own output context.
 *
 * @return string Absolute search URL (unescaped).
 */
if (!function_exists('theme_search_url')) {
    function theme_search_url(): string
    {
        static $url = null;

        if ($url === null) {
            $base = (string)app_url();
            $url = (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes')
                ? $base . DS . 'search'
                : $base . DS;
        }

        return $url;
    }
}

/**
 * Normalize a raw post row into an already-escaped PostViewModel for cards.
 *
 * Escaping happens exactly once here: plain text uses theme_escape_title()
 * (TastyBites stores some titles with entities), while excerpts are sanitized
 * with paragraph_trim()/safe_html() and printed as trusted HTML by the card
 * partial. Decoding already-sanitized excerpts would undo their escaping, so
 * they are deliberately not passed through theme_escape_title().
 *
 * @param array<string, mixed> $entry Raw post row from a listing helper.
 * @return \Scriptlog\Core\Theme\PostViewModel Prepared, display-ready card data.
 */
if (!function_exists('prepare_post_card')) {
    function prepare_post_card(array $entry): \Scriptlog\Core\Theme\PostViewModel
    {
        $id = isset($entry['ID']) ? (int)$entry['ID'] : 0;
        $title = isset($entry['post_title']) ? theme_escape_title($entry['post_title']) : '';
        $image = (isset($entry['media_filename']) && $entry['media_filename'] !== '')
            ? theme_escape_html($entry['media_filename'])
            : '';
        $caption = (isset($entry['media_caption']) && $entry['media_caption'] !== '')
            ? theme_escape_title($entry['media_caption'])
            : $title;
        $content = (isset($entry['post_content']) && $entry['post_content'] !== '')
            ? paragraph_l2br(safe_html(paragraph_trim($entry['post_content'])))
            : '';
        $created = isset($entry['created_at']) ? $entry['created_at'] : '';
        $modified = isset($entry['modified_at']) ? $entry['modified_at'] : $created;
        $date = ($modified !== '') ? theme_escape_html(make_date($modified)) : theme_escape_html(make_date($created));
        $author = (isset($entry['user_fullname']) && $entry['user_fullname'] !== '')
            ? theme_escape_title($entry['user_fullname'])
            : (isset($entry['user_login']) ? theme_escape_title($entry['user_login']) : '');
        if (isset($entry['total_comments']) && is_numeric($entry['total_comments'])) {
            $comments = (int)$entry['total_comments'];
        } elseif ($id > 0 && function_exists('total_comment')) {
            $commentCount = total_comment($id);
            $comments = isset($commentCount['total']) ? (int)$commentCount['total'] : 0;
        } else {
            $comments = 0;
        }
        $topics = (isset($entry['topics_data']) && $entry['topics_data'] !== '')
            ? format_topics($entry['topics_data'])
            : '';
        $url = theme_post_url($entry);

        return \Scriptlog\Core\Theme\ThemeHelper::factory()->makePostFromPrepared(array(
            'id'            => (string)$id,
            'title'         => $title,
            'url'           => $url,
            'content'       => $content,
            'media'         => $image,
            'media_caption' => $caption,
            'date'          => $date,
            'author'        => $author,
            'comments'      => (string)$comments,
            'topics'        => $topics,
        ));
    }
}

/**
 * Get archives for the sidebar widget.
 *
 * @return iterable<mixed> Archive rows.
 */
if (!function_exists('retrieve_archives')) {
    function retrieve_archives()
    {
        $archives = class_exists('FrontContentModel') ? FrontContentModel::frontSidebarArchives(initialize_archive()) : "";
        return is_iterable($archives) ? $archives : array();
    }
}

/**
 * Get a page by identifier or slug.
 *
 * @param int|string $arg Page identifier or slug.
 * @param string $rewrite Permalink mode ("yes" or "no").
 * @return iterable<mixed> Matching page rows.
 */
if (!function_exists('retrieve_page')) {
    function retrieve_page($arg, $rewrite)
    {
        if ($rewrite == 'no') {
            $page = class_exists('FrontContentModel') ? FrontContentModel::frontPageById($arg, initialize_page()) : "";
            return is_iterable($page) ? $page : [];
        } else {
            $page = class_exists('FrontContentModel') ? FrontContentModel::frontPageBySlug($arg, initialize_page()) : "";
            return is_iterable($page) ? $page : [];
        }
    }
}

/**
 * Render the empty-blog guidance alert.
 *
 * @return string Alert markup.
 */
if (!function_exists('nothing_found')) {
    function nothing_found()
    {
        $site_url = function_exists('app_url') ? theme_escape_html(app_url() . "/admin/login.php") : "#";

        return <<<_NOTHING_FOUND
<div class="alert alert-warning" role="alert">
  <h4 class="alert-heading">Whoops!</h4>
  <p>I haven't posted to my blog yet!</p>
  <hr>
  <p class="mb-0">Please go to <a href="$site_url" target="_blank" rel="noopener noreferrer" title="administrator panel">administrator panel</a> to populate your blog.</p>
</div>
_NOTHING_FOUND;
    }
}

/**
 * Build the previous-post navigation link.
 *
 * @param int $id Current post identifier.
 * @return string|null Rendered link, or null when no previous post exists.
 */
if (!function_exists('previous_post')) {
    function previous_post($id)
    {
        $html = null;

        $postDao = class_exists('PostDao') ? new PostDao() : null;
        if (!$postDao) {
            return $html;
        }

        $row = $postDao->findAdjacentPost((int)$id, 'previous');

        if (!empty($row)) {
            $html .= '<a href="' . theme_post_url($row) . '" class="prev-post text-left d-flex align-items-center">';
            $html .= '<div class="icon prev"><i class="fa fa-angle-left" aria-hidden="true"></i></div>';
            $html .= '<div class="text"><strong class="text-primary">Previous Post </strong>';
            $html .= '<h6>' . theme_escape_html($row['post_title']) . '</h6>';
            $html .= '</div>';
            $html .= '</a>';
        }

        return $html;
    }
}

/**
 * Build the next-post navigation link.
 *
 * @param int $id Current post identifier.
 * @return string|null Rendered link, or null when no next post exists.
 */
if (!function_exists('next_post')) {
    function next_post($id)
    {
        $html = null;

        $postDao = class_exists('PostDao') ? new PostDao() : null;
        if (!$postDao) {
            return $html;
        }

        $row = $postDao->findAdjacentPost((int)$id, 'next');

        if (!empty($row)) {
            $html .= '<a href="' . theme_post_url($row) . '" class="next-post text-right d-flex align-items-center justify-content-end">';
            $html .= '<div class="text"><strong class="text-primary">Next Post </strong>';
            $html .= '<h6>' . theme_escape_html($row['post_title']) . '</h6>';
            $html .= '</div>';
            $html .= '<div class="icon next"><i class="fa fa-angle-right" aria-hidden="true"></i></div>';
            $html .= '</a>';
        }

        return $html;
    }
}

/**
 * Format a stored timestamp for display.
 *
 * @param string $timestamp Stored date value.
 * @return string Formatted date, or an empty string.
 */
if (!function_exists('make_date')) {
    function make_date(string $timestamp): string
    {
        if (empty($timestamp)) {
            return '';
        }
        return date('F j, Y', strtotime($timestamp));
    }
}

if (!function_exists('theme_text')) {
    /**
     * Return a post-row text value with stored character references decoded.
     *
     * Titles, captions, and alt text saved through the editor may already
     * contain HTML entities (e.g. &apos;). Helpers that escape internally
     * (invoke_responsive_image) must receive the decoded form so the entity
     * is not encoded a second time. The return value is NOT escaped; code
     * that echoes it directly must use theme_escape_title() instead.
     *
     * @param mixed $value Raw value from a post row (title, caption, alt).
     * @return string Entity-decoded plain text.
     */
    function theme_text($value)
    {
        $text = (string)$value;
        // Normalise the most common character references first so decoding
        // cannot silently fail regardless of the runtime's entity table.
        $text = str_replace(
            ['&apos;', '&#039;', '&#39;', '&quot;', '&#34;', '&amp;'],
            ["'", "'", "'", '"', '"', '&AMP;'],
            $text
        );
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return str_replace('&AMP;', '&', $text);
    }
}

if (!function_exists('theme_escape_title')) {
    /**
     * Escape a post-row text value once for safe HTML output.
     *
     * Decodes pre-existing character references before escaping so values
     * stored as entities (e.g. &apos;) render as their intended characters
     * instead of being double-encoded into visible "&amp;apos;" text.
     *
     * @param mixed $value Raw value from a post row.
     * @return string Single-escaped, browser-safe text.
     */
    function theme_escape_title($value)
    {
        return theme_escape_html(theme_text($value));
    }
}
