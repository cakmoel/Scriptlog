<?php

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * paragraph_l2br()
 *
 * handle text on paragraph as a post content
 * Example: paragraph_l2br(htmlspecialchars(paragraph_trim($post_content)))
 *
 * @category Function
 * @param string $content
 *
 */

function paragraph_l2br($content)
{
    if (version_compare(phpversion(), '7.4', '<=')) {
        return str_replace(paragraph_newline_checker(), '<br>', $content);
    }

    return nl2br($content, false);
}

/**
 * paragraph_trim()
 *
 * Build a short plain-text excerpt from post content.
 *
 * The text is entity-decoded and stripped of markup, then cut to $limit
 * characters at a word boundary. Because the excerpt is tag-free at that
 * point, HTMLPurifier only runs when a literal "<" survives (for example
 * "5 < 10" or a malformed fragment). This keeps the purifier off the full
 * post body on every excerpt, which is the common case in listings and
 * search results. Callers must still escape the returned text for output
 * (for example with safe_html()).
 *
 * @category Function
 * @param string  $content Raw post content
 * @param integer $limit   Maximum excerpt length in characters
 * @param string  $schr    Line separator used to find the cut point
 * @param integer $scnt    Number of line separators to allow before cutting
 * @return string Plain-text excerpt, with an ellipsis when it was cut
 *
 */
function paragraph_trim($content, $limit = 200, $schr = PHP_EOL, $scnt = 2)
{

    $post = 0;
    $entry = null;
    $trimmed = false;

    for ($i = 1; $i <= $scnt; $i++) {
        if ($tmp = strpos($content, $schr, $post + 1)) {
            $post = $tmp;
            $trimmed = true;
        } else {
            $post = strlen($content) - 1;
            $trimmed = false;
            break;
        }
    }

    $entry = html_entity_decode($content, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401);
    $entry = strip_tags($entry);
    $content = substr($entry, 0, $post);

    if (strlen($content) >= $limit) {
        $content = substr($entry, 0, $limit);
        $content = substr($entry, 0, strrpos($content, " "));
        $trimmed = true;
    }

    // Purify the short excerpt, not the whole post body. strip_tags() has
    // already removed markup, so only text that still contains "<" can
    // carry a tag-like fragment into the output.
    if (strpos($content, '<') !== false) {
        $content = purify_dirty_html($content);
    }

    if ($trimmed) {
        $content .= "...";
    }

    return is_string($content) ? $content : '';
}

/**
 * paragraph_newline_checker
 *
 */
function paragraph_newline_checker()
{

    if (defined('PHP_EOL')) {
        return PHP_EOL;
    } else {
        if (isset($_SERVER["HTTP_USER_AGENT"]) && strstr(strtolower($_SERVER["HTTP_USER_AGENT"]), 'win')) {
            $new_line = "\r\n";
        } elseif (isset($_SERVER["HTTP_USER_AGENT"]) && strstr(strtolower($_SERVER["HTTP_USER_AGENT"]), 'mac')) {
            $new_line = "\r";
        } else {
            $new_line = "\n";
        }

        return $new_line;
    }
}
