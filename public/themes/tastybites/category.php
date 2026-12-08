<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

$topicProvider = class_exists('TopicModel') ? new TopicModel() : null;
$topic = null;
$topicId = 0;
$topicName = '';

if ($topicProvider instanceof TopicModel) {
    if (function_exists('rewrite_status') && rewrite_status() == 'yes' && function_exists('request_path') && request_path()->param1 !== '') {
        $slug = request_path()->param1;
        $sanitizedSlug = class_exists('Sanitize') ? Sanitize::severeSanitizer($slug) : "";

        $topic = method_exists($topicProvider, 'getTopicBySlug') ? $topicProvider->getTopicBySlug($sanitizedSlug) : null;
    } else {
        $query_param = class_exists('HandleRequest') ? HandleRequest::isQueryStringRequested()['value'] : "";
        $sanitizedQueryParameter = class_exists('Sanitize') ? Sanitize::severeSanitizer($query_param) : "";

        $topic = $topicProvider->getTopicById($sanitizedQueryParameter);
    }

    if (!empty($topic) && is_array($topic)) {
        $topicId = isset($topic['ID']) ? (int)$topic['ID'] : 0;
        $topicName = isset($topic['topic_title']) ? theme_escape_title($topic['topic_title']) : "";
    }
}

$categoryData = function_exists('posts_by_category') ? posts_by_category($topicId) : [];
$entries = !empty($categoryData) && isset($categoryData['entries']) ? $categoryData['entries'] : [];
$pagination = !empty($categoryData) && isset($categoryData['pagination']) ? $categoryData['pagination'] : "";
$partial_dir = dirname(__FILE__) . '/partials/';
?>
<div class="container mt-4">
    <div class="row">
        <div class="posts-listing col-lg-8">

            <div class="archive-header">
                <h1><?= !empty($topicName) ? sprintf(theme_escape_html(t('category.title')), $topicName) : theme_escape_html(t('category.uncategorized')); ?></h1>
                <?php if (!empty($entries)) : ?>
                <p class="archive-description"><?= sprintf(theme_escape_html(t('category.posts_count')), count($entries)); ?></p>
                <?php endif; ?>
            </div>

            <div class="row">
                <?php
                if (!empty($entries)) :
                    foreach ($entries as $entry) :
                        $post = function_exists('prepare_post_card')
                            ? prepare_post_card($entry)
                            : \Scriptlog\Core\Theme\PostViewModel::fromPrepared(array());
                        $card_class = 'col-xl-6';
                        $card_variant = 'listing';
                        include $partial_dir . 'card.php';
                    endforeach;
                else :
                    ?>
                <div class="col-12">
                    <div class="widget text-center py-5">
                        <i class="fa fa-folder-open-o fa-3x text-muted mb-3" aria-hidden="true"></i>
                        <p class="text-muted"><?= theme_escape_html(t('archive.empty')); ?></p>
                    </div>
                </div>
                    <?php
                endif;
                ?>
            </div>

            <?php
            $pagination_html = $pagination;
            $pagination_aria_label = t('pagination.navigation');
            include $partial_dir . 'paginator.php';
            ?>
        </div>

        <?php include dirname(__FILE__) . '/sidebar.php'; ?>
    </div>
</div>
