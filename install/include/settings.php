<?php

/**
 * File settings.php
 *
 * @category  file settings.php define constant
 *            and variables need by installation process
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 *
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
define('APP_PATH', dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR);
define('APP_INC', 'include');

$vendorAutoload = '/vendor/autoload.php';
if (file_exists(__DIR__ . '/../../lib' . $vendorAutoload)) {
    require_once __DIR__ . '/../../lib' . $vendorAutoload;
} elseif (file_exists(__DIR__ . '/../../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../../vendor/autoload.php';
}
// Installer entry point: satisfy the SCRIPTLOG direct-access guard in utility files.
defined('SCRIPTLOG') || define('SCRIPTLOG', 'SCRIPTLOG_INSTALL');
include_once __DIR__ . '/../../lib/utility/is-ssl.php';
include_once __DIR__ . '/../../lib/utility/get-browser-name.php';
include_once __DIR__ . '/../../lib/utility/get-os.php';
require_once __DIR__ . '/check-engine.php';
require_once __DIR__ . '/permissions.php';

if (!ini_get('date.timezone')) {
    date_default_timezone_set('UTC');
}

$protocol = is_ssl() ? 'https' : 'http';

if (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') {
    $server_host = $_SERVER['HTTP_HOST'];
} elseif (isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '') {
    $server_host = $_SERVER['SERVER_NAME'];
} else {
    $server_host = 'localhost';
}

installer_session_start();

$errors = array();

ob_start();
