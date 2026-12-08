<?php

defined('SCRIPTLOG') || die('Direct access not permitted');

$homeUrl = function_exists('retrieve_site_url') ? retrieve_site_url() : '';
?>
<div class="page-wrap d-flex flex-row align-items-center min-vh-50" role="alert" aria-live="assertive">
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-12 col-md-8 col-lg-6 text-center">
                <span class="display-1 d-block mb-4" aria-hidden="true"><?= theme_escape_title(t('404.title')); ?></span>
                <h1 class="h4 mb-3 sr-only"><?= theme_escape_title(t('404.title')); ?></h1>
                <div class="mb-4 lead"><?= theme_escape_html(t('404.message')); ?></div>
                <a href="<?= theme_escape_html($homeUrl); ?>" class="btn btn-outline-primary btn-lg">
                    <i class="fa fa-home" aria-hidden="true"></i>
                    <?= theme_escape_html(t('404.home')); ?>
                </a>
            </div>
        </div>
    </div>
</div>
