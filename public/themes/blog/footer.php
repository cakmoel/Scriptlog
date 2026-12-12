<?php
defined('SCRIPTLOG') || die('Direct access not permitted');
?>
</main>

<footer class="main-footer" role="contentinfo">
  <div class="container">
    <?php
    // Retrieve footer navigation from tbl_menu using existing utility function
    $footerMenus = theme_navigation('public');
    $footerMenuItems = [];

    if (isset($footerMenus['items']) && !empty($footerMenus['items'])) {
        $footerMenuItems = array_values($footerMenus['items']);
    }

    $permalinkEnabled = function_exists('is_permalink_enabled') && is_permalink_enabled() === 'yes';

    // Site name always comes from settings - never hardcode the software name.
    // Explicit trim() characters keep the pre-8.6 behaviour (PHP 8.6 also strips \f).
    $siteName = function_exists('app_sitename') ? trim((string)app_sitename(), " \n\r\t\v\x00") : "";
    ?>
    
    <?php if (!empty($footerMenuItems)) : ?>
    <div class="row footer-navigation" role="navigation" aria-label="<?= theme_escape_html(t('footer.navigation.aria_label')); ?>">
      <div class="col-12">
        <ul class="footer-nav list-inline text-center mb-4">
          <?php foreach ($footerMenuItems as $item) : ?>
                <?php
            // Skip parent items with children in footer (keep flat)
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
              <a href="<?= theme_escape_html(function_exists('convert_menu_link') ? convert_menu_link((string)($item['menu_link'] ?? '#'), $permalinkEnabled) : (string)($item['menu_link'] ?? '#')); ?>" class="footer-nav-link">
                <?= theme_escape_html($item['menu_label'] ?? ''); ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <?php endif; ?>
    
    <hr class="footer-divider">
    
    <!-- Social Links Section (optional - can be managed via admin in future) -->
    <div class="row footer-social">
      <div class="col-12 text-center">
        <ul class="social-menu list-inline mb-4">
          <li class="list-inline-item">
            <a href="#" aria-label="Facebook" title="Facebook" target="_blank" rel="noopener noreferrer">
              <i class="fa fa-facebook" aria-hidden="true"></i>
            </a>
          </li>
          <li class="list-inline-item">
            <a href="#" aria-label="Twitter" title="Twitter" target="_blank" rel="noopener noreferrer">
              <i class="fa fa-twitter" aria-hidden="true"></i>
            </a>
          </li>
          <li class="list-inline-item">
            <a href="#" aria-label="Instagram" title="Instagram" target="_blank" rel="noopener noreferrer">
              <i class="fa fa-instagram" aria-hidden="true"></i>
            </a>
          </li>
          <li class="list-inline-item">
            <a href="#" aria-label="LinkedIn" title="LinkedIn" target="_blank" rel="noopener noreferrer">
              <i class="fa fa-linkedin" aria-hidden="true"></i>
            </a>
          </li>
          <li class="list-inline-item">
            <a href="<?= theme_escape_html((string)app_url()); ?>/rss.php" aria-label="RSS Feed">
              <i class="fa fa-rss" aria-hidden="true"></i>
            </a>
          </li>
        </ul>
      </div>
    </div>
  </div>
  <div class="copyrights">
    <div class="container">
      <div class="row">
        <div class="col-md-6">
          <p>&copy; <?= theme_escape_html(date('Y')); ?> <?= $siteName !== '' ? theme_escape_html($siteName) . '. ' : ''; ?><?= theme_escape_html(t('footer.copyright')); ?>. <?= theme_escape_html(t('footer.powered_by', array('software' => 'Scriptlog'))); ?></p>
        </div>
        <div class="col-md-6 text-right">
          <p>Template by <a href="https://ondrejsvestka.cz/" class="text-white" rel="noopener noreferrer" target="_blank">Ondrej Svetska</a>
            <!-- Please do not remove the backlink to Bootstrap Temple unless you purchase an attribution-free license @ Bootstrap Temple or support us at http://bootstrapious.com/donate. It is part of the license conditions. Thanks for understanding :)                         -->
          </p>
        </div>
      </div>
    </div>
  </div>
</footer>
<!-- JavaScript files-->
<script src="<?= theme_dir(); ?>assets/vendor/jquery/jquery.min.js" integrity="sha384-vtXRMe3mGCbOeY7l30aIg8H9p3GdeSe4IFlP6G8JMa7o7lXvnz3GFKzPxzJdPfGK" crossorigin="anonymous"></script>
<script src="<?= theme_dir(); ?>assets/vendor/popper.js/umd/popper.min.js" integrity="sha384-ZMP7rVo3mIykV+2+9J3UJ46jBk0WLaUAdn689aCwoqbBJiSnjAK/l8WvCWPIPm49" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/vendor/bootstrap/js/bootstrap.min.js" integrity="sha384-uefMccjFJAIv6A+rW+L4AHf99KvxDjWSu1z9VI8SKNVmz4sk7buKt/6v9KI65qnm" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/vendor/jquery.cookie/jquery.cookie.js" integrity="sha384-ch1nZWLCNJ31V+4aC8U2svT7i40Ru+O8WHeLF4Mvq4aS7VD5ciODxwuOCdkIsX86" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/vendor/@fancyapps/fancybox/jquery.fancybox.min.js" integrity="sha384-9P6MXH8lfxrzYEF6RdCaepmJsgsERWZGoUT0A7GtFJnA3drRC/UFhapoG1ETT/G/" crossorigin="anonymous" defer></script>
<!-- Prism.js syntax highlighting -->
<script src="<?= theme_dir(); ?>assets/vendor/prism/prism.js" integrity="sha384-Uo7StAor23ikLRSSe1KnYLOqudG1iH6SdjPpkuqmRZcmGDlbiKultKemHaJ9yzbd" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/front.min.js" integrity="sha384-In90TvG8ty2Qgtz2gw37zPk/tjZDmWiFvbaaQninUcLOeTkeAJu5n1VkMj0MvRpL" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/jquery.marquee.min.js" integrity="sha384-WQc1hOZkcOOSA84mSoGlpISELGiMCzndtE9DqqiDoYBcUD65cMZqNR9Ut8Pfl5Sj" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/jquery.pause.min.js" integrity="sha384-ozxO7tw8nUwiSvQ7WYLD9xV5KlhtBKrlM3ej/cvXGEdJgc7NDJxAEzm9f/dzi5Ne" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/jquery.easing.min.js" integrity="sha384-leGYpHE9Tc4N9OwRd98xg6YFpB9shlc/RkilpFi0ljr3QD4tFoFptZvgnnzzwG4Q" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/comment-submission.min.js" integrity="sha384-e21I4bx+tVEYvldpcE+4d9vMlBm1dIdbb66mNYFMz3t/buoe4iW0YOaTJFUY2EGr" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/load-comment.min.js?v=4e5e8a21496a" integrity="sha384-0p78YwHXlqBXeBLwGN44uufUlWvR6DaQ9coJdfUVbRU2rt6d+Jd190tlEJ8aHRz2" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/validator.min.js" integrity="sha384-IVLGjVZ5yAK+F5rq00pVxaH2zVPOHaexaLQTy+iLpU8XTO4vdBpAxwX3VvilNzFe" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/wow.min.js" integrity="sha384-XOseRua7mFtme3Rj2toJG4TV6dhOfTuxqFD12kXAlEvssIFjcpwaC/MTx8+6BUPN" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/sina-nav.min.js" integrity="sha384-9iszGKzSIhu1BEKZdzZuu6WOLXRZuvE1AMg5nLn+Zi1t2C09NuIEywYzOk/lAJ1P" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/cookie-consent.min.js?v=a488ee89b0fd" integrity="sha384-lPyR6KU9DCMcBOo3jowiRVYtirxMUeNzdNJGdTZT1rPSHNHrdYACjfQVzm8tEaK2" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/search.min.js" integrity="sha384-kSO9x70Y/bJuM1Do4B9JKgWFwf+dZzDFQHzz4aUb+QZBHHhY2VNqVuYGKrerhtTl" crossorigin="anonymous" defer></script>
<script src="<?= theme_dir(); ?>assets/js/unlock-post.min.js" integrity="sha384-NkKzpDeSB682ZQqYMFuEcsghhPX6gzWxD8phHVGSijG/yQM8t2TcskjfBr8GAo1J" crossorigin="anonymous" defer></script>
<?php if (is_rtl()) : ?>
<script src="<?= theme_dir(); ?>assets/js/rtl.min.js" integrity="sha384-1+uymlvUWF7Mb7OqV3KH8vk4U+VtQ7p0j7e3HDd2yOZq/8fqkK0BwaeonSlO1+KR" crossorigin="anonymous" defer></script>
<?php endif; ?>

<!-- For All Plug-in Activation & Others -->
 <script type="text/javascript" nonce="<?= defined('CSP_NONCE') ? theme_escape_html(CSP_NONCE) : ''; ?>">
        window.addEventListener('load', function() {
            if (typeof WOW !== 'undefined') {
                new WOW().init();
            }
        });
</script>

<!-- Cookie Consent Banner (always present; JS shows it only when consent is missing/outdated) -->
<?php if (file_exists(__DIR__ . '/cookie-consent.php')) : ?>
    <?php include __DIR__ . '/cookie-consent.php'; ?>
<?php endif; ?>

</body>
</html>