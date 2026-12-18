<?php

ob_start();
/**
 * index.php
 *
 * @category admin/index.php
 * @author M.Noermoehammad
 * @license MIT
 * @version 1.0.0
 */

if (!defined('SCRIPTLOG_ENTRY_TIER')) {
    define('SCRIPTLOG_ENTRY_TIER', 'admin');
}

if (file_exists(__DIR__ . '/../config.php') && is_file(__DIR__ . '/../config.php')) {
    require __DIR__ . '/../lib/main.php';

    $ip = (function_exists('get_ip_address')) ? get_ip_address() : "";

    // $app is created inside main.php
    require __DIR__ . '/authenticator.php';

    if (isset($_GET['action']) && $_GET['action'] === 'logout') {
        $app->authenticator->logout();
    }

    // Handle admin language switch using ?lang=
    if (isset($_GET['lang']) && !empty($_GET['lang'])) {
        // Ensure session is started before setting locale
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Validate language code
        $langCode = preg_replace('/[^a-z]/', '', strtolower($_GET['lang']));
        $availableLocales = ['en', 'ar', 'zh', 'fr', 'ru', 'es', 'id'];

        if (in_array($langCode, $availableLocales)) {
            $_SESSION['admin_locale'] = $langCode;
        }

        // Redirect back to current page without lang param. Preserve the
        // install base path: a sub-directory URL starts with /weblog/admin/,
        // so blindly prefixing /admin/ would produce /admin/weblog/admin/...
        $currentUrl = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';

        if (class_exists('Scriptlog\\Core\\Util')) {
            $currentUrl = \Scriptlog\Core\Util::remove_query_arg('lang', $currentUrl);
        } else {
            $currentUrl = preg_replace('/[?&]lang=[^&]*/', '', $currentUrl);
        }

        if ($currentUrl === '' || strpos($currentUrl, '/') !== 0) {
            $scriptName = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/admin/index.php';
            $currentUrl = rtrim(dirname($scriptName), '/') . '/index.php?load=dashboard';
        }

        header('Location: ' . $currentUrl);
        exit();
    }

    if ((isset($app->ubench)) && (true === APP_DEVELOPMENT)) {
        (method_exists($app->ubench, 'start')) ? $app->ubench->start() : "";
    }
} else {
    header("Location: ../install");
    exit();
}

if (!$loggedIn) {
    direct_page('login.php', 302);
} else {
    $decrypt_login = "";
    if (!empty($_COOKIE['scriptlog_auth']) && class_exists('ScriptlogCryptonize') && isset($app->cipher_key)) {
        try {
            $decrypt_login = \ScriptlogCryptonize::scriptlogDecipher($_COOKIE['scriptlog_auth'], $app->cipher_key);
            if (!is_string($decrypt_login)) {
                $decrypt_login = "";
            }
        } catch (\Throwable $e) {
            // FIX: Corrupted remember-me cookie — ignore and use session instead
            $decrypt_login = "";
        }
    }
    $user_login = isset($_COOKIE['scriptlog_auth']) ? $decrypt_login : \Session::getInstance()->scriptlog_session_login;

    // FIXED: Pass $app->authenticator to the helper function
    $user_data = user_info($app->authenticator, $user_login);

    $user_login = (!empty($decrypt_login) && !empty($user_data['user_login']))
        ? $user_data['user_login'] : \Session::getInstance()->scriptlog_session_login;

    $user_email = isset($_SESSION['scriptlog_session_email']) ? \Session::getInstance()->scriptlog_session_email : $user_data['user_email'];
    $user_level = isset($_SESSION['scriptlog_session_level']) ? \Session::getInstance()->scriptlog_session_level : $user_data['user_level'];
    $user_id    = isset($_SESSION['scriptlog_session_id']) ? \Session::getInstance()->scriptlog_session_id : $user_data['ID'];

    $user_session = isset($user_data['user_session']) ? $user_data['user_session'] : do_logout($app->authenticator);

    // Initialize admin locale from database default language if not already set
    if (!isset($_SESSION['admin_locale']) && !isset($_COOKIE['admin_locale'])) {
        try {
            $configDao = new \ConfigurationDao();
            $defaultLang = $configDao->findConfigByName('lang_default', new \Sanitize());
            if (!empty($defaultLang['setting_value'])) {
                $langCode = $defaultLang['setting_value'];
                $availableLocales = ['en', 'ar', 'zh', 'fr', 'ru', 'es', 'id'];
                if (in_array($langCode, $availableLocales)) {
                    admin_set_locale($langCode);
                }
            }
        } catch (Throwable $e) {
            // Silently fall back to English
        }
    }

    // breadcrumb logic
    $breadcrumb = isset($_GET['load']) ? htmlspecialchars(sanitize_urls($_GET['load']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : http_response_code();

    $current_url =  preg_replace("/\/index\.php.*$/i", "", current_load_url());

    include dirname(__FILE__) . DS . 'admin-layout.php';

    admin_header($current_url, $breadcrumb);

    include dirname(__FILE__) . DS . 'navigation.php';

    include dirname(__FILE__) . DS . 'sidebar-nav.php';

    sidebar_navigation($breadcrumb, $current_url, $user_id, $user_session);

    require dirname(__FILE__) . DS . 'request.php';

    admin_footer($current_url, $app->ubench);

    ob_end_flush();
}
