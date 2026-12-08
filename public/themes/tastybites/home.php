<?php
defined('SCRIPTLOG') || die('Direct access not permitted');
?>

<div class="container mt-5">
    <div id="content">

<?php
$featured_hero_img = "";
$featured_hero_title = "";

// Site name for the welcome message - never hardcode the software name here.
// Explicit trim() characters keep the pre-8.6 behaviour (PHP 8.6 also strips \f).
$site_name = function_exists('app_sitename') ? trim((string)app_sitename(), " \n\r\t\v\x00") : "";
if ($site_name === "") {
    $site_name = "TastyBites";
}

if (function_exists('featured_post')) :
    foreach (featured_post() as $hero_headline) {
        $featured_hero_id = isset($hero_headline['ID']) ? (int)$hero_headline['ID'] : "";
        $featured_hero_img = ((isset($hero_headline['media_filename'])) && ($hero_headline['media_filename'] !== "") ? theme_escape_html($hero_headline['media_filename']) : "");
        $featured_hero_title = isset($hero_headline['post_title']) ? theme_escape_title($hero_headline['post_title']) : "";
    }
    ?>

<section class="hero"
    style="background-image: linear-gradient(rgba(29,53,87,0.8),rgba(29,53,87,0.8)),url('<?= !empty($featured_hero_img) ? theme_escape_html(invoke_frontimg($featured_hero_img, false)) : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=1920&q=80'; ?>')"
    role="img" aria-label="<?= isset($featured_hero_title) && $featured_hero_title !== '' ? $featured_hero_title : 'TastyBites Hero'; ?>">
    <div class="container">
        <?php if (isset($featured_hero_title) && $featured_hero_title !== '') : ?>
            <h1><?= $featured_hero_title; ?></h1>
        <?php else : ?>
            <h1><?= theme_escape_html(t('home.intro.welcome', array('sitename' => $site_name))); ?></h1>
        <?php endif; ?>
        <p><?= theme_escape_html(t('home.intro.description')); ?></p>
        <form action="<?= theme_escape_html(theme_search_url()); ?>" method="GET" role="search" class="hero-search-form mt-4" id="hero-search-form">
            <div class="form-row justify-content-center">
                <div class="col-sm-8 col-md-6 mb-2 mb-sm-0">
                    <label for="hero-search-input" class="sr-only"><?= theme_escape_html(t('sidebar.search.title')); ?></label>
                    <input type="search" id="hero-search-input" name="q" class="form-control form-control-lg" placeholder="<?= theme_escape_html(t('sidebar.search.placeholder')); ?>" autocomplete="off" minlength="2" required>
                </div>
                <div class="col-sm-4 col-md-3">
                    <button type="submit" class="btn btn-primary btn-lg btn-block"><?= theme_escape_html(t('sidebar.search.submit')); ?></button>
                </div>
            </div>
            <div id="hero-search-results" class="hero-search-results mt-3" aria-live="polite" aria-atomic="true" style="display:none;"></div>
        </form>
        <script nonce="<?= defined('CSP_NONCE') ? theme_escape_html(CSP_NONCE) : ''; ?>">
        document.addEventListener('DOMContentLoaded', function() {
            var form = document.getElementById('hero-search-form');
            var input = document.getElementById('hero-search-input');
            var results = document.getElementById('hero-search-results');
            var timer = null;
            var minLength = 2;
            var delay = 300;
            var labels = (typeof scriptlog_vars !== 'undefined' && scriptlog_vars.search)
                ? scriptlog_vars.search
                : {
                    count: 'Found %count% result(s)',
                    no_results: 'No results found for "%keyword%"',
                    error: 'Search is temporarily unavailable. Please try again later.',
                    type_post: 'Article',
                    type_page: 'Page'
                };

            function escapeHtml(value) {
                return String(value == null ? '' : value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function format(template, params) {
                var value = String(template || '');
                Object.keys(params).forEach(function(key) {
                    value = value.split('%' + key + '%').join(escapeHtml(params[key]));
                });
                return value;
            }

            function performSearch(keyword) {
                results.style.display = 'block';
                results.innerHTML = '<div class="text-center"><i class="fa fa-spinner fa-spin"></i> ' + escapeHtml(labels.loading || 'Searching...') + '</div>';
                var apiUrl = (typeof scriptlog_vars !== 'undefined' ? scriptlog_vars.api_url : '<?= theme_escape_html(app_url()); ?>/api/v1');
                var url = apiUrl + '/search?q=' + encodeURIComponent(keyword) + '&type=all';

                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(function(r) {
                        if (!r.ok) { throw new Error('search request failed'); }
                        return r.json();
                    })
                    .then(function(response) {
                        if (response.success && response.data && response.data.results && response.data.results.length > 0) {
                            var html = '<div class="search-result-count text-white mb-2">' + format(labels.count, { count: response.data.total }) + '</div>';
                            response.data.results.slice(0, 5).forEach(function(item) {
                                var typeLabel = item.type === 'page' ? labels.type_page : labels.type_post;
                                html += '<div class="hero-search-item"><a href="' + escapeHtml(item.url) + '" class="hero-search-link"><strong>' + escapeHtml(item.title) + '</strong><br><span class="small opacity-75">' + escapeHtml(typeLabel) + '</span></a></div>';
                            });
                            results.innerHTML = html;
                        } else {
                            results.innerHTML = '<div class="text-white-50">' + format(labels.no_results, { keyword: keyword }) + '</div>';
                        }
                    })
                    .catch(function() {
                        results.innerHTML = '<div class="text-warning">' + escapeHtml(labels.error) + '</div>';
                    });
            }

            input.addEventListener('input', function() {
                clearTimeout(timer);
                var keyword = this.value.trim();
                if (keyword.length < minLength) { results.style.display = 'none'; return; }
                timer = setTimeout(function() { performSearch(keyword); }, delay);
            });

            form.addEventListener('submit', function(e) {
                clearTimeout(timer);
                e.preventDefault();
                var keyword = input.value.trim();
                if (keyword === '') { return; }
                var searchUrl = (typeof scriptlog_vars !== 'undefined' && scriptlog_vars.search_url)
                    ? scriptlog_vars.search_url
                    : form.action;
                window.location.href = searchUrl + (searchUrl.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(keyword);
            });

            document.addEventListener('click', function(e) {
                if (!form.contains(e.target)) { results.style.display = 'none'; }
            });
        });
        </script>
    </div>
</section>

    <?php
endif;
?>

<section class="latest-posts mt-5">
    <h2 class="mb-4"><?= theme_escape_html(t('blog.latest')); ?></h2>
    <div class="row">

<?php
if (function_exists('latest_posts') && function_exists('app_reading_setting')) :
    $limit = isset(app_reading_setting()['post_per_page']) ? app_reading_setting()['post_per_page'] : 6;
    $posts = latest_posts($limit, 0);
    $partial_dir = dirname(__FILE__) . '/partials/';

    if ($posts) :
        foreach ($posts as $post) :
            $post = function_exists('prepare_post_card')
                ? prepare_post_card($post)
                : \Scriptlog\Core\Theme\PostViewModel::fromPrepared(array());
            $card_variant = 'home';
            ?>
            <div class="col-lg-4 col-md-6">
                <?php include $partial_dir . 'card.php'; ?>
            </div>
            <?php
        endforeach;
    else :
        echo '<div class="col-12"><div class="alert alert-info">' . (function_exists('nothing_found') ? nothing_found() : 'No posts found.') . '</div></div>';
    endif;
else :
    echo '<div class="col-12"><div class="alert alert-warning">' . (function_exists('nothing_found') ? nothing_found() : 'No posts found.') . '</div></div>';
endif;
?>

    </div>
</section>

<?php
$galleries = function_exists('display_galleries') ? display_galleries(0, 4) : "";

if ($galleries) :
    ?>

<section class="gallery no-padding">
    <div class="container-fluid px-0">
        <div class="row">
            <?php foreach ($galleries as $gallery) :
                $img_filename = isset($gallery['media_filename']) ? theme_escape_html($gallery['media_filename']) : "";
                $img_alt = isset($gallery['media_caption']) ? theme_text($gallery['media_caption']) : "";
                ?>
            <div class="mix col-lg-3 col-md-3 col-sm-6">
                <div class="item">
                    <a href="<?= isset($img_filename) ? (function_exists('invoke_webp_image') ? invoke_webp_image($img_filename, false) : $img_filename) : "https://via.placeholder.com/640x450"; ?>"
                        data-fancybox="gallery" class="image">
                        <?= isset($img_filename) ? invoke_gallery_image($img_filename, isset($img_alt) ? $img_alt : "") : '<img src="https://via.placeholder.com/640x450" alt="" class="img-fluid" width="640" height="450" loading="lazy" decoding="async">' ?>
                        <div class="overlay d-flex align-items-center justify-content-center"><i class="fa fa-search"
                                aria-hidden="true"></i></div>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php endif; ?>

    </div>
</div>
