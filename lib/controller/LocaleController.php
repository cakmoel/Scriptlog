<?php

namespace Scriptlog\Controller;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class LocaleController
 *
 * Handles frontend language switching with HTMX support.
 *
 * @category Controller
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 */

final class LocaleController
{
    /**
     * Switch locale — handles POST from language switcher.
     */
    public function switch(): void
    {
        $locale = isset($_POST['locale']) ? $_POST['locale'] : (isset($_GET['locale']) ? $_GET['locale'] : '');
        $locale = is_string($locale) ? trim($locale, " \t\n\r\0\x0B") : '';

        $redirect = isset($_POST['redirect']) ? $_POST['redirect'] : (isset($_GET['redirect']) ? $_GET['redirect'] : '/');
        $redirect = is_string($redirect) ? $redirect : '';

        $available = function_exists('available_locales') ? available_locales() : ['en', 'ar', 'zh', 'fr', 'ru', 'es', 'id'];

        if (!in_array($locale, $available, true)) {
            $locale = 'en';
        }

        if (function_exists('set_locale')) {
            set_locale($locale);
        } else {
            $_SESSION['scriptlog_locale'] = $locale;
            setcookie('scriptlog_locale', $locale, time() + 86400 * 365, '/', '', false, true);
        }

        $redirect = $this->resolveRedirect($redirect);

        if (is_htmx_request()) {
            http_response_code(200);
            header('HX-Trigger: {"localeChanged": "' . $locale . '"}');
            $target = ($redirect === '') ? './' : $redirect;
            echo '<meta http-equiv="refresh" content="0;url=' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">';
            return;
        }

        direct_page($redirect, 302);
    }

    /**
     * Resolve a post-switch redirect target for the current installation.
     *
     * Only site-relative paths are accepted. A value that carries the install
     * base path (themes send REQUEST_URI, which includes it) is reduced to a
     * path relative to the front controller, because direct_page() re-applies
     * the application directory. Empty or external values fall back to the
     * home page.
     *
     * @param string $redirect Raw redirect value from the request.
     * @return string Path relative to the front controller (may be empty).
     */
    private function resolveRedirect(string $redirect): string
    {
        $redirect = trim($redirect, " \t\n\r\0\x0B");

        if ($redirect === '') {
            return '';
        }

        // Reject absolute, protocol-relative and backslash paths: a locale
        // switch must never become an open redirect.
        if (preg_match('#^(?:[a-z][a-z0-9+.\-]*:)?//#i', $redirect) === 1 || strpos($redirect, '\\') !== false) {
            return '';
        }

        $query = '';
        $queryPosition = strpos($redirect, '?');

        if ($queryPosition !== false) {
            $query = substr($redirect, $queryPosition);
            $redirect = substr($redirect, 0, $queryPosition);
        }

        if (function_exists('scriptlog_request_path_relative_to_front_controller')) {
            $scriptName = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php';

            $redirect = scriptlog_request_path_relative_to_front_controller($redirect, $scriptName, APP_ROOT);
        }

        // "/" is the installation home: direct_page('') appends the front
        // controller directory and produces the base URL with a trailing slash.
        return ltrim($redirect, '/') . $query;
    }
}
