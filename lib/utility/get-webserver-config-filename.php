<?php

declare(strict_types=1);

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * get_webserver_config_filename()
 *
 * Maps a detected web server type to the config filename ScriptLog generates
 * for it.
 *
 * The mapping is intentionally consistent with:
 *   - check_web_server() in install/include/check-engine.php, which reports
 *     the raw first token of SERVER_SOFTWARE (e.g. "nginx", "Apache"),
 *   - detect_web_server() in lib/utility/detect-web-server.php, which returns
 *     normalized names such as "Nginx", "Apache", "LiteSpeed",
 *   - the $supported_web_servers list inside get_sisfo() in
 *     install/install-layout.php (Apache, LiteSpeed, nginx, Microsoft-IIS,
 *     Caddy, lighttpd, Hiawatha, Tengine, openresty).
 *
 * Matching is case-insensitive so both "Nginx" (detect_web_server()) and
 * "nginx" (check_web_server()) resolve to the same file. Servers without a
 * dedicated ScriptLog config format fall through to the '.htaccess' default.
 *
 * @category function
 * @author     M.Noermoehammad
 * @license    MIT
 * @version    1.0
 * @param      string $server_type Web server type as reported by
 *             check_web_server()['WebServer'] or detect_web_server().
 * @return     string Config filename, e.g. 'nginx-rewrites.conf',
 *             '.htaccess' or 'web.config'.
 */
function get_webserver_config_filename($server_type)
{
    $type = strtolower((string) $server_type);

    switch ($type) {
        case 'nginx':
            return 'nginx-rewrites.conf';
        case 'apache':
        case 'litespeed':
            return '.htaccess';
        case 'microsoft-iis':
        case 'iis':
            return 'web.config';
        default:
            return '.htaccess';
    }
}
