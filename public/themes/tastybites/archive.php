<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

$grab_month = "";
$grab_year = "";

if (function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes') {
    if (function_exists('request_path')) {
        $requestPath = request_path();
        if (isset($requestPath->param1) && isset($requestPath->param2)) {
            $grab_month = $requestPath->param1;
            $grab_year = $requestPath->param2;
        }
    }
} else {
    $query_param = class_exists('HandleRequest') ? HandleRequest::isQueryStringRequested()['value'] : "";

    if (!empty($query_param)) {
        $archive_requested = preg_split("//", $query_param, -1, PREG_SPLIT_NO_EMPTY);

        $yearPart = "";
        for ($i = 0; $i < 4; $i++) {
            if (isset($archive_requested[$i])) {
                $yearPart .= $archive_requested[$i];
            }
        }
        $grab_year = $yearPart;

        $monthPart = "";
        for ($i = 4; $i < 6; $i++) {
            if (isset($archive_requested[$i])) {
                $monthPart .= $archive_requested[$i];
            }
        }
        $grab_month = str_pad($monthPart, 2, '0', STR_PAD_LEFT);
    }
}

$values = ['month_archive' => $grab_month, 'year_archive' => $grab_year];

$archives = function_exists('posts_by_archive') ? posts_by_archive($values) : [];
$entries = !empty($archives) && isset($archives['archivesPublished']) ? $archives['archivesPublished'] : [];
$pagination = !empty($archives) && isset($archives['paginationLink']) ? $archives['paginationLink'] : "";

$month_name = '';
if (!empty($grab_month)) {
    $monthObj = class_exists('DateTime') ? DateTime::createFromFormat('!m', $grab_month) : false;
    $month_name = $monthObj instanceof DateTime ? $monthObj->format('F') : $grab_month;
}

$archive_title = '';
if (!empty($month_name) && !empty($grab_year)) {
    $archive_title = t('archive.title', ['month' => $month_name, 'year' => $grab_year]);
}
$partial_dir = dirname(__FILE__) . '/partials/';
?>
<div class="container mt-4">
    <div class="row">
        <div class="posts-listing col-lg-8">

            <?php if (!empty($archive_title)) : ?>
            <div class="archive-header">
                <h1><?= theme_escape_title($archive_title); ?></h1>
                <?php if (!empty($entries)) : ?>
                <p class="archive-description"><?= sprintf(theme_escape_html(t('archive.posts_count')), count($entries)); ?></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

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
                        <i class="fa fa-calendar-o fa-3x text-muted mb-3" aria-hidden="true"></i>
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
