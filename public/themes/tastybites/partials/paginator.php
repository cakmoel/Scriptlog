<?php

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Shared TastyBites pagination wrapper.
 *
 * Paginator::page_links() already emits the complete <ul class="pagination">
 * list, so this partial only supplies the labelled <nav> landmark. It emits
 * nothing when there is no pagination, keeping every listing on one path.
 *
 * Expected variables:
 *  - $pagination_html       string  pre-built pagination list HTML
 *  - $pagination_aria_label string  accessible navigation label
 *
 * @category Theme Partial
 * @package  Scriptlog
 * @license  MIT
 * @version  1.0
 */

$pagination_html = isset($pagination_html) ? (string)$pagination_html : '';
$pagination_aria_label = isset($pagination_aria_label) ? (string)$pagination_aria_label : '';

if ($pagination_html !== '') :
    ?>
<nav aria-label="<?= theme_escape_html($pagination_aria_label); ?>">
    <?= $pagination_html; ?>
</nav>
<?php endif; ?>
