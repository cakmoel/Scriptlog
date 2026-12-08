<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

$blogData = function_exists('retrieve_blog_posts') ? retrieve_blog_posts() : [];
$entries = isset($blogData['blogPosts']) ? $blogData['blogPosts'] : [];
$entries_pagination = isset($blogData['paginationLink']) ? $blogData['paginationLink'] : "";
$partial_dir = dirname(__FILE__) . '/partials/';
?>
<div class="container mt-4">
    <div class="row">
        <div class="posts-listing col-lg-8">

            <div class="archive-header">
                <h1><?= theme_escape_html(t('blog.title')); ?></h1>
                <?php if (!empty($entries)) : ?>
                <p class="archive-description"><?= sprintf(theme_escape_html(t('archive.posts_count')), count($entries)); ?></p>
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
            $pagination_html = $entries_pagination;
            $pagination_aria_label = t('pagination.navigation');
            include $partial_dir . 'paginator.php';
            ?>
        </div>

        <?php include dirname(__FILE__) . '/sidebar.php'; ?>
    </div>
</div>
