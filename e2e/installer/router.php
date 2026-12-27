<?php

/**
 * Router / front controller for the Playwright installer suite.
 *
 * The PHP built-in server invokes this script for every request. It exists to
 * emulate the shipped .htaccess rules under a configurable application base
 * path, so the same application copy can be exercised both at the document
 * root (http://127.0.0.1:8097/) and in a sub-directory
 * (http://127.0.0.1:8098/weblog/).
 *
 * Configuration (set by playwright.installer.config.ts through webServer.env):
 *   SCRIPTLOG_E2E_BASE  URL path of the application relative to the document
 *                       root. Empty string (or unset) for a root install,
 *                       "/weblog" for a sub-directory install.
 *
 * Behaviour mirrors .htaccess:
 *   - sensitive paths (lib/, public/log/, public/cache/, dotfiles, migrate-*)
 *     are refused;
 *   - requests that map to a real file or directory index are served by the
 *     built-in server unchanged (return false);
 *   - /api/* is forwarded to api/index.php;
 *   - everything else reaches index.php, exactly like the rewrite rules that
 *     send known application prefixes to the front controller.
 *
 * Unlike the generic e2e router (e2e/router.php) this one does not spoof
 * HTTPS: the installer writes the scheme it sees into .env, and the Chromium
 * project used here stores cookies fine over plain HTTP.
 *
 * @category E2E Fixture
 * @package  Scriptlog
 * @license  MIT
 */

if (!defined('APP_PROTOCOL')) {
    define('APP_PROTOCOL', 'http');
}

$base = getenv('SCRIPTLOG_E2E_BASE');
$base = is_string($base) ? rtrim(str_replace('\\', '/', $base), '/') : '';

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : '';
$documentRootReal = realpath($documentRoot);
if ($documentRootReal === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Installer e2e router: document root is not readable.';
    exit;
}
$documentRootReal = rtrim(str_replace('\\', '/', $documentRootReal), '/');

$appRootReal = realpath($documentRootReal . $base);
if ($appRootReal === false) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Installer e2e router: application root not found for base "' . $base . '".';
    exit;
}
$appRootReal = rtrim(str_replace('\\', '/', $appRootReal), '/');

$requestUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
$requestPath = parse_url($requestUri, PHP_URL_PATH);
if (!is_string($requestPath) || $requestPath === '') {
    $requestPath = '/';
}

if ($base !== '') {
    // Requests outside the application base cannot belong to this install.
    if ($requestPath === $base) {
        header('Location: ' . $base . '/', true, 301);
        return true;
    }

    if (strpos($requestPath, $base . '/') !== 0) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo '404 Not Found';
        return true;
    }

    $relativePath = substr($requestPath, strlen($base));
} else {
    $relativePath = $requestPath;
}

if (!is_string($relativePath) || $relativePath === '') {
    $relativePath = '/';
}

/**
 * Refuse the paths .htaccess denies: application internals, runtime state,
 * runtime file caches and dotfiles; plus the CLI-only migration scripts.
 */
$blocked = (
    preg_match('#^/(bin|lib|public/log|public/cache|public/files/cache)(/|$)#i', $relativePath) === 1
    || preg_match('#^/install/migrate-[^/]*\.php$#i', $relativePath) === 1
    || preg_match('#^/\.#', $relativePath) === 1
    || preg_match('#^/(config\.php|composer\.(json|lock)|package(-lock)?\.json)$#i', $relativePath) === 1
    || preg_match('#\.(env|log|sql|sh|bak|old|tmp|swp|ini|dist|example|ratelimit)$#i', $relativePath) === 1
);

if ($blocked) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '403 Forbidden';
    return true;
}

$absolutePath = realpath($appRootReal . $relativePath);

if ($absolutePath !== false && strpos($absolutePath, $appRootReal . '/') === 0) {
    if (is_file($absolutePath)) {
        return false;
    }

    if (is_dir($absolutePath)) {
        // Apache's DirectorySlash redirects a directory request without a
        // trailing slash ("/weblog/install") to the canonical form
        // ("/weblog/install/"). The built-in server would serve index.php
        // while keeping the slash-less URL, and the wizard's relative
        // fetch("update-step.php") would resolve one directory too high.
        if (substr($requestPath, -1) !== '/') {
            $query = parse_url($requestUri, PHP_URL_QUERY);
            $location = $requestPath . '/';
            if (is_string($query) && $query !== '') {
                $location .= '?' . $query;
            }
            header('Location: ' . $location, true, 301);
            return true;
        }

        if (is_file($absolutePath . '/index.html') || is_file($absolutePath . '/index.php')) {
            return false;
        }
    }
}

if (preg_match('#^/api/#i', $relativePath) === 1) {
    require $appRootReal . '/api/index.php';
    return true;
}

require $appRootReal . '/index.php';

return true;
