<?php

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Shared TastyBites post meta row.
 *
 * Renders the author/date/comment footer used by every listing card. Inputs
 * are expected to be already escaped by prepare_post_card(); only the
 * translation labels are escaped here.
 *
 * Expected variables:
 *  - $meta_author    string  already-escaped author display name
 *  - $meta_date      string  already-escaped formatted date
 *  - $meta_comments  int     approved comment count
 *
 * @category Theme Partial
 * @package  Scriptlog
 * @license  MIT
 * @version  1.0
 */

$meta_author = isset($meta_author) ? (string)$meta_author : '';
$meta_date = isset($meta_date) ? (string)$meta_date : '';
$meta_comments = isset($meta_comments) ? (int)$meta_comments : 0;
?>
<footer class="post-footer d-flex align-items-center">
    <span class="author d-flex align-items-center flex-wrap">
        <span class="title">
            <i class="fa fa-user-circle" aria-hidden="true"></i>
            <span class="sr-only"><?= theme_escape_html(t('nav.author')); ?> </span><?= $meta_author; ?>
        </span>
    </span>
    <span class="date">
        <i class="fa fa-calendar" aria-hidden="true"></i>
        <span class="sr-only"><?= theme_escape_html(t('nav.posted_on')); ?> </span><?= $meta_date; ?>
    </span>
    <span class="comments meta-last">
        <i class="fa fa-comment-o" aria-hidden="true"></i>
        <span class="sr-only"><?= theme_escape_html(t('nav.comments')); ?> </span><?= $meta_comments; ?>
    </span>
</footer>
