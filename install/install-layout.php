<?php
/**
 * install-layout.php
 *
 * Layout components and helper functions for the installation process.
 * Standardized to the "Minimalist & Elegant Dashboard" pattern.
 *
 * @category  Installation
 * @package   Scriptlog
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.2
 */

/**
 * install_header()
 *
 * Renders the HTML head and opening body tag.
 * Optimized for mobile-first responsiveness and performance.
 *
 * @param string $stylePath Base path for assets.
 */
function install_header($stylePath)
{
    $stylePath = htmlspecialchars((string) $stylePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="Scriptlog Installation">
    <link href="<?= $stylePath; ?>assets/img/favicon.ico" rel="icon" type="image/x-icon">

    <title>Scriptlog Installation</title>

    <!-- Preconnect for performance -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Theme Initialization -->
    <script>
        (function() {
            var stored = localStorage.getItem('scriptlog_install_theme');
            var theme = stored === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>

    <!-- Minimal UI Assets -->
    <link href="<?= $stylePath; ?>assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= $stylePath; ?>assets/vendor/font-awesome/css/font-awesome.min.css" rel="stylesheet">
    <link href="<?= $stylePath; ?>assets/css/form-validation.css" rel="stylesheet">
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <?php
}

/**
 * install_footer()
 *
 * Renders the site footer and closing body/html tags.
 *
 * @param string $stylePath Base path for assets.
 */
function install_footer($stylePath)
{
    $stylePath = htmlspecialchars((string) $stylePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
    <footer class="my-5 pt-5 text-muted text-center text-small" role="contentinfo">
        <div class="container border-top pt-4">
            <p class="mb-1">&copy;
                <?php
                    $starYear = 2018;
                $thisYear = date("Y");
                echo ($starYear == $thisYear) ? $starYear : "{$starYear} &#8211; {$thisYear}";
                echo " Scriptlog";
                ?>
            </p>

            <ul class="list-inline">
                <li class="list-inline-item"><a href="../LICENSE.md" target="_blank" rel="noopener noreferrer" title="LICENSE.md">License</a></li>
                <li class="list-inline-item">&middot;</li>
                <li class="list-inline-item"><span class="badge badge-light" aria-label="Memory usage"><?= 'Memory: ' . convert_memory_used(memory_get_usage()); ?></span></li>
                <li class="list-inline-item">&middot;</li>
                <li class="list-inline-item"><span class="badge badge-light" aria-label="Page execution time"><?= 'Time: ' . round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]), 4) . 's'; ?></span></li>
                <li class="list-inline-item">&middot;</li>
                <li class="list-inline-item"><a href="../readme.html" target="_blank" rel="noopener noreferrer" title="readme.html">ReadMe</a></li>
            </ul>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="<?= $stylePath; ?>assets/vendor/bootstrap/js/jquery-3.3.1.min.js"></script>
    <script src="<?= $stylePath; ?>assets/vendor/bootstrap/js/popper.min.js"></script>
    <script src="<?= $stylePath; ?>assets/vendor/bootstrap/js/bootstrap.min.js"></script>
    <script>
        (function() {
            'use strict';
            window.addEventListener('load', function() {
                var forms = document.getElementsByClassName('needs-validation');
                Array.prototype.filter.call(forms, function(form) {
                    form.addEventListener('submit', function(event) {
                        if (form.checkValidity() === false) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                        form.classList.add('was-validated');
                    }, false);
                });
            }, false);
        })();
    </script>
</body>
</html>
    <?php
}

/**
 * check_sisfo()
 *
 * Aggregates system information for the dashboard.
 *
 * @return array
 */
function check_sisfo()
{
    $os = check_os();
    return [
        'PHPVersion' => PHP_VERSION,
        'OS'         => isset($os['Operating_system']) ? $os['Operating_system'] : PHP_OS
    ];
}

/**
 * get_sisfo()
 *
 * Renders the System Environment dashboard.
 * Optimized for responsiveness and accessibility.
 */
function get_sisfo()
{
    $sisfo = check_sisfo();
    $php_passed = version_compare($sisfo['PHPVersion'], '7.4', '>=');
    $web_server = check_web_server();
    $supported_web_servers = ['Apache', 'LiteSpeed', 'nginx', 'Microsoft-IIS', 'Caddy', 'lighttpd', 'Hiawatha', 'Tengine', 'openresty'];
    $server_success = in_array($web_server['WebServer'], $supported_web_servers, true)
        || strpos($web_server['WebServer'], 'Hiawatha v') === 0;
    ?>
<div class="dashboard-section mb-5" role="region" aria-labelledby="env-title">
    <h5 id="env-title" class="dashboard-title">System Environment</h5>
    <div class="sys-info-grid">
        <div class="sys-card shadow-soft">
            <div class="sys-label text-muted">PHP Version</div>
            <div class="sys-value <?= $php_passed ? 'text-success' : 'text-danger'; ?>" aria-label="PHP Version: <?= htmlspecialchars((string) $sisfo['PHPVersion'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"><?= htmlspecialchars((string) $sisfo['PHPVersion'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
            <div class="mt-2 small text-muted"><?= $php_passed ? 'Meets requirement' : 'Update PHP'; ?></div>
        </div>

        <div class="sys-card shadow-soft">
            <div class="sys-label text-muted">Operating System</div>
            <div class="sys-value"><?= htmlspecialchars((string) $sisfo['OS'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
            <div class="mt-2 small text-muted">Compatible System</div>
        </div>

        <div class="sys-card shadow-soft">
            <div class="sys-label text-muted">Web Server</div>
            <div class="sys-value <?= $server_success ? 'text-success' : 'text-danger'; ?>"><?= htmlspecialchars((string) $web_server['WebServer'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
            <div class="mt-2 small text-muted"><?= htmlspecialchars((string) $web_server['Version'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
        </div>
    </div>
</div>
    <?php
}

/**
 * required_settings()
 *
 * Renders the PHP Extensions requirements as a sleek, accessible table.
 */
function required_settings()
{
    ?>
<div class="dashboard-section mb-5" role="region" aria-labelledby="ext-title">
    <h5 id="ext-title" class="dashboard-title">PHP Extensions</h5>
    <table class="requirements-table" aria-label="PHP Extensions Requirements">
        <tbody>
            <?php
                $checks = [
                    'PCRE UTF-8' => ['condition' => check_pcre_utf8() !== false],
                    'SPL'        => ['condition' => check_spl_enabled('spl_autoload_register')],
                    'Filters'    => ['condition' => check_filter_enabled()],
                    'Iconv'      => ['condition' => check_iconv_enabled()],
                    'Mbstring'   => ['condition' => check_mbstring_enabled()],
                    'Fileinfo'   => ['condition' => check_fileinfo_enabled()],
                    'Curl'       => ['condition' => check_curl_enabled()],
                    'GD'         => ['condition' => check_gd_enabled()],
                    'OpenSSL'    => ['condition' => check_openssl_enabled()],
                    'PDO MySQL'  => ['condition' => check_pdo_mysql()],
                    'MySQLi'     => ['condition' => check_mysqli_enabled()]
                ];

                foreach ($checks as $label => $check) :
                    ?>
            <tr>
                <td class="py-3"><span class="font-weight-bold text-main" style="letter-spacing: 0.05em;"><?= $label; ?></span></td>
                <td class="text-right py-3">
                    <span class="small font-weight-bold mr-3 <?= $check['condition'] ? 'text-success' : 'text-danger'; ?>" role="status">
                        <?= $check['condition'] ? 'Enabled' : 'Disabled'; ?>
                    </span>
                    <i class="fa <?= $check['condition'] ? 'fa-check-circle text-success' : 'fa-times-circle text-danger'; ?>" aria-hidden="true" title="<?= $check['condition'] ? 'Enabled' : 'Disabled'; ?>"></i>
                </td>
            </tr>
                <?php endforeach; ?>
        </tbody>
    </table>
</div>
    <?php
}

/**
 * check_mod_rewrite()
 *
 * Renders Server Module status with focus on minimalist clarity.
 */
function check_mod_rewrite()
{
    if (true === check_modrewrite()) :
        ?>
    <div class="dashboard-section mb-5">
        <h5 class="dashboard-title">Server Modules</h5>
        <div class="sys-card d-flex justify-content-between align-items-center py-3">
            <div class="sys-value" style="font-size: 0.85rem; letter-spacing: 0.05em;">Apache Mod_Rewrite</div>
            <i class="fa fa-check-circle text-success" aria-hidden="true" title="Enabled"></i>
        </div>
    </div>
        <?php
    endif;
}

/**
 * check_dir_file()
 *
 * Renders the File & Directory Permissions with path-level detail and the
 * outcome of the automatic permission repair performed by the installer.
 *
 * @param array|null $permissionRepair Result from installer_prepare_application_permissions().
 */
function check_dir_file($permissionRepair = null)
{
    ?>
<div class="dashboard-section mb-5" role="region" aria-labelledby="dir-title">
    <h5 id="dir-title" class="dashboard-title">Directories & Permissions</h5>
    <?php
    if (is_array($permissionRepair)) {
        $created = isset($permissionRepair['created']) ? (array) $permissionRepair['created'] : [];
        $repaired = isset($permissionRepair['repaired']) ? (array) $permissionRepair['repaired'] : [];
        $failed = isset($permissionRepair['failed']) ? (array) $permissionRepair['failed'] : [];

        if (!empty($failed)) {
            ?>
    <div class="alert alert-danger py-2 small" role="alert">
        <strong>Automatic permission repair failed for:</strong>
        <code><?= htmlspecialchars(implode(', ', $failed), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></code>
        <div class="mt-1">
            This usually means the web server user does not own these paths.
            Extract the ZIP on the server through File Manager (not on your desktop),
            or ask your host to set ownership to the web server user and directory mode
            <code>775</code> (never <code>777</code>).
        </div>
    </div>
            <?php
        } elseif (!empty($created) || !empty($repaired)) {
            ?>
    <div class="alert alert-success py-2 small" role="status">
        <i class="fa fa-check-circle mr-1" aria-hidden="true"></i>
        Automatic permission repair: <?= count($created); ?> created, <?= count($repaired); ?> repaired.
    </div>
            <?php
        }
    }
    ?>
    <table class="requirements-table" aria-label="Directory Permissions Status">
        <tbody>
            <?php
                $dirs = [
                    'Main Engine' => ['condition' => check_main_dir(), 'path' => 'lib/main.php'],
                    'Load Engine' => ['condition' => check_loader(), 'path' => 'lib/Autoloader.php'],
                    'Root'        => ['condition' => check_application_root(), 'path' => 'config.php / .env'],
                    'Installer'   => ['condition' => check_install_dir(), 'path' => 'install/'],
                    'Logs'        => ['condition' => check_log_dir(), 'path' => 'public/log'],
                    'Cache'       => ['condition' => check_cache_dir(), 'path' => 'public/cache'],
                    'Files'       => ['condition' => check_files_dir(), 'path' => 'public/files'],
                    'File Cache'  => ['condition' => check_file_cache_dir(), 'path' => 'public/files/cache'],
                    'Sessions'    => ['condition' => check_session_dir(), 'path' => 'public/files/cache/sessions'],
                    'Themes'      => ['condition' => check_theme_dir(), 'path' => 'public/themes'],
                    'Plugins'     => ['condition' => check_plugin_dir(), 'path' => 'admin/plugins']
                ];

                foreach ($dirs as $name => $dir) :
                    $is_ok = $dir['condition'];
                    ?>
            <tr>
                <td class="py-3">
                    <div class="font-weight-bold text-main" style="letter-spacing: 0.05em;"><?= $name; ?></div>
                    <code class="xsmall text-muted" aria-label="Path"><?= $dir['path']; ?></code>
                </td>
                <td class="text-right py-3">
                    <span class="small font-weight-bold mr-3 <?= $is_ok ? 'text-success' : 'text-danger'; ?>" role="status">
                        <?= $is_ok ? 'Writable' : 'Read Only'; ?>
                    </span>
                    <i class="fa <?= $is_ok ? 'fa-check-circle text-success' : 'fa-times-circle text-danger'; ?>" aria-hidden="true" title="<?= $is_ok ? 'Writable' : 'Read Only'; ?>"></i>
                </td>
            </tr>
                <?php endforeach; ?>
        </tbody>
    </table>
</div>
    <?php
}

/**
 * are_all_requirements_met()
 *
 * Aggregates all technical checks into a single boolean for gatekeeping.
 *
 * @return bool
 */
function are_all_requirements_met()
{
    $sisfo = check_sisfo();
    $php_passed = version_compare($sisfo['PHPVersion'], '7.4', '>=');

    $ext_checks = [
        check_pcre_utf8() !== false,
        check_spl_enabled('spl_autoload_register'),
        check_filter_enabled(),
        check_iconv_enabled(),
        check_mbstring_enabled(),
        check_fileinfo_enabled(),
        check_curl_enabled(),
        check_gd_enabled(),
        check_openssl_enabled(),
        check_pdo_mysql(),
        check_mysqli_enabled(),
        check_uri_determination()
    ];

    $dirs_passed = (
        check_main_dir() &&
        check_loader() &&
        check_application_root() &&
        check_install_dir() &&
        check_log_dir() &&
        check_cache_dir() &&
        check_files_dir() &&
        check_file_cache_dir() &&
        check_session_dir() &&
        check_theme_dir() &&
        check_plugin_dir()
    );

    foreach ($ext_checks as $check) {
        if ($check === false) {
            return false;
        }
    }

    return ($php_passed && $dirs_passed);
}
