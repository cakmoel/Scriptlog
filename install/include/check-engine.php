<?php

/**
 * File check-engine.php
 *
 * @category  installation file check-engine.php
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 *
 */

use Sinergi\BrowserDetector\Os;
use Sinergi\BrowserDetector\Browser;

/**
 * Checking PHP Version Function
 */
function check_php_version()
{

    return (version_compare(PHP_VERSION, '7.4', '>=')) ? true : false;
}

/**
 * Start the installer session with hardened cookie parameters.
 *
 * Keeps installer session state separate from the application session lifecycle
 * while setting HttpOnly, SameSite=Lax and (when HTTPS is detected) Secure
 * cookie flags on PHP versions that support array cookie parameters.
 *
 * @return void
 */
function installer_session_start()
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    if (function_exists('is_ssl')) {
        $secure = is_ssl();
    } else {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    }

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        session_set_cookie_params(0, '/', '', $secure, true);
    }

    session_start();
}

/**
 * check_mysql_version()
 *
 * Checking mysql version
 *
 * @category installation file
 * @param object|int $link
 *
 */
function check_mysql_version($link, $min)
{

    if ($link instanceof mysqli) {
        $mysql_version = $link->server_version;
    } else {
        $mysql_version = mysqli_get_server_version($link);
    }

    preg_match("/^[0-9\.]+/", $mysql_version, $match);

    $mysql_version = isset($match[0]) ? $match[0] : "";

    return version_compare($mysql_version, $min) >= 0;
}

/**
 * check_os()
 *
 * Checking Operating System
 *
 * @return array{Operating_system: string}
 */
function check_os()
{
    $os = new Os();
    $name = $os->getName();

    // BrowserDetector returns null when it cannot classify the user agent
    // (curl, bots, some hosts). Callers embed the value in generated config
    // files, so always hand back a usable name instead of null - passing null
    // to addslashes()/str_replace() is deprecated as of PHP 8.1 and produced
    // notices during installation on those hosts.
    if (!is_string($name) || $name === '') {
        $name = defined('PHP_OS_FAMILY') ? PHP_OS_FAMILY : PHP_OS;
    }

    if (!is_string($name) || $name === '') {
        $name = 'Unknown';
    }

    return array("Operating_system" => $name);
}

/**
 * grab_browser()
 *
 * instantiate browser object
 *
 */
function grab_browser()
{
    return new Browser();
}

/**
 * check_browser()
 *
 * @return string
 *
 */
function check_browser()
{

    return grab_browser()->getName();
}

/**
 * check_browser_version()
 *
 * Checking Browser Version
 *
 */
function check_browser_version()
{
    $browser = grab_browser();

    if (($browser->getName() === Browser::CHROME) && ($browser->getVersion() < 65)) {
        return true;
    } elseif (($browser->getName() === Browser::FIREFOX) && ($browser->getVersion() < 56.0)) {
        return true;
    } elseif (($browser->getName() === Browser::OPERA) && ($browser->getVersion() < 52.0)) {
        return true;
    } elseif (($browser->getName() === Browser::VIVALDI) && ($browser->getVersion() < 1.14)) {
        return true;
    } elseif (($browser->getName() === Browser::IE) && ($browser->getVersion() < 11)) {
        return true;
    } elseif (($browser->getName() === Browser::SAFARI) && ($browser->getVersion() < 13)) {
        return true;
    } elseif (($browser->getName() === Browser::EDGE) && ($browser->getVersion() < 75)) {
        return true;
    } elseif ($browser->getName() === 'Brave') {
        return true;
    } else {
        return false;
    }
}


/**
 * get_browser_version()
 *
 * retrieving browser version
 *
 */
function get_browser_Version()
{

    return grab_browser()->getVersion();
}

/**
 * check_web_server()
 *
 * Checking Web Server
 *
 */
function check_web_server()
{

    if (isset($_SERVER['SERVER_SOFTWARE']) && $_SERVER['SERVER_SOFTWARE'] !== '') {
        $get_web_server = $_SERVER['SERVER_SOFTWARE'];
    } elseif (isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '') {
        $get_web_server = $_SERVER['SERVER_NAME'];
    } else {
        $get_web_server = 'Unknown';
    }

    $slice = explode("/", $get_web_server);

    $webServer = isset($slice[0]) ? $slice[0] : '';

    $version = isset($slice[1]) ? $slice[1] : '';

    return array('WebServer' => $webServer, 'Version' => $version);
}

/**
 * check_main_dir()
 *
 * Checking Main Engine
 *
 * @return bool
 *
 */
function check_main_dir()
{
    return (is_file(APP_PATH . '../lib/main.php')) ? true : false;
}

/**
 * check_loader()
 *
 * Checking Load Engine
 *
 * @return  bool
 *
 */
function check_loader()
{
    return (file_exists(APP_PATH . '../lib/Autoloader.php')) ? true : false;
}

/**
 * Check that the application root is writable (config.php/.env).
 *
 * @return bool
 */
function check_application_root()
{
    return (is_dir(APP_PATH . '..') && is_writable(APP_PATH . '..'));
}

/**
 * Check that the installer directory is writable (purge after setup).
 *
 * @return bool
 */
function check_install_dir()
{
    return (is_dir(APP_PATH) && is_writable(APP_PATH));
}

/**
 * Checking Log Directory. It is writable or not
 *
 * @return bool
 *
 */
function check_log_dir()
{
    return (is_dir(APP_PATH . '../public/log') && is_writable(APP_PATH . '../public/log'));
}

/**
 * Checking Theme Directory It is writeable or not
 */
function check_theme_dir()
{
    return (is_dir(APP_PATH . '../public/themes') && is_writable(APP_PATH . '../public/themes'));
}

/**
 * Checking Cache Directory. It is writable or not
 *
 */
function check_cache_dir()
{
    return (is_dir(APP_PATH . '../public/cache') && is_writable(APP_PATH . '../public/cache'));
}

/**
 * check_plugin_dir()
 *
 * Checking lib Plugin Directory. It is writeable or not
 *
 */
function check_plugin_dir()
{
    return (is_dir(APP_PATH . '../admin/plugins') && is_writable(APP_PATH . '../admin/plugins'));
}

/**
 * check_session_dir()
 *
 * Checking Sessions Directory. It is writable or not
 *
 * @return bool
 *
 */
function check_session_dir()
{
    return (is_dir(APP_PATH . '../public/files/cache/sessions') && is_writable(APP_PATH . '../public/files/cache/sessions'));
}

/**
 * Checking uploaded media files root directory is writable.
 *
 * @return bool
 */
function check_files_dir()
{
    return (is_dir(APP_PATH . '../public/files') && is_writable(APP_PATH . '../public/files'));
}

/**
 * Checking file cache directory is writable.
 *
 * @return bool
 */
function check_file_cache_dir()
{
    return (is_dir(APP_PATH . '../public/files/cache') && is_writable(APP_PATH . '../public/files/cache'));
}

/**
 * Checks if PCRE is compiled with UTF-8 and Unicode property support.
 * @return bool True if support is available, false otherwise.
 */
function check_pcre_utf8()
{
    $basic_utf8 = preg_match('/^.$/u', 'ñ');
    $unicode_prop = preg_match('/^\pL$/u', 'ñ');

    return (bool)($basic_utf8 && $unicode_prop);
}

/**
 * Checking SPL
 */
function check_spl_enabled($value)
{
    return (function_exists($value)) ? true : false;
}

/**
 * Checking filter_list function
 * whether enabled or not
 */
function check_filter_enabled()
{
    return (function_exists('filter_list')) ? true : false;
}

/**
 * Checking extension iconv
 *
 * @return boolean
 *
 */
function check_iconv_enabled()
{
    return (extension_loaded('iconv')) ? true : false;
}

/**
 * checking extension mbstring
 *
 * @return bool
 *
 */
function check_mbstring_enabled()
{
    return (extension_loaded('mbstring')) ? true : false;
}

/**
 * check extension fileinfo
 *
 * @return bool
 */
function check_curl_enabled()
{
    return (extension_loaded('curl')) ? true : false;
}

function check_fileinfo_enabled()
{

    return (extension_loaded('fileinfo')) ? true : false;
}

function check_openssl_enabled()
{
    return (extension_loaded('openssl')) ? true : false;
}

/**
 * check_character_type()
 *
 * Checking ctype_digit function exists or not
 *
 */
function check_character_type()
{
    return (!function_exists('ctype_digit')) ? true : false;
}

/**
 * Checking server request global
 */
function check_uri_determination()
{

    return (isset($_SERVER['REQUEST_URI']) || isset($_SERVER['PHP_SELF']) || isset($_SERVER['PATH_INFO'])) ? true : false;
}

/**
 * Checking extension pdo_mysql and PDO class
 */
function check_pdo_mysql()
{
    return (extension_loaded('pdo_mysql') && class_exists('PDO')) ? true : false;
}

/**
 * Checking mysqli function
 */
function check_mysqli_enabled()
{
    return (function_exists('mysqli_connect')) ? true : false;
}

/**
 * Checking GD function
 */
function check_gd_enabled()
{
    return (function_exists('gd_info')) ? true : false;
}

/**
 * check_modrewrite()
 *
 * Checking mod_rewrite functionality
 *
 * @return bool
 *
 */
function check_modrewrite()
{

    if (php_sapi_name() == 'apache' || php_sapi_name() == 'apache2handler' || php_sapi_name() == 'litespeed') {
        $apache_modules = (function_exists('apache_get_modules') ? apache_get_modules() : []);

        if ((check_web_server()['WebServer'] == 'Apache') && (in_array('mod_rewrite', $apache_modules))) {
            return true;
        }

        if ((check_web_server()['WebServer'] == 'LiteSpeed') && (in_array('mod_rewrite', $apache_modules))) {
            return true;
        }
    }
}
