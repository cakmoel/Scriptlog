<?php

declare(strict_types=1);

/**
 * TastybitesViewModelTest
 *
 * Unit tests for the TastyBites shared UI/UX pipeline introduced by the theme
 * coherence fix: URL helpers, prepare_post_card(), prepare_sidebar(), and the
 * card/meta/paginator partials.
 *
 * All cases run isolated PHP subprocesses with small stubs so no database or
 * full application bootstrap is required. This matches the isolation pattern
 * already used by TastybitesFunctionsTest and ThemeSearchUrlTest.
 *
 * @category UnitTests
 * @package  Scriptlog
 * @version  1.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Exercise the TastyBites card/sidebar ViewModel and partial rendering path.
 */
final class TastybitesViewModelTest extends TestCase
{
    /**
     * Absolute path to the TastyBites function aggregator.
     */
    private const THEME_FUNCTIONS = __DIR__ . '/../../public/themes/tastybites/functions.php';

    /**
     * Absolute path to the TastyBites theme directory.
     */
    private const THEME_DIR = __DIR__ . '/../../public/themes/tastybites';

    /**
     * Run a PHP snippet in a fresh subprocess and return its output.
     *
     * @param string $snippet PHP source, including its own opening tag.
     * @return string Raw subprocess output.
     */
    private function runSnippet(string $snippet): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'tb_vm_') . '.php';
        file_put_contents($tmpFile, $snippet);

        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');
        @unlink($tmpFile);

        $this->assertIsString($output, 'PHP subprocess produced no output');

        return trim((string)$output);
    }

    /**
     * Decode a JSON snippet result and fail loudly when decoding fails.
     *
     * @param string $output Raw subprocess output.
     * @return array<string, mixed> Decoded result.
     */
    private function decodeResult(string $output): array
    {
        $result = json_decode($output, true);
        $this->assertIsArray($result, 'Subprocess output must be valid JSON; got: ' . $output);

        return $result;
    }

    /**
     * URL helpers must build permalink URLs from prepared rows without a
     * per-item database lookup.
     */
    public function testUrlHelpersUsePermalinkRoutes(): void
    {
        $functions = realpath(self::THEME_FUNCTIONS);
        $snippet = <<<'PHP'
<?php
define('SCRIPTLOG', 'test');
define('DS', DIRECTORY_SEPARATOR);
function app_url() { return 'https://example.test'; }
function is_permalink_enabled() { return 'yes'; }
require_once %s;

echo json_encode([
    'post' => theme_post_url(['ID' => 7, 'post_slug' => 'my-post']),
    'page' => theme_page_url(['ID' => 3, 'post_slug' => 'about-us']),
    'topic' => theme_topic_url(['ID' => 2, 'topic_slug' => 'desserts']),
    'tag' => theme_tag_url('fish & chips'),
    'archive' => theme_archive_url('03', '2024'),
    'month' => theme_month_name('03'),
    'search' => theme_search_url(),
], JSON_UNESCAPED_SLASHES);
PHP;

        $result = $this->decodeResult($this->runSnippet(sprintf($snippet, var_export($functions, true))));

        $this->assertSame('https://example.test/post/7/my-post', $result['post']);
        $this->assertSame('https://example.test/page/about-us', $result['page']);
        $this->assertSame('https://example.test/category/desserts', $result['topic']);
        $this->assertSame('https://example.test/tag/fish%20%26%20chips', $result['tag']);
        $this->assertSame('https://example.test/archive/03/2024', $result['archive']);
        $this->assertSame('March', $result['month']);
        $this->assertSame('https://example.test/search', $result['search']);
    }

    /**
     * URL helpers must fall back to query-string routes with permalinks off.
     */
    public function testUrlHelpersUseQueryStringRoutes(): void
    {
        $functions = realpath(self::THEME_FUNCTIONS);
        $snippet = <<<'PHP'
<?php
define('SCRIPTLOG', 'test');
define('DS', DIRECTORY_SEPARATOR);
function app_url() { return 'https://example.test'; }
function is_permalink_enabled() { return 'no'; }
require_once %s;

echo json_encode([
    'post' => theme_post_url(['ID' => 7, 'post_slug' => 'my-post']),
    'page' => theme_page_url(['ID' => 3, 'post_slug' => 'about-us']),
    'topic' => theme_topic_url(['ID' => 2, 'topic_slug' => 'desserts']),
    'tag' => theme_tag_url('fish & chips'),
    'archive' => theme_archive_url('03', '2024'),
    'search' => theme_search_url(),
], JSON_UNESCAPED_SLASHES);
PHP;

        $result = $this->decodeResult($this->runSnippet(sprintf($snippet, var_export($functions, true))));

        $this->assertSame('https://example.test/?p=7', $result['post']);
        $this->assertSame('https://example.test/?pg=3', $result['page']);
        $this->assertSame('https://example.test/?cat=2', $result['topic']);
        $this->assertSame('https://example.test/?tag=fish%20%26%20chips', $result['tag']);
        $this->assertSame('https://example.test/?m=202403', $result['archive']);
        $this->assertSame('https://example.test/', $result['search']);
    }

    /**
     * prepare_post_card() must normalize and escape every card field once.
     */
    public function testPreparePostCardNormalizesPreparedFields(): void
    {
        $functions = realpath(self::THEME_FUNCTIONS);
        $snippet = <<<'PHP'
<?php
define('SCRIPTLOG', 'test');
define('DS', DIRECTORY_SEPARATOR);
function app_url() { return 'https://example.test'; }
function is_permalink_enabled() { return 'yes'; }
function paragraph_trim($content) { return $content; }
function safe_html($content) { return htmlspecialchars((string)$content, ENT_QUOTES, 'UTF-8'); }
function paragraph_l2br($content) { return nl2br((string)$content); }
require_once %s;

$card = prepare_post_card([
    'ID' => 5,
    'post_title' => 'Hello <World>',
    'post_content' => 'A & B',
    'media_filename' => '',
    'media_caption' => '',
    'created_at' => '2024-03-01 10:00:00',
    'modified_at' => '2024-03-02 10:00:00',
    'user_login' => 'chef',
    'user_fullname' => 'Chef & Owner',
    'total_comments' => 3,
    'topics_data' => '',
    'url' => '/post/5/hello?a=1&b=2',
]);

echo json_encode([
    'id' => $card->id(),
    'title' => $card->title(),
    'url' => $card->url(),
    'content' => $card->content(),
    'media_caption' => $card->mediaCaption(),
    'date' => $card->date(),
    'author' => $card->author(),
    'comments' => $card->comments(),
    'topics' => $card->topics(),
], JSON_UNESCAPED_SLASHES);
PHP;

        $result = $this->decodeResult($this->runSnippet(sprintf($snippet, var_export($functions, true))));

        $this->assertSame('5', $result['id']);
        $this->assertSame('Hello &lt;World&gt;', $result['title']);
        $this->assertSame('/post/5/hello?a=1&amp;b=2', $result['url']);
        $this->assertSame('A &amp; B', $result['content']);
        $this->assertSame('Hello &lt;World&gt;', $result['media_caption']);
        $this->assertSame('March 2, 2024', $result['date']);
        $this->assertSame('Chef &amp; Owner', $result['author']);
        $this->assertSame('3', $result['comments']);
        $this->assertSame('', $result['topics']);
    }

    /**
     * Shared card/meta/paginator partials must render prepared values without
     * re-escaping them or nesting another list inside Paginate links.
     */
    public function testSharedPartialsRenderPreparedOutput(): void
    {
        $functions = realpath(self::THEME_FUNCTIONS);
        $themeDir = realpath(self::THEME_DIR);
        $snippet = <<<'PHP'
<?php
define('SCRIPTLOG', 'test');
define('DS', DIRECTORY_SEPARATOR);
function t($key, $params = []) { return $key; }
require_once %s;

$post = \Scriptlog\Core\Theme\PostViewModel::fromPrepared([
    'id' => '5',
    'title' => 'Hello &lt;World&gt;',
    'url' => 'https://example.test/post/5/hello?a=1&amp;b=2',
    'content' => 'Excerpt &amp; more',
    'media' => '',
    'media_caption' => 'Hello &lt;World&gt;',
    'date' => 'March 02, 2024',
    'author' => 'Chef &amp; Owner',
    'comments' => '3',
    'topics' => '<a href="#">Desserts</a>',
]);

$card_variant = 'home';
ob_start();
include %s . '/partials/card.php';
$home = ob_get_clean();

$card_variant = 'listing';
$card_class = 'col-xl-6';
ob_start();
include %s . '/partials/card.php';
$listing = ob_get_clean();

$pagination_html = '<ul class="pagination"><li class="page-item">1</li></ul>';
$pagination_aria_label = 'Pages & >';
ob_start();
include %s . '/partials/paginator.php';
$pagination = ob_get_clean();

echo json_encode([
    'home' => $home,
    'listing' => $listing,
    'pagination' => $pagination,
], JSON_UNESCAPED_SLASHES);
PHP;

        $snippet = sprintf(
            $snippet,
            var_export($functions, true),
            var_export($themeDir, true),
            var_export($themeDir, true),
            var_export($themeDir, true)
        );
        $result = $this->decodeResult($this->runSnippet($snippet));

        $this->assertStringContainsString('class="card"', $result['home']);
        $this->assertStringContainsString('Hello &lt;World&gt;', $result['home']);
        $this->assertStringContainsString('https://example.test/post/5/hello?a=1&amp;b=2', $result['home']);
        $this->assertStringContainsString('nav.read_more', $result['home']);

        $this->assertStringContainsString('class="post col-xl-6"', $result['listing']);
        $this->assertStringContainsString('post-footer', $result['listing']);
        $this->assertMatchesRegularExpression('/>\s*3\s*</', $result['listing']);

        $this->assertStringContainsString('<nav aria-label="Pages &amp; &gt;">', $result['pagination']);
        $this->assertSame(1, substr_count($result['pagination'], '<nav'));
        $this->assertSame(1, substr_count($result['pagination'], '<ul'));
    }

    /**
     * prepare_sidebar() must reuse one ViewModel pipeline for all widgets.
     */
    public function testPrepareSidebarUsesViewModelPipeline(): void
    {
        $functions = realpath(self::THEME_FUNCTIONS);
        $snippet = <<<'PHP'
<?php
define('SCRIPTLOG', 'test');
define('DS', DIRECTORY_SEPARATOR);
function app_url() { return 'https://example.test'; }
function is_permalink_enabled() { return 'yes'; }
function latest_posts($limit, $position = null) {
    return ['sidebarPosts' => [[
        'ID' => 9,
        'post_title' => 'Fish & Chips',
        'user_login' => 'chef',
        'total_comments' => 2,
    ]]];
}
function sidebar_topics() {
    return [[
        'ID' => 3,
        'topic_title' => 'Desserts & Cakes',
        'topic_slug' => 'desserts',
        'total_posts' => 4,
    ]];
}
function retrieve_archives() {
    return [[
        'month_archive' => '03',
        'year_archive' => '2024',
        'total_archive' => 5,
    ]];
}
class FakeFrontServiceForTastybitesTest {
    public function getTagLists() { return ['fish & chips']; }
}
function front_service() { return new FakeFrontServiceForTastybitesTest(); }
require_once %s;

$sidebar = prepare_sidebar();
$latest = $sidebar->latestPosts();
$categories = $sidebar->categories();
$archives = $sidebar->archives();
$tags = $sidebar->tags();

echo json_encode([
    'search_action' => $sidebar->searchAction(),
    'latest_title' => $latest[0]->title(),
    'latest_url' => $latest[0]->url(),
    'latest_comments' => $latest[0]->comments(),
    'category_title' => $categories[0]['title'],
    'category_url' => $categories[0]['url'],
    'archive_label' => $archives[0]['label'],
    'archive_url' => $archives[0]['url'],
    'tag_label' => $tags[0]['label'],
    'tag_url' => $tags[0]['url'],
], JSON_UNESCAPED_SLASHES);
PHP;

        $result = $this->decodeResult($this->runSnippet(sprintf($snippet, var_export($functions, true))));

        $this->assertSame('https://example.test/search', $result['search_action']);
        $this->assertSame('Fish &amp; Chips', $result['latest_title']);
        $this->assertSame('https://example.test/post/9', $result['latest_url']);
        $this->assertSame('2', $result['latest_comments']);
        $this->assertSame('Desserts &amp; Cakes', $result['category_title']);
        $this->assertSame('https://example.test/category/desserts', $result['category_url']);
        $this->assertSame('March 2024', $result['archive_label']);
        $this->assertSame('https://example.test/archive/03/2024', $result['archive_url']);
        $this->assertSame('fish &amp; chips', $result['tag_label']);
        $this->assertSame('https://example.test/tag/fish%20%26%20chips', $result['tag_url']);
    }

    /**
     * format_topics() must use theme_topic_url() instead of per-topic permalink lookups.
     */
    public function testFormatTopicsUsesPreparedTopicUrls(): void
    {
        $functions = realpath(self::THEME_FUNCTIONS);
        $snippet = <<<'PHP'
<?php
define('SCRIPTLOG', 'test');
define('DS', DIRECTORY_SEPARATOR);
function app_url() { return 'https://example.test'; }
function is_permalink_enabled() { return 'yes'; }
require_once %s;
echo format_topics('2:Desserts:desserts|3:Fish & Chips:fish-chips');
PHP;

        $html = $this->runSnippet(sprintf($snippet, var_export($functions, true)));

        $this->assertStringContainsString("href='https://example.test/category/desserts'", $html);
        $this->assertStringContainsString("href='https://example.test/category/fish-chips'", $html);
        $this->assertStringContainsString('Fish &amp; Chips', $html);
    }

    /**
     * The shared card must localize the author label instead of hardcoding English.
     */
    public function testCardPartialUsesTranslatedAuthorLabel(): void
    {
        $source = (string)file_get_contents(self::THEME_DIR . '/partials/card.php');

        $this->assertStringContainsString("t('nav.author')", $source);
        $this->assertStringNotContainsString('> by <', $source);
    }
}
