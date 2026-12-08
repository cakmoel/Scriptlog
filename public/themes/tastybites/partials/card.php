<?php

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Shared TastyBites post card partial.
 *
 * Renders one post card from an already-escaped PostViewModel prepared by
 * prepare_post_card(). Listing templates use the default "listing" variant;
 * the homepage latest-posts grid uses the "home" variant so the existing
 * TastyBites visual design is preserved without duplicating markup.
 *
 * Expected variables:
 *  - $post          Scriptlog\Core\Theme\PostViewModel prepared card data
 *  - $card_class    string  listing column classes (default "col-xl-6")
 *  - $card_variant  string  "listing" (default) or "home"
 *
 * @category Theme Partial
 * @package  Scriptlog
 * @license  MIT
 * @version  1.0
 */

$card_post = isset($post) && $post instanceof \Scriptlog\Core\Theme\PostViewModel
    ? $post
    : \Scriptlog\Core\Theme\PostViewModel::fromPrepared(array());

$card_variant = isset($card_variant) ? (string)$card_variant : 'listing';
$card_class = isset($card_class) ? (string)$card_class : 'col-xl-6';

$card_id = (int)($card_post->id() ?? 0);
$card_title = $card_post->title() ?? '';
$card_url = $card_post->url() !== '' ? $card_post->url() : '#';
$card_content = $card_post->content() ?? '';
$card_image = $card_post->media() ?? '';
$card_image_caption = $card_post->mediaCaption() ?? $card_title;
$card_date = $card_post->date() ?? '';
$card_author = $card_post->author() ?? '';
$card_comments = (int)($card_post->comments() ?? 0);
$card_topics = $card_post->topics() ?? '';

$card_placeholder = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="640" height="450" viewBox="0 0 640 450"><rect fill="#f1faee" width="640" height="450"/><text fill="#e63946" font-family="Playfair Display, serif" font-size="28" font-weight="700" text-anchor="middle" x="320" y="225">TastyBites</text></svg>');
?>

<?php if ($card_variant === 'home') : ?>
<div class="card">
    <?php if (!empty($card_image)) : ?>
        <a href="<?= $card_url; ?>">
            <?= invoke_responsive_image($card_image, 'medium', true, theme_text($card_image_caption), 'card-img-top', false, 'auto', 'lazy'); ?>
        </a>
    <?php else : ?>
        <img src="<?= $card_placeholder; ?>" class="card-img-top" alt="<?= $card_title; ?>">
    <?php endif; ?>
    <div class="card-body">
        <div class="post-meta">
            <span class="category-badge"><?= $card_topics !== '' ? $card_topics : theme_escape_html(t('category.uncategorized')); ?></span>
            <span class="ml-2"><?= $card_date; ?> <?= theme_escape_html(t('nav.author')); ?> <?= $card_author; ?></span>
        </div>
        <h5 class="card-title">
            <a href="<?= $card_url; ?>"><?= $card_title; ?></a>
        </h5>
        <p class="card-text"><?= $card_content; ?></p>
        <a href="<?= $card_url; ?>" class="btn btn-outline-primary" aria-label="<?= theme_escape_html(sprintf(t('search.read_more_aria'), theme_text($card_title))); ?>"><?= theme_escape_html(t('nav.read_more')); ?></a>
    </div>
</div>
<?php else : ?>
<div class="post <?= theme_escape_html($card_class); ?>">
    <div class="post-thumbnail">
        <a href="<?= $card_url; ?>" tabindex="-1" aria-hidden="true">
            <?php if (!empty($card_image)) : ?>
                <?= invoke_responsive_image($card_image, 'thumbnail', true, theme_text($card_image_caption), 'img-fluid', false, 'auto', 'lazy'); ?>
            <?php else : ?>
                <img src="<?= $card_placeholder; ?>" alt="" width="640" height="450" class="img-fluid" loading="lazy" decoding="async">
            <?php endif; ?>
        </a>
    </div>
    <div class="post-details">
        <div class="post-meta d-flex justify-content-between">
            <div class="date meta-last"><?= $card_date; ?></div>
            <div class="category"><?= $card_topics; ?></div>
        </div>
        <a href="<?= $card_url; ?>" title="<?= $card_title; ?>">
            <h3 class="h4"><?= $card_title; ?></h3>
        </a>
        <p class="text-muted"><?= $card_content; ?></p>
        <?php
        $meta_author = $card_author;
        $meta_date = $card_date;
        $meta_comments = $card_comments;
        include __DIR__ . '/meta.php';
        ?>
    </div>
</div>
<?php endif; ?>
