<?php

define('DS', DIRECTORY_SEPARATOR);
define('APP_TITLE', 'Scriptlog');
define('APP_CODENAME', 'Maleo Senkawor');
define('APP_VERSION', '1.18.0');
define('API_VERSION', 'v1');
define('APP_ROOT', dirname(dirname(__FILE__)) . DS);
define('APP_ADMIN', 'admin');
define('APP_PUBLIC', 'public');
define('APP_LIBRARY', 'lib');
define('APP_CACHE', true);
define('APP_CACHE_DIR', APP_ROOT . APP_PUBLIC . DS . 'cache' . DS);
define('APP_CACHE_LIFETIME', 3600); // 1 hour in seconds
define('APP_FILE_SIZE', 1_048_576);
define('APP_IMAGE', APP_PUBLIC . DS . 'files' . DS . 'pictures' . DS);
define('APP_IMAGE_LARGE', APP_IMAGE . 'large' . DS);
define('APP_IMAGE_MEDIUM', APP_IMAGE . 'medium' . DS);
define('APP_IMAGE_SMALL', APP_IMAGE . 'small' . DS);
define('APP_AUDIO', APP_PUBLIC . DS . 'files' . DS . 'audio' . DS);
define('APP_VIDEO', APP_PUBLIC . DS . 'files' . DS . 'video' . DS);
define('APP_DOCUMENT', APP_PUBLIC . DS . 'files' . DS . 'docs' . DS);
define('APP_THEME', APP_PUBLIC . DS . 'themes' . DS);
define('APP_PLUGIN', APP_ADMIN . DS . 'plugins' . DS);

// Load environment helper before resolving APP_DEVELOPMENT so we can read
// .env or environment variables even if Dotenv hasn't run yet.
if (!function_exists('scriptlog_app_is_development')
    && file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'app-environment.php')) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'app-environment.php';
}

if (!defined('APP_DEVELOPMENT')) {
    if (function_exists('scriptlog_app_is_development')) {
        define('APP_DEVELOPMENT', scriptlog_app_is_development());
    } else {
        // Fail closed: default to false in production-like contexts
        define('APP_DEVELOPMENT', false);
    }
}

// Opt-in fail-closed switch for the PHP core RCE guard (CVE-2026-109618 /
// CVE-2026-109619). Declared here because common.php runs before Dotenv, so
// this is the only hook that sees both a caller-defined constant and the
// environment/.env value. Default is false: strict mode is opt-in only.
if (!defined('SCRIPTLOG_STRICT_PHP_SECURITY')) {
    if (function_exists('scriptlog_php_security_is_strict')) {
        define('SCRIPTLOG_STRICT_PHP_SECURITY', scriptlog_php_security_is_strict());
    } else {
        // Fail open: never enable strict mode by accident
        define('SCRIPTLOG_STRICT_PHP_SECURITY', false);
    }
}

define('MESSAGE_BADREQUEST', "400 Bad Request");
define('MESSAGE_UNPLEASANT_ATTEMPT', "Sorry, unpleasant attempt detected");
define('MESSAGE_UNKNOWN_DNS', "Unknown DNS records that signal the server accepts emails");
define('MESSAGE_WEAK_PASSWORD', "Password requires at least 8 characters with lowercase, uppercase letters, numbers and special characters");
define('MESSAGE_INVALID_FULLNAME', "Please enter a valid fullname");
define('MESSAGE_INVALID_SELECTBOX', "Please choose the available value provided");
define('MESSAGE_INVALID_EMAILADDRESS', "Please enter a valid email address");
define('MAX_FILES', 10000);
define('MAX_SIZE', 1_000_000_000); // 1 GB
define('MAX_RATIO', 10);
define('READ_LENGTH', 1024);
define('COOKIE_CONSENT_LIFETIME_DAYS', 180); // Cookie consent lifetime in days (CNIL-aligned renewal)
define('COOKIE_CONSENT_VERSION', '1'); // Bump to force re-consent when the policy changes

// Entry points and test probes may define SCRIPTLOG before this file is
// loaded; redefining a constant is a fatal error on PHP 9, so keep the
// first definition.
if (!defined('SCRIPTLOG')) {
    define('SCRIPTLOG', hash_hmac('sha256', APP_TITLE . ':' . APP_CODENAME . mt_rand(1, 1000), hash('sha256', uniqid() . 'M4Le053Nk4WoR!@#{>}>01[:+]-07|=_$%^&*(id)')));
}

if (!defined('PHP_EOL')) {
    if (strtoupper(substr(PHP_OS, 0, 3) == 'WIN')) {
        define('PHP_EOL', "\r\n");
    } elseif (strtoupper(substr(PHP_OS, 0, 3) == 'MAC')) {
        define('PHP_EOL', "\r");
    } elseif (strtoupper(substr(PHP_OS, 0, 3) == 'DAR')) {
        define('PHP_EOL', "\n");
    } else {
        define('PHP_EOL', "\n");
    }
}

$is_secure = false;

if (
    (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']))
    && ($_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']))
    && ($_SERVER['HTTP_X_FORWARDED_SSL'] == 'on')
) {
    $is_secure = true;
}

if (!defined('APP_PROTOCOL')) {
    define('APP_PROTOCOL', $protocol = ($is_secure) ? 'https' : 'http');
}

if (! defined('APP_HOSTNAME')) {
    if (isset($_SERVER['HTTP_HOST'])) {
        define('APP_HOSTNAME', $_SERVER['HTTP_HOST']);
    } elseif (isset($_SERVER['SERVER_NAME'])) {
        define('APP_HOSTNAME', $_SERVER['SERVER_NAME']);
    }
}

if (ini_get("date.timezone") === "" && function_exists("date_default_timezone_set")) {
    date_default_timezone_set("UTC");
}
