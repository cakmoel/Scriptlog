<?php

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * write_htaccess()
 *
 * writing mod_rewrite rules into htaccess file with php
 *
 * @category function
 * @author M.Noermoehammad
 * @license MIT
 * @version 1.0
 * @param string $permalink_status
 * @param string $data
 *
 */
function write_htaccess($permalink_status, $user_level, $data)
{

    (version_compare(PHP_VERSION, '7.4', '>=')) ? clearstatcache() : clearstatcache(true);

    $privilege = (isset($user_level)) ? user_privilege() : "";

    if ($privilege === 'administrator' || $privilege === 'manager') {
        $htaccessPath = __DIR__ . '/../../.htaccess';
        $existing = is_readable($htaccessPath) ? file_get_contents($htaccessPath) : '';

        if (!is_string($existing)) {
            $existing = '';
        }

        // Replace only the dynamically generated block. The rest of the file
        // (security rules, compression, caching) must survive a permalink
        // change; truncating it left installations without those protections.
        $startMarker = '# START ScriptLog';
        $finishMarker = '# FINISH ScriptLog';
        $start = strpos($existing, $startMarker);
        $finish = strpos($existing, $finishMarker);

        if ($start !== false && $finish !== false && $finish > $start) {
            $content = substr($existing, 0, $start)
                . $data
                . substr($existing, $finish + strlen($finishMarker));
        } elseif ($existing !== '') {
            // No markers yet (for example a custom .htaccess): append the
            // block instead of destroying the operator's rules.
            $content = rtrim($existing, " \t\n\r\0\x0B") . PHP_EOL . PHP_EOL . $data;
        } else {
            $content = $data;
        }

        $sleep_timer = ($permalink_status === 'yes') ? 10 : 5;

        (function_exists('sleep')) ? sleep($sleep_timer) : "";

        if (file_put_contents($htaccessPath, $content, LOCK_EX) === false) {
            scriptlog_error("Unable to write .htaccess configuration");
        }
    } else {
        scriptlog_error("Privilege is not compatible to perform this action");
    }
}

/**
 * read_htaccess_config
 *
 * @category function
 * @author M.Noermoehammad
 * @license MIT
 * @version 1.0
 * @param string $permalink_status
 * @return string
 *
 */
function read_htaccess_config($permalink_status)
{

    $content  = '# START ScriptLog' . PHP_EOL;
    $content .= '# The directives (lines) between "START ScriptLog" and "FINISH ScriptLog" are' . PHP_EOL;
    $content .= '# dynamically generated, and should only be modified if you know what you are doing.' . PHP_EOL;
    $content .= '# Any changes to these lines will be overwritten by scriptlog herself on setting permalink.' . PHP_EOL;

    if ($permalink_status === 'yes') {
        $content .= '<IfModule mod_rewrite.c>' . PHP_EOL;
        $content .= 'RewriteEngine On' . PHP_EOL;
        $content .= '#RewriteCond %{HTTP_USER_AGENT} libwww-perl.* ' . PHP_EOL;
        $content .= '#RewriteRule .* – [F,L]' . PHP_EOL;
        $content .= '# RewriteBase is intentionally omitted: relative targets resolve against this' . PHP_EOL;
        $content .= '# directory, which is correct for both root and sub-directory installations.' . PHP_EOL;
        $content .= '# Force HTTPS and remove www (canonical: https://yourdomain.TLD) ' . PHP_EOL;
        $content .= '#RewriteCond %{HTTPS} off [OR]' . PHP_EOL;
        $content .= '#RewriteCond %{HTTP_HOST} ^www\.yourdomain\.TLD$' . PHP_EOL;
        $content .= '#RewriteRule ^/?$ "https\:\/\/yourdomain\.TLD\/" [R=301, L]' . PHP_EOL;
        $content .= '# Deny application internals and runtime state/cache trees before any public asset routing' . PHP_EOL;
        $content .= 'RewriteRule ^(lib|bin)/ - [F,L]' . PHP_EOL;
        $content .= 'RewriteRule ^install/migrate-.*\.php$ - [F,L]' . PHP_EOL;
        $content .= 'RewriteRule ^public/log/ - [F,L]' . PHP_EOL;
        $content .= 'RewriteRule ^public/cache/ - [F,L]' . PHP_EOL;
        $content .= 'RewriteRule ^public/files/cache/ - [F,L]' . PHP_EOL;
        $content .= '# Ensure all front-end UI-UX files readable' . PHP_EOL;
        $content .= 'RewriteCond %{REQUEST_FILENAME} !\.(ico|css|png|jpg|jpeg|webp|gif|js|txt|htm|html|eot|svg|ttf|woff|woff2|webm|ogg|mp4|wav|mp3|pdf)$ [NC]' . PHP_EOL;
        $content .= 'RewriteRule ^public/.*$ index.php' . PHP_EOL;
        $content .= '# API routes (the ^api/ pattern is scoped to this directory; a' . PHP_EOL;
        $content .= '# root-absolute %{REQUEST_URI} ^/api condition breaks sub-directory installs)' . PHP_EOL;
        $content .= 'RewriteRule ^api/(.*)$ api/index.php [QSA,L]' . PHP_EOL;
        $content .= 'RewriteCond %{REQUEST_FILENAME} !-d ' . PHP_EOL;
        $content .= 'RewriteCond %{REQUEST_FILENAME} !-f ' . PHP_EOL;
        $content .= 'RewriteCond %{REQUEST_FILENAME} !-l ' . PHP_EOL;
        $content .= '# Only route known application prefixes to index.php' . PHP_EOL;
        $content .= 'RewriteRule ^(post|page|blog|category|archive|archives|tag|privacy|search|locale|download|download_file)(/.*)?$ index.php [QSA,L]' . PHP_EOL;
        $content .= 'RewriteRule ^$ index.php [QSA,L]' . PHP_EOL;
        $content .= 'RewriteRule ^[a-z]{2}/(post|page|blog|category|archive|archives|tag|privacy|search|locale|download|download_file)(/.*)?$ index.php [QSA,L]' . PHP_EOL;
        $content .= 'RewriteRule ^[a-z]{2}/?$ index.php [QSA,L]' . PHP_EOL;
        $content .= '</IfModule>' . PHP_EOL;
    } else {
        $content .= '' . PHP_EOL;
        $content .= '' . PHP_EOL;
    }

    $content .= '# FINISH ScriptLog' . PHP_EOL;

    return $content;
}
