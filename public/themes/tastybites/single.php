<?php
defined('SCRIPTLOG') || die('Direct access not permitted');

// === Post Retrieval ===
// SEO-friendly URLs: /post/{id}/{slug} => request_path()->param1
// Query string URLs: ?p={id} => HandleRequest::isQueryStringRequested()['value']
$retrieve_post = (rewrite_status() == 'yes')
    ? retrieve_detail_post(request_path()->param1)
    : retrieve_detail_post(HandleRequest::isQueryStringRequested()['value']);

// Content-existence validation is owned by the Dispatcher (validateContentExists).
// When the resolved post is empty we render an empty body WITHOUT setting HTTP
// status codes or terminating the request, so the header/footer pipeline is never
// corrupted. This template never calls http_response_code() or exit().
$has_post = is_array($retrieve_post)
    && isset($retrieve_post['ID'])
    && (int)$retrieve_post['ID'] > 0;

if (!$has_post) {
    echo '<div class="container"><p>Post not found.</p></div>';
    return;
}

// === Variable Initialization ===
$post_id = isset($retrieve_post['ID']) ? (int)$retrieve_post['ID'] : 0;
$post_img = isset($retrieve_post['media_filename']) ? theme_escape_html($retrieve_post['media_filename']) : '';
$img_alt = isset($retrieve_post['media_caption']) ? theme_text($retrieve_post['media_caption']) : '';
$post_title = isset($retrieve_post['post_title']) ? theme_escape_title($retrieve_post['post_title']) : '';
$post_title_plain = isset($retrieve_post['post_title']) ? theme_text($retrieve_post['post_title']) : '';
$post_slug = isset($retrieve_post['post_slug']) ? theme_escape_html($retrieve_post['post_slug']) : '';
$post_author = '';
$post_created = '';
$post_content = '';
$post_visibility = isset($retrieve_post['post_visibility']) ? $retrieve_post['post_visibility'] : 'public';
$comment_permit = isset($retrieve_post['comment_permit']) ? theme_escape_html($retrieve_post['comment_permit']) : '';
$comment_data = function_exists('total_comment') ? total_comment($post_id) : array('total' => 0);
$total_comment = (!empty($post_id) && isset($comment_data['total'])) ? (int)$comment_data['total'] : 0;

// === Protected Post Logic (use canonical service) ===
$protectedPostService = class_exists('ProtectedPostService')
    ? new ProtectedPostService()
    : null;
$unlockedPosts = isset($_SESSION['unlocked_posts']) && is_array($_SESSION['unlocked_posts']) ? $_SESSION['unlocked_posts'] : array();
$resolved = ($protectedPostService instanceof ProtectedPostService)
    ? $protectedPostService->resolve($retrieve_post, $unlockedPosts)
    : array(
        'id' => $post_id,
        'is_protected' => ($post_visibility === 'protected'),
        'is_unlocked' => false,
        'show_password_form' => ($post_visibility === 'protected'),
        'content' => '',
    );
$post_content = isset($resolved['content']) ? $resolved['content'] : '';
$is_unlocked = isset($resolved['is_unlocked']) ? (bool)$resolved['is_unlocked'] : false;
$show_password_form = isset($resolved['show_password_form'])
    ? (bool)$resolved['show_password_form']
    : ($post_visibility === 'protected' && !$is_unlocked);

// === Author (prefer fullname, fallback to login) ===
if (isset($retrieve_post['user_fullname']) && trim($retrieve_post['user_fullname'], " \t\n\r\0\x0B") !== '') {
    $post_author = theme_escape_title($retrieve_post['user_fullname']);
} elseif (isset($retrieve_post['user_login'])) {
    $post_author = theme_escape_title($retrieve_post['user_login']);
}

// === Date (show published date) ===
if (isset($retrieve_post['post_date'])) {
    $post_created = theme_escape_html(make_date($retrieve_post['post_date']));
}

// === Categories & Tags ===
$categories = retrieves_topic_simple($post_id);
$tags = link_tag($post_id);
?>
<article class="container py-4" role="article">

    <div class="row">

        <div class="post blog-post col-lg-8">

            <div class="post-single">

                <div class="post-thumbnail">
                    <?php if (!empty($post_img)) : ?>
                        <?= invoke_responsive_image($post_img, 'medium', true, !empty($img_alt) ? $img_alt : $post_title_plain, 'img-fluid', true); ?>
                    <?php else : ?>
                        <div class="post-thumbnail-placeholder" role="img" aria-label="<?= $post_title; ?>">
                            <svg width="730" height="400" viewBox="0 0 730 400" style="background:#f1faee;width:100%;height:auto;display:block;" aria-hidden="true">
                                <text x="365" y="200" text-anchor="middle" dominant-baseline="central" fill="#a8dadc" font-size="64" font-family="serif">🍽</text>
                            </svg>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="post-details">

                    <header class="post-header">
                        <div class="post-meta d-flex justify-content-between">
                            <div class="category">
                                <?= !empty($post_id) ? $categories : ''; ?>
                            </div>
                        </div>
                        <h1>
                            <?= $post_title; ?>
                            <?php if (!empty($post_id) && !empty($post_slug)) :
                                $permalink = theme_post_url($retrieve_post);
                                ?>
                            <a href="<?= $permalink; ?>"
                               title="<?= theme_escape_html(sprintf(t('post.permalink'), theme_text($retrieve_post['post_title']))); ?>"
                               aria-label="<?= theme_escape_html(sprintf(t('post.permalink'), theme_text($retrieve_post['post_title']))); ?>"
                               rel="bookmark">
                                <i class="fa fa-link" aria-hidden="true"></i>
                            </a>
                            <?php endif; ?>
                        </h1>
                    </header>

                    <div class="post-footer d-flex align-items-center flex-column flex-sm-row">
                        <div class="author d-flex align-items-center flex-wrap">
                            <div class="title">
                                <span>
                                    <i class="fa fa-user-circle" aria-hidden="true"></i>
                                    <span class="sr-only"><?= theme_escape_html(t('nav.author')); ?>: </span><?= $post_author; ?>
                                </span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center flex-wrap" style="gap:14px;">
                            <div class="date">
                                <i class="fa fa-calendar" style="margin-right:7px;" aria-hidden="true"></i>
                                <span class="sr-only"><?= theme_escape_html(t('nav.posted_on')); ?>: </span><?= $post_created; ?>
                            </div>
                            <div class="comments meta-last">
                                <i class="fa fa-comment-o" style="margin-right:7px;" aria-hidden="true"></i>
                                <span class="sr-only"><?= theme_escape_html(t('nav.comments')); ?>: </span><?= $total_comment; ?>
                            </div>
                        </div>
                    </div>

                    <div class="post-body">
                        <?php if ($show_password_form) : ?>
                        <div class="password-protected-post text-center py-5" id="password-protected-<?= $post_id; ?>">
                            <div class="lock-icon mb-3">
                                <i class="fa fa-lock fa-3x text-muted" aria-hidden="true"></i>
                            </div>
                            <h2 class="h4 mb-3"><?= theme_escape_html(t('visibility.password')); ?></h2>
                            <p class="text-muted mb-4"><?= theme_escape_html(t('protected.post.description')); ?></p>
                            <form method="post" class="password-form-inline d-inline-flex align-items-start gap-2 unlock-post-form" data-post-id="<?= $post_id; ?>" novalidate>
                                <div class="form-group">
                                    <label for="post-password-<?= $post_id; ?>" class="sr-only"><?= theme_escape_html(t('form.password')); ?></label>
                                    <input type="password" id="post-password-<?= $post_id; ?>" class="form-control post-password-input" name="post_password" placeholder="<?= theme_escape_html(t('form.password')); ?>" autocomplete="current-password" required>
                                </div>
                                <button type="submit" class="btn btn-primary unlock-post-btn" aria-label="<?= theme_escape_html(t('button.unlock')); ?>"><?= theme_escape_html(t('button.unlock')); ?></button>
                            </form>
                            <div class="unlock-post-error text-danger mt-2" style="display: none;" role="alert"></div>
                            <div class="unlock-post-loading" style="display: none;" role="status">
                                <i class="fa fa-spinner fa-spin" aria-hidden="true"></i>
                                <span class="sr-only"><?= theme_escape_html(t('status.loading')); ?></span>
                                <?= theme_escape_html(t('status.loading')); ?>
                            </div>
                        </div>
                        <div class="password-protected-content" id="unlocked-content-<?= $post_id; ?>" style="display: none;" aria-live="polite"></div>
                        <?php else : ?>
                            <?= $post_content; ?>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($tags)) : ?>
                    <footer class="post-tags" aria-label="Tags">
                        <?= $tags; ?>
                    </footer>
                    <?php endif; ?>

                    <?php $prev_post_link = previous_post($post_id); ?>
                    <?php $next_post_link = next_post($post_id); ?>
                    <?php if (!empty($prev_post_link) || !empty($next_post_link)) : ?>
                    <nav class="posts-nav d-flex justify-content-between align-items-stretch flex-column flex-md-row" aria-label="Post navigation">
                        <?= $prev_post_link; ?>
                        <?= $next_post_link; ?>
                    </nav>
                    <?php endif; ?>

<?php
if ($comment_permit == 'open') :
    echo render_comments_section($post_id);
    ?>

                    <section class="comment-form-wrap" aria-label="Comment form">
                        <h2><?= theme_escape_html(t('single.comment.leave_reply')); ?></h2>
                        <form method="post" action="<?= theme_escape_html(retrieve_site_url() . DS . basename('comments-post.php')); ?>" id="commentForm" novalidate>

                            <div class="form-group mb-4">
                                <label for="comment"><?= theme_escape_html(t('single.comment.label')); ?> <span class="required-asterisk" aria-hidden="true">*</span></label>
                                <textarea cols="30" rows="6" id="comment" name="comment" class="form-control" placeholder="<?= theme_escape_html(t('single.comment.placeholder')); ?>" maxlength="320" required aria-required="true"></textarea>
                            </div>

                            <div class="row">
                                <div class="form-group mb-4 col-md-6">
                                    <label for="name"><?= theme_escape_html(t('form.name.label')); ?> <span class="required-asterisk" aria-hidden="true">*</span></label>
                                    <input type="text" class="form-control" id="name" name="name" maxlength="90" placeholder="<?= theme_escape_html(t('form.name.placeholder')); ?>" autocomplete="name" required aria-required="true">
                                    <div class="help-block with-errors"></div>
                                </div>

                                <div class="form-group mb-4 col-md-6">
                                    <label for="email"><?= theme_escape_html(t('form.email.label')); ?> <span class="required-asterisk" aria-hidden="true">*</span></label>
                                    <input type="email" class="form-control" id="email" name="email" placeholder="<?= theme_escape_html(t('form.email.placeholder')); ?>" maxlength="180" autocomplete="email" required aria-required="true">
                                    <div class="help-block with-errors"></div>
                                </div>
                            </div>

                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-4">
                                <button type="submit" class="btn btn-primary px-4" aria-label="<?= theme_escape_html(t('single.comment.submit')); ?>">
                                    <i class="fa fa-paper-plane" aria-hidden="true"></i> <?= theme_escape_html(t('single.comment.submit')); ?>
                                </button>
                                <div id="error_message" class="ajax_response text-danger" role="alert" style="display:none;"></div>
                                <div id="success_message" class="ajax_response text-success" role="status" style="display:none;"></div>
                            </div>

                            <input type="hidden" id="csrf" name="csrf" value="<?= theme_escape_html(block_csrf()); ?>">
                            <input type="text" id="website" name="website" value="" style="display:none !important;" tabindex="-1" autocomplete="off" aria-hidden="true">
                            <input type="hidden" id="post_id" name="post_id" value="<?= abs((int)$post_id); ?>">
                            <input type="hidden" id="parent_id" name="parent_id" value="0">

                        </form>
                    </section>
    <?php
endif;
?>

                </div>
            </div>
        </div>

        <?php include __DIR__ . '/sidebar.php'; ?>

    </div>

</article>
