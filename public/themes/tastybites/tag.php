<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

$tagSlug = "";

if (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes') {
    if (function_exists('request_path')) {
        $requestPath = request_path();
        if (isset($requestPath->tag) && $requestPath->tag !== '') {
            $tagSlug = $requestPath->tag;
        } elseif (isset($requestPath->param1) && $requestPath->param1 !== '') {
            $tagSlug = $requestPath->param1;
        }
    }
} else {
    $query_param = class_exists('HandleRequest') ? HandleRequest::isQueryStringRequested()['value'] : "";
    $tagSlug = $query_param;
}

$sanitizedTagSlug = !empty($tagSlug) ? trim($tagSlug, " \t\n\r\0\x0B") : "";

$entries = function_exists('posts_by_tag') ? posts_by_tag($sanitizedTagSlug) : [];
$posts = !empty($entries) && isset($entries['postsByTag']) ? $entries['postsByTag'] : [];
$pagination = !empty($entries) && isset($entries['paginationLink']) ? $entries['paginationLink'] : "";
$partial_dir = dirname(__FILE__) . '/partials/';
?>
<div class="container mt-4">
    <div class="row">
        <div class="posts-listing col-lg-8">

            <div class="archive-header">
                <h1><?= !empty($sanitizedTagSlug) ? theme_escape_title($sanitizedTagSlug) : theme_escape_html(t('blog.title')); ?></h1>
                <?php if (!empty($posts)) : ?>
                <p class="archive-description"><?= sprintf(theme_escape_html(t('archive.posts_count')), count($posts)); ?></p>
                <?php endif; ?>
            </div>

            <div class="row">
                <?php
                if (!empty($posts)) :
                    foreach ($posts as $entry) :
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
