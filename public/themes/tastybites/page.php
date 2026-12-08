<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

$retrieve_page = function_exists('rewrite_status') && rewrite_status() == 'yes' ? retrieve_page(request_path()->param1, 'yes') : retrieve_page(HandleRequest::isQueryStringRequested()['value'], 'no');

$page_img = isset($retrieve_page['media_filename']) ? theme_escape_html($retrieve_page['media_filename']) : '';
$page_id = isset($retrieve_page['ID']) ? (int)$retrieve_page['ID'] : 0;
$page_title = isset($retrieve_page['post_title']) ? theme_escape_title($retrieve_page['post_title']) : '';
$page_author = '';
$page_created = '';

if (isset($retrieve_page['user_fullname']) && $retrieve_page['user_fullname'] !== '') {
    $page_author = theme_escape_title($retrieve_page['user_fullname']);
} elseif (isset($retrieve_page['user_login'])) {
    $page_author = theme_escape_title($retrieve_page['user_login']);
}

$img_alt = isset($retrieve_page['media_caption']) ? theme_text($retrieve_page['media_caption']) : '';
$page_content = '';
if (isset($retrieve_page['post_content']) && $retrieve_page['post_content'] !== '') {
    $page_content = htmLawed(html_entity_decode($retrieve_page['post_content'], ENT_QUOTES | ENT_SUBSTITUTE, ENT_HTML401), array('safe' => 1));
}

// Content-existence validation is owned by the Dispatcher (validateContentExists).
// When the resolved page is empty we render an empty body WITHOUT setting HTTP
// status codes or terminating the request, so the header/footer pipeline is never
// corrupted. This template never calls http_response_code() or exit().
$has_page = is_array($retrieve_page)
    && isset($retrieve_page['ID'])
    && (int)$retrieve_page['ID'] > 0;

if (!$has_page) {
    echo '<div class="container"><p>Page not found.</p></div>';
    return;
}

if (isset($retrieve_page['post_modified'])) {
    $page_created = theme_escape_html(make_date($retrieve_page['post_modified']));
}

if (isset($retrieve_page['post_date'])) {
    $page_created = theme_escape_html(make_date($retrieve_page['post_date']));
}

?>

<div class="container mt-4">
    <div class="row">
        <div class="post blog-post col-lg-8">
            <div class="container">
                <div class="post-single">
                    <div class="post-thumbnail"><?= !empty($page_img) ? invoke_responsive_image($page_img, 'medium', true, isset($img_alt) ? $img_alt : "", 'img-fluid') : '<svg width="730" height="486" viewBox="0 0 730 486" style="background:#f1faee;width:100%;height:auto;display:block;" aria-hidden="true"><text x="365" y="243" text-anchor="middle" dominant-baseline="central" fill="#a8dadc" font-size="64" font-family="serif">🍽</text></svg>' ?></div>
                    <div class="post-details">
                        <div class="post-meta d-flex justify-content-between">
                            <div class="category">
                                <?= isset($page_id) ? link_topic((int)$page_id) : ""; ?>
                            </div>
                        </div>
                        <h1>
                            <?= isset($page_title) ? $page_title : ""; ?>
                            <a href="<?= theme_page_url($retrieve_page); ?>" title="<?= $page_title; ?>">
                            <i class="fa fa-external-link" aria-hidden="true"></i></a>
                        </h1>
                        <div class="post-footer d-flex align-items-center flex-column flex-sm-row">
                            <a href="#" class="author d-flex align-items-center flex-wrap">
                                <div class="title"><span><i class="fa fa-user-circle" aria-hidden="true"></i> <?= $page_author; ?> </span></div>
                            </a>
                            <div class="d-flex align-items-center flex-wrap">
                                <div class="date"><i class="fa fa-calendar" aria-hidden="true"></i> <?= $page_created; ?> </div>
                            </div>
                        </div>

                        <div class="post-body">
                            <?= $page_content; ?>
                        </div>

                        <div class="post-tags">
                            <?= isset($page_id) ? link_tag($page_id) : ""; ?>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <?php
          include __DIR__ . '/sidebar.php';
        ?>

    </div>
</div>
