<?php
defined('SCRIPTLOG') || die('Direct access not permitted');
require dirname(__FILE__) . '/functions.php';

$theme_search_i18n = array(
    'count' => t('search.widget.count'),
    'no_results' => t('search.widget.no_results'),
    'view_all' => t('search.widget.view_all'),
    'loading' => t('search.widget.loading'),
    'error' => t('search.widget.error'),
    'rate_limited' => t('search.rate_limited'),
    'type_post' => t('search.type.post'),
    'type_page' => t('search.type.page'),
);
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!DOCTYPE html>
<html lang="<?= theme_escape_html(get_locale()); ?>" dir="<?= theme_escape_html(get_html_dir()); ?>">
<head>
<meta charset="utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<?= function_exists('theme_meta') ? theme_meta()['site_meta_tags'] . PHP_EOL : ""; ?>
<?php if (function_exists('app_url')) : ?>
<link rel="alternate" type="application/rss+xml" title="<?= theme_escape_html(function_exists('app_sitename') ? app_sitename() : ''); ?> RSS Feed" href="<?= theme_escape_html(app_url()); ?>/rss.php">
<link rel="alternate" type="application/atom+xml" title="<?= theme_escape_html(function_exists('app_sitename') ? app_sitename() : ''); ?> Atom Feed" href="<?= theme_escape_html(app_url()); ?>/atom.php">
<?php endif; ?>
<?php if (function_exists('theme_dir')) : ?>
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/fonts.min.css?v=cd9ce93b2746" integrity="sha384-BP1z59BdbZnd4ND5cT76j7pIb2SneOwB+tHlHAZ/RZ60mdn9cQjpoIAsbXbyXs/9" crossorigin="anonymous">
<?php endif; ?>
<style>
/* Critical CSS — keep the first paint fast and the keyboard path visible. */
html body{overflow-x:hidden;font-family:"Poppins",sans-serif}
h1,h2,h3,h4,h5,h6{font-family:"Playfair Display",serif;font-weight:700}
*:focus-visible{outline:3px solid var(--primary-color, #e63946);outline-offset:2px}
.skip-link{position:absolute;top:-48px;left:0;z-index:100000;padding:8px 16px;background:var(--primary-color, #e63946);color:#fff;text-decoration:none;transition:top .2s ease}
.skip-link:focus{top:0;outline:3px solid #1d3557;outline-offset:2px}
</style>

<?php
if (function_exists('theme_dir')) :
    ?>
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/cookie-consent.min.css?v=0cc661bf8f9d" integrity="sha384-TO62fT/VMCr+7sktbR3izHPFycbEVrNvxrNB78ZLh5fkYm/yCLuAQOt9iwJEIoFZ" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/vendor/bootstrap/css/bootstrap.min.css?v=5256af2341b5" integrity="sha384-Oq7xDXb7j0ZfSRSnACBVv7zaO45LpKBoQr0kTJbxk6qMg0zQIo5obIA0lHyFfYLt" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/vendor/font-awesome/css/font-awesome.min.css?v=5ae98d1150f4" integrity="sha384-wvfXpqpZZVQGK6TAh5PVlGOfQNHSoD2xbE+QkPxCAFlNEevoEH3Sl0sibVcOQVnN" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/vendor/@fancyapps/fancybox/jquery.fancybox.min.css?v=9400e0fd354c" integrity="sha384-/dUIqcuZmn0/Nt1CGyvylCjqPYa/w0/SdIVpbqBxsxYmfwd7PXM9Gt7PsRKRj9Xy" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/comment.min.css?v=5106a7a25c42" integrity="sha384-qq9bnXoyBB4IsBWw08+n5BVNEBZtu+eQLQFd6h2HngnN18JcJddHan5oM1Iy9fJK" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/custom.min.css?v=97f072417c92" integrity="sha384-cBQwpcj+TtYWdqsagtOMsUNOM++rI+LCKQ1IqoN+b3AssPTYiU4anq4gayZ7U1P2" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/privacy.min.css?v=57ea31c1d46a" integrity="sha384-EAclNGi0WBWm2lo+B1puTD9C1eALc6TnaVjAGjHWbVy2eBsFjkGebzLf6zrzWj23" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/not-found.min.css?v=2fa81f235222" integrity="sha384-JPaoEK2fBp+uA/Wgxb/Yuj5YuYkAK49IPnJNh8uBhWTN+zc7pS9PVvfoRs3deKRh" crossorigin="anonymous">
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/style.min.css?v=d81f85e17973" integrity="sha384-VGTfpmCd+KgVA2/ThiLa4HzjMUO7i9wGKZsyegtwK1AvrJhv3LmNi/PPicoG+VFi" crossorigin="anonymous">
    <?php if (is_rtl() && file_exists(__DIR__ . '/assets/css/rtl.min.css')) : ?>
<link rel="stylesheet" href="<?= theme_dir(); ?>assets/css/rtl.min.css?v=ade9ba2b46e8" integrity="sha384-RKRUMeswG8rAcHwRLgAHe1oRXHN7uVLVpo4N8ax4JPzZLqbbeHkFiBF0BamNfItx" crossorigin="anonymous">
    <?php endif; ?>
<link rel="shortcut icon" href="<?= theme_dir(); ?>assets/img/favicon.ico">
    <?php
endif;
?>

<script nonce="<?= defined('CSP_NONCE') ? theme_escape_html(CSP_NONCE) : ''; ?>">
var scriptlog_vars = {
    api_url: <?= json_encode((string)app_url() . '/api/v1', $json_flags); ?>,
    site_url: <?= json_encode((string)app_url(), $json_flags); ?>,
    search_url: <?= json_encode(function_exists('theme_search_url') ? theme_search_url() : (string)app_url(), $json_flags); ?>,
    theme_dir: <?= json_encode(theme_dir(), $json_flags); ?>,
    search: <?= json_encode($theme_search_i18n, $json_flags); ?>
};
</script>
<?= function_exists('theme_meta') ? theme_meta()['site_schema'] . PHP_EOL : ""; ?>
</head>
<body>
<a class="skip-link" href="#main-content"><?= theme_escape_html(t('skip_to_content')); ?></a>

<!-- Navigation -->
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm" role="navigation" aria-label="<?= theme_escape_html(t('nav.menu')); ?>">
    <div class="container">
        <a class="navbar-brand font-weight-bold" href="<?= theme_escape_html(app_url()); ?>" style="color: var(--primary-color); font-size: 1.8rem;">
            <?= theme_escape_title(function_exists('app_sitename') ? app_sitename() : 'TastyBites'); ?>
        </a>
        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarNav" aria-label="<?= theme_escape_html(t('nav.menu')); ?>">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ml-auto">
                <?php
                $menus = theme_navigation('public');
                echo front_navigation(0, $menus);
                ?>

                <!-- Language Switcher -->
                <?php
                $locales = available_locales();
                $current = get_locale();
                $request_uri = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/';
                $permalinksEnabled = function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes';
                $currentLanguage = get_language_name($current, false);
                ?>
                <li class="dropdown language-switcher">
                    <button type="button"
                            class="btn-language dropdown-toggle"
                            id="languageMenu"
                            data-toggle="dropdown"
                            aria-haspopup="true"
                            aria-expanded="false"
                            aria-label="<?= theme_escape_html('Select language - Current: ' . $currentLanguage); ?>">
                        <i class="fa fa-globe" aria-hidden="true"></i>
                        <span class="lang-text"><?= theme_escape_html(get_language_name($current, true)); ?></span>
                        <span class="lang-code"><?= theme_escape_html(strtoupper($current)); ?></span>
                    </button>
                    <ul class="dropdown-menu" role="menu" aria-labelledby="languageMenu">
                        <?php foreach ($locales as $locale) :
                            $is_active = ($locale === $current);
                            $lang_url = $permalinksEnabled
                                ? locale_url($request_uri, $locale)
                                : '?switch-lang=' . urlencode($locale) . '&redirect=' . urlencode($request_uri);
                            $native_name = get_language_name($locale, true);
                            $english_name = get_language_name($locale, false);
                            ?>
                            <li>
                                <a href="<?= theme_escape_html($lang_url); ?>"
                                   class="dropdown-item <?= $is_active ? 'active' : ''; ?>"
                                   role="menuitem"
                                   aria-current="<?= $is_active ? 'page' : 'false'; ?>"
                                   aria-label="<?= theme_escape_html($english_name); ?>">
                                    <span class="lang-flag" aria-hidden="true">
                                        <?php if ($is_active) : ?>
                                            <i class="fa fa-check text-success" aria-hidden="true"></i>
                                        <?php else : ?>
                                            <i class="fa fa-circle-o text-muted" aria-hidden="true"></i>
                                        <?php endif; ?>
                                    </span>
                                    <span class="lang-info">
                                        <span class="lang-native"><?= theme_escape_html($native_name); ?></span>
                                        <span class="lang-english"><?= theme_escape_html($english_name); ?></span>
                                    </span>
                                    <span class="lang-code-badge"><?= theme_escape_html(strtoupper($locale)); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
<main id="main-content" role="main">
