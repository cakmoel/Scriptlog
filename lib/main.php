<?php

// lib/main.php

(version_compare(PHP_VERSION, '7.4', '>=')) ? clearstatcache() : clearstatcache(true);

include __DIR__ . '/options.php';
require __DIR__ . '/common.php';

// Production error-display policy. Local development may render PHP
// diagnostics; a production install must never do so even when php.ini has
// display_errors=On. APP_DEVELOPMENT comes from APP_ENV/APP_DEBUG in
// lib/common.php, so set APP_ENV=local (or APP_DEBUG=true) to debug locally.
if (function_exists('scriptlog_apply_error_display_policy')) {
    scriptlog_apply_error_display_policy();
}

/**
 * Early 404 Short-Circuit
 *
 * Quick URL pattern check BEFORE loading autoloader and full bootstrap.
 * This significantly reduces 404 response time from ~500ms to <50ms.
 *
 * Supports both SEO-friendly URLs and query string URLs (permalinks disabled).
 *
 * Sub-directory installs (e.g. http://localhost/weblog) keep the install base
 * path in REQUEST_URI, while the patterns below are rooted at the application
 * base. The bootstrap-safe helper (normally loaded by index.php) strips that
 * base so the same rules work for root and sub-directory deployments, and for
 * entry points such as admin/login.php that include main.php directly.
 */
// The utility set may already be bound by opcache.preload (bin/preload.php).
if (!function_exists('scriptlog_install_base_path')) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'api-request.php';
}

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = parse_url($requestUri, PHP_URL_PATH);
$queryString = parse_url($requestUri, PHP_URL_QUERY);
$basePath = '';

if (function_exists('scriptlog_install_base_path') && is_string($requestPath)) {
    $basePath = scriptlog_install_base_path(
        isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '',
        APP_ROOT
    );

    if ($basePath !== '') {
        if ($requestPath === $basePath) {
            $requestPath = '/';
        } elseif (strpos($requestPath, $basePath . '/') === 0) {
            $requestPath = substr($requestPath, strlen($basePath));
        }
    }
}

$knownQueryParams = ['p', 'pg', 'cat', 'tag', 'a', 'search', 'q'];

if (!empty($queryString)) {
    parse_str($queryString, $parsedQuery);
    foreach ($knownQueryParams as $param) {
        if (isset($parsedQuery[$param]) && !empty($parsedQuery[$param])) {
            $isValidRoute = true;
            break;
        }
    }
    if (!isset($isValidRoute)) {
        $isValidRoute = true; // Let dispatcher handle query strings
    }
} elseif (!empty($requestPath) && $requestPath !== '/') {
    $knownPatterns = [
        '/^$/D', '/^\/index\.php\/?$/i', '/^\/admin/i', '/^\/api/i', '/^\/install/i',
        '/^\/category\/[\w\-]+$/D', '/^\/archive(\/[\d]{2}\/[\d]{4})?$/D',
        '/^\/archives$/D', '/^\/blog(\/page\/[\d]+)?$/D',
        '/^\/page\/[\w\-]+$/D', '/^\/post\/[\d]+\/[\w\-]+$/D',
        '/^\/tag\/[\w\-\s]+$/D', '/^\/privacy$/D', '/^\/search$/D',
        '/^\/locale\/?$/D', '/^\/download\/[a-f0-9\-]+(\/file)?$/D',
        '/^\/themes/i', '/^\/files/i', '/^\/rss\.php$/i', '/^\/atom\.php$/i',
    ];
    $isValidRoute = false;
    foreach ($knownPatterns as $pattern) {
        if (preg_match($pattern, $requestPath)) {
            $isValidRoute = true;
            break;
        }
    }
} else {
    $isValidRoute = true;
}

if (!$isValidRoute) {
    http_response_code(404);
    die('404 Not Found');
}

if (file_exists(APP_ROOT . APP_LIBRARY . DIRECTORY_SEPARATOR . 'Autoloader.php')) {
    require __DIR__ . DIRECTORY_SEPARATOR . 'Autoloader.php';
}

// Pre-bootstrap PHP extension check.
    //
    // Composer's lib/vendor/composer/platform_check.php throws an uncaught
    // RuntimeException when vendor/autoload.php is loaded and required PHP
    // extensions are missing. Check first so we can render a friendly,
    // actionable error page instead of a fatal error. The list mirrors the
    // "ext-*" requirements in composer.json.
    $scriptlogRequiredExtensions = [
        'curl',
        'fileinfo',
        'gd',
        'iconv',
        'json',
        'mbstring',
        'openssl',
        'pdo',
        'pdo_mysql',
    ];

    $scriptlogMissingExtensions = [];
    foreach ($scriptlogRequiredExtensions as $scriptlogExt) {
        if (!extension_loaded($scriptlogExt)) {
            $scriptlogMissingExtensions[] = $scriptlogExt;
        }
    }

    if (!empty($scriptlogMissingExtensions)) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Scriptlog - Missing PHP Extensions</title>
    <style>
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f5f5f5; color: #333; padding: 2rem; }
        .card { max-width: 640px; margin: 0 auto; background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 2rem; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h1 { color: #d32f2f; margin-top: 0; }
        code { background: #f4f4f4; padding: 2px 6px; border-radius: 4px; font-family: monospace; }
        ul { text-align: left; margin: 1rem 0; }
        li { margin: 0.5rem 0; }
        .ext { color: #d32f2f; font-weight: bold; }
        .hint { background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; padding: 1rem; margin-top: 1.5rem; }
    </style>
</head>
<body>
<div class="card">
    <h1>Scriptlog cannot start: missing PHP extensions</h1>
    <p>Your PHP installation is missing the following extensions required by Scriptlog:</p>
    <ul>
        <?php foreach ($scriptlogMissingExtensions as $scriptlogExt): ?>
        <li><span class="ext"><?= htmlspecialchars($scriptlogExt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span> is not loaded.</li>
        <?php endforeach; ?>
    </ul>
    <div class="hint">
        <strong>How to fix (Windows Server + IIS):</strong>
        <ol>
            <li>Open your <code>php.ini</code> (usually in your PHP directory, e.g. <code>C:\php\php.ini</code>).</li>
            <li>Find each extension below and <strong>uncomment</strong> its line (remove the leading semicolon):</li>
            <ul>
                <?php foreach ($scriptlogMissingExtensions as $scriptlogExt): ?>
                <li><code>extension=<?= htmlspecialchars($scriptlogExt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></code></li>
                <?php endforeach; ?>
            </ul>
            <li>Save <code>php.ini</code>.</li>
            <li>Restart IIS: open IIS Manager, select your server, and click Restart (or run <code>iisreset</code> in an elevated command prompt).</li>
            <li>Refresh this page. If all extensions are loaded, the installation wizard will start automatically.</li>
        </ol>
        <p>You can verify which extensions are loaded by running <code>php -m</code> from the command line.</p>
    </div>
</div>
</body>
</html>
        <?php
        exit;
    }

if (is_readable(APP_ROOT . APP_LIBRARY . DIRECTORY_SEPARATOR . 'vendor/autoload.php')) {
    require __DIR__ . DIRECTORY_SEPARATOR . 'vendor/autoload.php';

    // Load the .env file if it exists
    if (file_exists(APP_ROOT . '.env')) {
        // S1: serve .env from a plain PHP cache, rebuilt only when .env
        // itself changes (file-date check). Falls back to plain Dotenv
        // when the helper is unavailable.
        if (!function_exists('dotenv_cache_load')
            && file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'dotenv-cache.php')) {
            require_once __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'dotenv-cache.php';
        }
        if (function_exists('dotenv_cache_load') && function_exists('dotenv_cache_paths')) {
            list($dotenvEnvFile, $dotenvCacheFile) = dotenv_cache_paths(APP_ROOT);
            dotenv_cache_load($dotenvEnvFile, $dotenvCacheFile, static function () {
                $dotenv = Dotenv\Dotenv::createImmutable(APP_ROOT);
                $dotenv->load();
            });
        } else {
            $dotenv = Dotenv\Dotenv::createImmutable(APP_ROOT);
            $dotenv->load();
        }

        // SECURITY: Dotenv populates $_ENV and often ends up reflected in
        // $_SERVER by server environments. Remove credential-bearing keys from
        // $_SERVER without touching $_ENV (config.php reads $_ENV).
        if (!function_exists('scriptlog_scrub_server_secrets')
            && file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'app-environment.php')) {
            require_once __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'app-environment.php';
        }
        if (function_exists('scriptlog_scrub_server_secrets')) {
            scriptlog_scrub_server_secrets();
        }
    }
}

// PHP core RCE advisories CVE-2026-109618 / CVE-2026-109619: log a warning when
// this host runs an affected PHP build and, only when the operator opts in via
// SCRIPTLOG_STRICT_PHP_SECURITY, fail closed. See
// docs/dev-docs/PHP_RUNTIME_HARDENING.md for the verification and hardening steps.
if (class_exists('Scriptlog\\Core\\PhpRuntimeSecurityGuard')) {
    \Scriptlog\Core\PhpRuntimeSecurityGuard::report();

    try {
        \Scriptlog\Core\PhpRuntimeSecurityGuard::enforce();
    } catch (\RuntimeException $e) {
        // Log the full diagnostic server-side; the client only receives a
        // generic 503 so display_errors=On cannot disclose the PHP version,
        // advisory text, paths or a stack trace.
        error_log('[scriptlog][php-runtime-security] strict mode blocked request: ' . $e->getMessage());
        \Scriptlog\Core\PhpRuntimeSecurityGuard::renderUnavailable();
    }
}

// Lazy PSR-4 backward-compatibility aliases (loads only when old class names are used)
// MUST be registered BEFORE the custom Autoloader to prevent duplicate includes
// when old global class names are referenced but the namespaced version was already loaded.
if (file_exists(__DIR__ . '/autoload-aliases-map.php')) {
    $scriptlogAliasMap = require __DIR__ . '/autoload-aliases-map.php';
    spl_autoload_register(static function ($className) use ($scriptlogAliasMap) {
        if (isset($scriptlogAliasMap[$className])) {
            class_alias($scriptlogAliasMap[$className], $className);
        }
    });
}

/**
 * Early page-cache serve (F11).
 *
 * A cache hit needs a CSP nonce, a session CSRF token and the security headers
 * - not the config, cipher key, 230 utilities, DAOs, i18n or dispatcher that
 * the full bootstrap builds. lib/utility/page-cache-bootstrap.php loads only
 * what a hit uses and exits; on anything it cannot reproduce exactly it returns
 * false and this file continues with the normal bootstrap. Placed after
 * Composer, Dotenv, the PHP-runtime guard and the alias map so none of them is
 * duplicated (or skipped) on the early path.
 */
if (!function_exists('scriptlog_serve_page_cache_early')
    && is_readable(__DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'page-cache-bootstrap.php')) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR . 'page-cache-bootstrap.php';
}

if (function_exists('scriptlog_serve_page_cache_early')) {
    scriptlog_serve_page_cache_early(APP_ROOT);
}

if (class_exists('Autoloader')) {
    Autoloader::setBaseDir(APP_ROOT);
    // Configure Autoloader paths
    Autoloader::addClassDir(array(
        APP_LIBRARY . DIRECTORY_SEPARATOR . 'core'       . DIRECTORY_SEPARATOR,
        APP_LIBRARY . DIRECTORY_SEPARATOR . 'dao'        . DIRECTORY_SEPARATOR,
        APP_LIBRARY . DIRECTORY_SEPARATOR . 'service'    . DIRECTORY_SEPARATOR,
        APP_LIBRARY . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR,
        APP_LIBRARY . DIRECTORY_SEPARATOR . 'model'      . DIRECTORY_SEPARATOR,
        APP_LIBRARY . DIRECTORY_SEPARATOR . 'handler'    . DIRECTORY_SEPARATOR
    ));
    require __DIR__ . '/core/Bootstrap.php'; // Now load the main class
} else {
    require __DIR__ . '/core/Bootstrap.php';
}

if (!file_exists(APP_ROOT . 'config.php')) {
    if (is_dir(APP_ROOT . 'install')) {
        header("Location: " . APP_PROTOCOL . '://' . APP_HOSTNAME . $basePath . '/install');
        exit();
    }
} else {
    $app = Bootstrap::initialize(APP_ROOT);

    // Note: The Security functions (x_frame_option, etc.) are now called inside Bootstrap::applySecurity()

    // Scheduled posting flip: promote due 'scheduled' posts to 'publish'.
    // Runs before index.php serves the page cache so cached pages cannot hide
    // newly published posts. Throttled to one check per 5 minutes (S3) so
    // steady-state requests pay zero queries. Never fails a request.
    if (isset($app->postDao, $app->configDao, $app->sanitizer) && class_exists('Scriptlog\Service\ScheduledPostService')) {
        try {
            $scheduledPostService = new Scriptlog\Service\ScheduledPostService($app->postDao, $app->configDao, $app->sanitizer);
            $scheduledPostService->publishDuePostsThrottled(
                APP_ROOT . 'public' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'scheduled' . DIRECTORY_SEPARATOR
            );
        } catch (\Throwable $e) {
            error_log('Scheduled post publishing failed: ' . $e->getMessage());
        }
    }
}

// Handle frontend language switch
// SECURITY: never pass request data straight into strtolower(). An array or
// object value (?switch-lang[]=x) raises a TypeError that used to reach the
// Whoops debug handler and disclose credentials. Accept only a scalar string
// that normalises to a two-letter locale code.
$switchLang = isset($_GET['switch-lang']) ? $_GET['switch-lang'] : null;

if (is_string($switchLang)) {
    $langCode = strtolower(trim($switchLang, " \t\n\r\0\x0B"));
    $validLocales = ['en', 'ar', 'zh', 'fr', 'ru', 'es', 'id'];

    if (preg_match('/^[a-z]{2}$/', $langCode) && in_array($langCode, $validLocales, true)) {
        $_SESSION['scriptlog_locale'] = $langCode;
        setcookie('scriptlog_locale', $langCode, time() + (86400 * 365), '/');

        // Redirect to remove switch-lang from URL
        $homePath = ($basePath !== '') ? $basePath . '/' : '/';

        if (!empty($_GET['redirect'])) {
            // H3: allow relative paths only. An absolute URL, protocol-
            // relative URL, or backslash path would turn the language
            // switch into an open redirect for phishing.
            $redirect = urldecode($_GET['redirect']);
            if (strpos($redirect, '/') === 0 && strpos($redirect, '//') !== 0 && strpos($redirect, "\\") === false && preg_match('/^[\x20-\x7E]*$/', $redirect)) {
                header("Location: " . $redirect);
            } else {
                header("Location: " . $homePath);
            }
        } else {
            // Remove switch-lang param and redirect to same page
            $urlParts = parse_url($_SERVER['REQUEST_URI']);
            $path = $urlParts['path'] ?? '/';
            $query = [];
            if (isset($urlParts['query'])) {
                parse_str($urlParts['query'], $query);
                unset($query['switch-lang']);
            }
            $newQuery = !empty($query) ? '?' . http_build_query($query) : '';
            header("Location: " . $path . $newQuery);
        }
        exit();
    }
}
