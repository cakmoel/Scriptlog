<?php

declare(strict_types=1);

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * write_nginx_config()
 *
 * Writes a production-ready Nginx configuration for ScriptLog to the
 * nginx-rewrites.conf file in the project root. The file is written
 * atomically (staged to a temp file in the same directory, then rename())
 * so a crash never leaves a partial config in place.
 *
 * The rendered config is intended to be included inside a Nginx server
 * block, e.g.:
 *     server {
 *         include /path/to/nginx-rewrites.conf;
 *     }
 *
 * Only users with the administrator or manager level may write it.
 *
 * @category function
 * @author     M.Noermoehammad
 * @license    MIT
 * @version    2.0
 * @param      string $permalink_status 'yes' or 'no' (kept for backward
 *             compatibility; routing works in both modes).
 * @param      string $user_level       Reserved for future use; the
 *             effective privilege is resolved via user_privilege().
 * @param      string $data             The rendered Nginx config to write.
 * @return     bool true on success, false on failure.
 */
function write_nginx_config($permalink_status, $user_level, $data)
{
    clearstatcache();

    $privilege = user_privilege();

    if ($privilege !== 'administrator' && $privilege !== 'manager') {
        scriptlog_error("Insufficient privileges to write Nginx config.");
        return false;
    }

    $file_path = dirname(__FILE__, 3) . '/nginx-rewrites.conf';
    $dir = dirname($file_path);

    if (!is_dir($dir) || !is_writable($dir)) {
        scriptlog_error("Nginx config directory is not writable: " . $dir);
        return false;
    }

    # Atomic write: stage in a temp file in the same directory, then rename()
    # (atomic on the same filesystem) so a crash never leaves a partial file.
    $tmp_path = $dir . DIRECTORY_SEPARATOR . '.nginx-rewrites.conf.tmp.' . uniqid('', true);

    if (file_put_contents($tmp_path, $data, LOCK_EX) === false) {
        @unlink($tmp_path);
        scriptlog_error("Cannot write Nginx config temp file: " . $tmp_path);
        return false;
    }

    if (!rename($tmp_path, $file_path)) {
        @unlink($tmp_path);
        scriptlog_error("Cannot install Nginx config file: " . $file_path);
        return false;
    }

    clearstatcache();

    return true;
}

/**
 * read_nginx_config_template()
 *
 * Generates a production-ready Nginx server-block configuration for ScriptLog,
 * adopting CloudPanel's security posture (SSL/TLS, HTTP/2, optional HTTP/3,
 * HTTP-to-HTTPS redirect, security headers, deny rules, PHP-FPM passthrough
 * and cacheable static assets).
 *
 * The output is a server-block body intended to be included inside a
 * `server { ... }` block:
 *     server {
 *         include /path/to/nginx-rewrites.conf;
 *     }
 *
 * The server_name is intentionally NOT hardcoded: it is injected by the
 * caller. During a fresh installation it is the auto-generated host; at
 * runtime it is the configured application domain.
 *
 * @category function
 * @author     M.Noermoehammad
 * @license    MIT
 * @version    2.0
 * @param      string $permalink_status      'yes' or 'no'. Routing works in
 *                                           both modes, so the same rule set
 *                                           is emitted either way.
 * @param      string $server_name           The vhost server name. Defaults
 *                                           to '_' (catch-all) when empty.
 * @param      string $root                  Document root. Omitted when empty.
 * @param      string $ssl_certificate_key   Full `ssl_certificate_key ...;`
 *                                           directive line, or empty.
 * @param      string $ssl_certificate       Full `ssl_certificate ...;`
 *                                           directive line, or empty.
 * @param      string $php_fpm_port          PHP-FPM listen port. Defaults to 9000.
 * @param      string $php_settings          PHP_VALUE ini string for FPM.
 * @param      bool   $http2                 Enable HTTP/2 on the 443 listener.
 * @param      bool   $http3                 Enable HTTP/3 (QUIC) on the 443 listener.
 * @return     string The rendered Nginx configuration.
 */
function read_nginx_config_template(
    $permalink_status = 'yes',
    $server_name = '_',
    $root = '',
    $ssl_certificate_key = '',
    $ssl_certificate = '',
    $php_fpm_port = '9000',
    $php_settings = '',
    $http2 = true,
    $http3 = false
) {

    $http2Suffix = $http2 ? " http2" : "";
    $listen80 = "listen 80;\n    listen [::]:80;";
    $listen443 = "listen 443 ssl{$http2Suffix};\n    listen [::]:443 ssl{$http2Suffix};";
    $listen443Quic = $http3 ? "listen 443 quic;\n    listen [::]:443 quic;\n    " : "";

    $serverName = $server_name ?: '_';
    $rootBlock = $root !== '' ? "root {$root};" : "";

    $sslBlock = '';
    if ($ssl_certificate_key !== '' || $ssl_certificate !== '') {
        $sslBlock = "ssl_certificate_key {$ssl_certificate_key};\n    ssl_certificate {$ssl_certificate};\n    ";
    }

    $fpmPort = $php_fpm_port !== '' ? $php_fpm_port : '9000';
    $phpSettings = $php_settings !== '' ? $php_settings : '';

    $template = <<<'NGINX'
# START ScriptLog Nginx Vhost
# Auto-generated by ScriptLog write-nginx-config(). Do not edit manually.
# Include this file inside a Nginx server block, e.g.:
#   server {
#       include /path/to/nginx-rewrites.conf;
#   }
# server_name, root and the SSL certificate paths are injected by the
# caller (at install time they come from the auto-generated host) and
# must never be hardcoded in this template.

{{listen_80}}
{{listen_443}}
{{listen_443_quic}}
server_name {{server_name}};
{{root_block}}
index index.php index.html;
{{ssl_block}}

# Force HTTPS. "return" inside "if" is the only safe nginx conditional.
if ($scheme != "https") {
    return 301 https://$host$request_uri;
}

# Security headers applied to every response.
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=(), autoplay=(self), encrypted-media=(self), fullscreen=(self)" always;
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

# Let Let's Encrypt / ACME validation through without authentication.
location ^~ /.well-known/ {
    auth_basic off;
    allow all;
}

# --- Deny rules (stay above static-file and PHP locations) ---

# Hidden files / directories, except .well-known handled above.
location ~ /\.(?!well-known(?:/|$)) {
    deny all;
}

# Backup, editor temp and source-control file extensions.
location ~* (~$|\.(env|log|sql|bak|old|tmp|swp|sh|ini|dist|example|ya?ml)(\.(gz|zip))?$) {
    deny all;
}

# Sensitive application files.
location ~* /(config\.php|composer\.(json|lock)|package(-lock)?\.json)$ {
    deny all;
}

# Framework, CLI and vendor source trees.
location ~ ^/(bin|lib|vendor)/ {
    deny all;
}

# CLI-only migration scripts.
location ~ ^/install/migrate-.*\.php$ {
    deny all;
}

# Runtime logs and caches.
location ~ ^/(public/log|public/cache|public/files/cache)/ {
    deny all;
}

# Executable scripts must never be served from upload directories.
location ~* ^/public/files/(pictures|audio|video)/.*\.(php|phtml|phar|phps|pl|py|cgi)$ {
    deny all;
}

# Miscellaneous sensitive file extensions site-wide.
location ~* \.(ini|log|db|sql)$ {
    deny all;
}

# No script execution in upload/cache directories.
location ~* ^/public/(files|cache)/.*\.(php\d?|phtml|phar)$ {
    deny all;
}

# --- Routing ---

location /api/ {
    try_files $uri $uri/ /api/index.php?$query_string;
}

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

# PHP-FPM (ScriptLog front controller + API).
location ~ \.php$ {
    include fastcgi_params;
    fastcgi_intercept_errors on;
    fastcgi_index index.php;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    try_files $uri =404;
    fastcgi_read_timeout 3600;
    fastcgi_send_timeout 3600;
    fastcgi_param HTTPS "on";
    fastcgi_param SERVER_PORT 443;
    fastcgi_pass 127.0.0.1:{{php_fpm_port}};
    fastcgi_param PHP_VALUE "{{php_settings}}";
}

# --- Static assets (cacheable, CORS) ---

location ~* ^.+\.(css|js|jpg|jpeg|gif|png|ico|gz|svg|svgz|ttf|otf|woff|woff2|eot|mp4|ogg|ogv|webm|webp|avif|zip|swf|map|mjs)$ {
    add_header Access-Control-Allow-Origin "*";
    add_header X-Content-Type-Options "nosniff" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    expires max;
    access_log off;
}

# FINISH ScriptLog Nginx Vhost
NGINX;

    $replacements = [
        '{{listen_80}}'        => $listen80,
        '{{listen_443}}'       => $listen443,
        '{{listen_443_quic}}'  => $listen443Quic,
        '{{server_name}}'      => $serverName,
        '{{root_block}}'       => $rootBlock,
        '{{ssl_block}}'        => $sslBlock,
        '{{php_fpm_port}}'     => $fpmPort,
        '{{php_settings}}'     => $phpSettings,
    ];

    return str_replace(array_keys($replacements), array_values($replacements), $template);
}
