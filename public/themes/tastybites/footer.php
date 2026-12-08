<?php
defined('SCRIPTLOG') || die('Direct access not permitted');
?>
</main>

<footer class="main-footer" role="contentinfo">
    <div class="container">
        <?php
        $footerMenus = theme_navigation('public');
        $footerMenuItems = array();

        if (isset($footerMenus['items']) && !empty($footerMenus['items'])) {
            $footerMenuItems = array_values($footerMenus['items']);
        }

        $permalinkEnabled = function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes';

        // Site identity always comes from settings; fallbacks apply only when unset.
        // Explicit trim() characters keep the pre-8.6 behaviour (PHP 8.6 also strips \f).
        $siteName = function_exists('app_sitename') ? trim((string)app_sitename(), " \n\r\t\v\x00") : "";
        if ($siteName === "") {
            $siteName = "TastyBites";
        }
        $tagline = function_exists('app_tagline') ? trim((string)app_tagline(), " \n\r\t\v\x00") : "";
        if ($tagline === "") {
            $tagline = "Sharing delicious recipes and food stories";
        }
        ?>

        <?php if (!empty($footerMenuItems)) : ?>
        <div class="row footer-navigation" role="navigation" aria-label="<?= theme_escape_html(t('footer.navigation.aria_label')); ?>">
            <div class="col-12">
                <ul class="footer-nav list-inline text-center mb-4">
                    <?php foreach ($footerMenuItems as $item) :
                        $isParent = false;
                        foreach ($footerMenuItems as $checkItem) {
                            if (isset($checkItem['parent_id']) && $checkItem['parent_id'] == $item['ID']) {
                                $isParent = true;
                                break;
                            }
                        }
                        if ($isParent) {
                            continue;
                        }
                        ?>
                    <li class="list-inline-item">
                        <a href="<?= theme_escape_html(function_exists('convert_menu_link') ? convert_menu_link((string)($item['menu_link'] ?? '#'), $permalinkEnabled) : (string)($item['menu_link'] ?? '#')); ?>" class="footer-nav-link"><?= theme_escape_title($item['menu_label'] ?? ''); ?></a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <hr class="footer-divider">
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-4 mb-4">
                <h5><?= theme_escape_title($siteName); ?></h5>
                <p><?= theme_escape_title($tagline); ?></p>
                <div class="social-links">
                    <a href="#" aria-label="Facebook"><i class="fa fa-facebook" aria-hidden="true"></i></a>
                    <a href="#" aria-label="Twitter"><i class="fa fa-twitter" aria-hidden="true"></i></a>
                    <a href="#" aria-label="Instagram"><i class="fa fa-instagram" aria-hidden="true"></i></a>
                    <a href="#" aria-label="LinkedIn"><i class="fa fa-linkedin" aria-hidden="true"></i></a>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <h6><?= theme_escape_html(t('nav.categories')); ?></h6>
                <ul class="footer-links">
                    <?php
                    $categories = function_exists('sidebar_topics') ? sidebar_topics() : array();
                    foreach ($categories as $cat) :
                        ?>
                    <li><a href="<?= theme_topic_url($cat); ?>"><?= theme_escape_title($cat['topic_title'] ?? ''); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <h6><?= theme_escape_html(t('nav.menu')); ?></h6>
                <ul class="footer-links list-unstyled">
                    <?php
                    $footerNav = theme_navigation('footer');
                    echo front_navigation(0, $footerNav);
                    ?>
                </ul>
            </div>
        </div>
        <div class="copyright">
            &copy; <?= date('Y'); ?> <?= theme_escape_title($siteName); ?>. <?= theme_escape_html(t('footer.copyright')); ?>. <?= theme_escape_html(t('footer.powered_by', array('software' => 'Scriptlog'))); ?>
        </div>
    </div>
</footer>

<?php if (function_exists('theme_dir')) : ?>
<script src="<?= theme_dir(); ?>assets/vendor/jquery/jquery.min.js?v=a5aaea4d1728" integrity="sha384-vtXRMe3mGCbOeY7l30aIg8H9p3GdeSe4IFlP6G8JMa7o7lXvnz3GFKzPxzJdPfGK" crossorigin="anonymous"></script>
<script src="<?= theme_dir(); ?>assets/vendor/popper.js/umd/popper.min.js?v=efb8ab7a7951" integrity="sha384-ZMP7rVo3mIykV+2+9J3UJ46jBk0WLaUAdn689aCwoqbBJiSnjAK/l8WvCWPIPm49" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/vendor/bootstrap/js/bootstrap.min.js?v=09cf7946f79b" integrity="sha384-uefMccjFJAIv6A+rW+L4AHf99KvxDjWSu1z9VI8SKNVmz4sk7buKt/6v9KI65qnm" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/validator.min.js?v=d750b8448982" integrity="sha384-IVLGjVZ5yAK+F5rq00pVxaH2zVPOHaexaLQTy+iLpU8XTO4vdBpAxwX3VvilNzFe" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/front.min.js?v=d8b239744e3d" integrity="sha384-zCX7+DLQC49rBZ14DkzSPyhpgaXTXtk1dRdSlH7aBV5poouFfmPii+bTP/4VngG2" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/vendor/@fancyapps/fancybox/jquery.fancybox.min.js?v=bd58b262ae72" integrity="sha384-9P6MXH8lfxrzYEF6RdCaepmJsgsERWZGoUT0A7GtFJnA3drRC/UFhapoG1ETT/G/" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/search.min.js?v=8ec79d3c44ba" integrity="sha384-iz5N90A02tOoLdKiQ2UivZOVee8AC+kzVGdcJhXvFWIQwIFOHdLNu0rGN7Sje+y6" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/unlock-post.min.js?v=e66f371d04d3" integrity="sha384-NkKzpDeSB682ZQqYMFuEcsghhPX6gzWxD8phHVGSijG/yQM8t2TcskjfBr8GAo1J" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/comment-submission.min.js?v=8df80eba3cc6" integrity="sha384-RO3HpMEOwGndTi+GQwg/oakdqyhXLrWUPeGfAELqbgICG3BcdM732oGsGvlwB30G" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/load-comment.min.js?v=f98bf3508f1f" integrity="sha384-21BdLjc4mbzBjh9r01nbkCzZRI1O6nFEUvxoIm25e6Wpr9o1woH42G46EG/ccoFC" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/cookie-consent.min.js?v=849933f19de3" integrity="sha384-+Yc5DNW9JhQFG7c07tVmd1yk03uqFBDaobohF9qjWMAoP5LIuTTt6riEMj3xKl9A" crossorigin="anonymous" defer></script>
    <?php if (is_rtl()) : ?>
<script src="<?= theme_dir(); ?>assets/js/rtl.min.js?v=133aad6870ce" integrity="sha384-1+uymlvUWF7Mb7OqV3KH8vk4U+VtQ7p0j7e3HDd2yOZq/8fqkK0BwaeonSlO1+KR" crossorigin="anonymous" defer></script>
    <?php endif; ?>
<?php endif; ?>

<?php
if (function_exists('should_show_consent_banner') && should_show_consent_banner()) {
    if (file_exists(__DIR__ . '/cookie-consent.php')) {
        include __DIR__ . '/cookie-consent.php';
    }
}
?>

</body>
</html>
