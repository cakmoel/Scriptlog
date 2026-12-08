<?php

/**
 * Cookie Consent Banner Template
 *
 * Renders the cookie consent banner HTML for TastyBites theme.
 * Starts hidden; JavaScript controls visibility based on consent cookie.
 *
 * @category Theme Template
 * @package  TastyBites
 */

defined('SCRIPTLOG') || die('Direct access not permitted');

$privacyUrl = function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : app_url() . '/privacy';
$siteName = function_exists('app_sitename') ? app_sitename() : 'Our Website';
?>

<div id="cookie-consent-banner"
     class="cookie-consent-banner hidden"
     data-privacy-url="<?= theme_escape_html($privacyUrl); ?>"
     data-api-endpoint="<?= theme_escape_html(app_url()); ?>/api/v1/gdpr/consent"
     role="dialog"
     aria-labelledby="cookie-consent-title"
     aria-describedby="cookie-consent-description">

    <div class="cookie-consent-container">
        <div class="cookie-consent-content">
            <h3 id="cookie-consent-title" class="cookie-consent-title">
                <i class="fa fa-info-circle" aria-hidden="true"></i> <?= theme_escape_html(t('cookie_consent.banner.title')); ?>
            </h3>
            <p id="cookie-consent-description" class="cookie-consent-text">
                <?= theme_escape_title($siteName); ?> <?= theme_escape_html(t('cookie_consent.banner.description')); ?>
                <a href="<?= theme_escape_html($privacyUrl); ?>" target="_blank" rel="noopener noreferrer"><?= theme_escape_html(t('cookie_consent.privacy.link')); ?></a>
            </p>
        </div>

        <div class="cookie-consent-buttons">
            <button type="button" class="cookie-btn cookie-btn-reject" aria-label="<?= theme_escape_html(t('cookie_consent.buttons.reject')); ?>">
                <?= theme_escape_html(t('cookie_consent.buttons.reject')); ?>
            </button>
            <button type="button" class="cookie-btn cookie-btn-learn-more" aria-label="<?= theme_escape_html(t('cookie_consent.buttons.learn_more')); ?>">
                <?= theme_escape_html(t('cookie_consent.buttons.learn_more')); ?>
            </button>
            <button type="button" class="cookie-btn cookie-btn-accept" aria-label="<?= theme_escape_html(t('cookie_consent.buttons.accept')); ?>">
                <?= theme_escape_html(t('cookie_consent.buttons.accept')); ?>
            </button>
        </div>
    </div>
</div>
