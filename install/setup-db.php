<?php

(version_compare(PHP_VERSION, '7.4', '>=')) ? clearstatcache() : clearstatcache(true);

/**
 * File setup-db.php
 *
 * Recovery installer used when config.php exists and was created successfully
 * but the database tables have not been installed yet.
 *
 * @category Installation file -- setup-db.php
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  0.2
 * @since    Since Release 0.1
 *
 */
require dirname(__FILE__) . '/include/settings.php';
require dirname(__FILE__) . '/include/setup.php';
require dirname(__FILE__) . '/install-layout.php';

$permissionRepair = installer_prepare_application_permissions(dirname(__DIR__));
$current_path = current_url();

if (!file_exists(__DIR__ . '/../config.php')) {
    header('Location: ' . $current_path, true, 302);
    exit();
}

$set_config = require __DIR__ . '/../config.php';

if (!is_array($set_config) || !isset($set_config['db']) || !is_array($set_config['db'])) {
    install_header($current_path);
    ?>
    <main id="main-content" class="container py-5">
        <div class="alert alert-danger" role="alert">
            <strong>Configuration error:</strong> config.php is not readable or is missing database settings.
        </div>
    </main>
    <?php
    install_footer($current_path);
    exit;
}

$db_config = $set_config['db'];

try {
    $dbconnect = make_connection(
        isset($db_config['host']) ? $db_config['host'] : '',
        isset($db_config['user']) ? $db_config['user'] : '',
        isset($db_config['pass']) ? $db_config['pass'] : '',
        isset($db_config['name']) ? $db_config['name'] : '',
        isset($db_config['port']) ? $db_config['port'] : 3306
    );
} catch (Throwable $e) {
    install_header($current_path);
    ?>
    <main id="main-content" class="container py-5">
        <div class="card border-0 shadow-sm mx-auto" style="max-width: 700px;">
            <div class="card-body">
                <h1 class="h4 font-weight-bold mb-3">Database Connection Failed</h1>
                <div class="alert alert-danger" role="alert">
                    <?= htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                </div>
                <p class="text-muted mb-0">Fix the database credentials in <code>config.php</code> and reload this page.</p>
            </div>
        </div>
    </main>
    <?php
    install_footer($current_path);
    exit;
}

$prefix = isset($db_config['prefix']) ? $db_config['prefix'] : '';

$required_tables = installer_required_tables($prefix);

$all_tables_exist = true;
foreach ($required_tables as $table) {
    if (!check_dbtable($dbconnect, $table)) {
        $all_tables_exist = false;
        break;
    }
}

if ($all_tables_exist) {
    $base_url = rtrim(setup_base_url($protocol, $server_host), '/') . '/';

    install_header($current_path);
    ?>
    <main id="main-content" class="container py-5 fade-in text-center">
        <div class="card border-0 shadow-lg mx-auto" style="max-width: 600px; border-radius: 20px; overflow: hidden;">
            <div class="card-header bg-navy text-white py-4" style="background: #000080;">
                <i class="fa fa-shield fa-3x mb-3 text-chartreuse" aria-hidden="true"></i>
                <h1 class="h4 mb-0">System Already Installed</h1>
            </div>
            <div class="card-body py-5">
                <p class="lead mb-4 text-muted">All database tables were found. Scriptlog is already set up and secured.</p>
                <div class="alert alert-info border-0 mb-4" style="background: rgba(0, 0, 128, 0.05); color: #000080;">
                    <small><i class="fa fa-info-circle mr-2" aria-hidden="true"></i> To re-install, you must manually delete or rename <code>config.php</code> in the root directory.</small>
                </div>
                <a href="<?= htmlspecialchars($base_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="btn btn-primary btn-lg px-5 shadow-sm rounded-pill" style="font-weight: 800; letter-spacing: 1px;">
                    <i class="fa fa-home mr-2" aria-hidden="true"></i> GO TO HOMEPAGE <i class="fa fa-chevron-right ml-2 tiny" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </main>
    <?php
    install_footer($current_path);
    exit;
}

// Tables are incomplete - show the admin account creation form
$install_path = current_url();

// Session-backed CSRF token protecting the admin-account creation POST.
$install_csrf = isset($_SESSION['install_csrf']) ? (string) $_SESSION['install_csrf'] : bin2hex(random_bytes(32));
$_SESSION['install_csrf'] = $install_csrf;

$setup = isset($_POST['setup']) ? (string) $_POST['setup'] : '';
$completed = false;
$errors = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $setup === 'install') {
    $csrf_valid = isset($_POST['csrf_token']) && hash_equals($install_csrf, (string) $_POST['csrf_token']);

    if (!$csrf_valid) {
        $errors['errorInstall'] = 'Invalid or missing security token. Please reload the page and try again.';
    }

    $username = isset($_POST['user_login']) ? trim((string) $_POST['user_login']) : '';
    $password = isset($_POST['user_pass1']) ? (string) $_POST['user_pass1'] : '';
    $confirm = isset($_POST['user_pass2']) ? (string) $_POST['user_pass2'] : '';
    $email = isset($_POST['user_email']) ? trim((string) $_POST['user_email']) : '';

    if ($csrf_valid && empty($errors)) {
        if (!installer_validate_admin_username($username)) {
            $errors['errorInstall'] = 'Username must be 8-20 characters long, contain at least one letter, and use only letters, numbers, underscores and dots.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['errorInstall'] = 'Please enter a valid email address.';
        } elseif (!installer_validate_admin_password($password, $confirm)) {
            $errors['errorInstall'] = 'Password must be at least 8 characters long and include uppercase, lowercase, numbers, and special characters, and match the confirmation.';
        }
    }

    if ($csrf_valid && empty($errors)) {
        if (false === check_application_root() || false === check_install_dir()) {
            $errors['errorInstall'] = 'Permission denied. The application root or install directory is not writable by the web server user. Ask your host to set both directories to 775.';
        } elseif (false === check_php_version()) {
            $errors['errorInstall'] = 'Requires PHP 7.4 or newer.';
        } elseif (false === check_pcre_utf8()) {
            $errors['errorInstall'] = 'PCRE has not been compiled with UTF-8 or Unicode property support.';
        } elseif (false === check_spl_enabled('spl_autoload_register')) {
            $errors['errorInstall'] = 'spl autoload register is either not loaded or compiled in.';
        } elseif (false === check_filter_enabled()) {
            $errors['errorInstall'] = 'The filter extension is either not loaded or compiled in.';
        } elseif (false === check_iconv_enabled()) {
            $errors['errorInstall'] = 'The Iconv extension is not loaded.';
        } elseif (false === check_mbstring_enabled()) {
            $errors['errorInstall'] = 'The Mbstring extension is not loaded.';
        } elseif (false === check_fileinfo_enabled()) {
            $errors['errorInstall'] = 'The Fileinfo extension is not loaded.';
        } elseif (true === check_character_type()) {
            $errors['errorInstall'] = 'The ctype extension is overloading PHP\'s native string functions.';
        } elseif (false === check_gd_enabled()) {
            $errors['errorInstall'] = 'requires GD v2 for the image manipulation.';
        } elseif (false === check_pdo_mysql()) {
            $errors['errorInstall'] = 'requires PDO MySQL enabled.';
        } elseif (false === check_mysqli_enabled()) {
            $errors['errorInstall'] = 'requires MySQLi enabled.';
        } elseif (false === check_uri_determination()) {
            $errors['errorInstall'] = 'Neither $_SERVER[REQUEST_URI], $_SERVER[PHP_SELF] or $_SERVER[PATH_INFO] is available.';
        } elseif (false === check_log_dir()) {
            $errors['errorInstall'] = 'requires log directory writeable.';
        } elseif (false === check_cache_dir()) {
            $errors['errorInstall'] = 'requires cache directory writeable.';
        } elseif (false === check_files_dir()) {
            $errors['errorInstall'] = 'requires files directory writeable.';
        } elseif (false === check_file_cache_dir()) {
            $errors['errorInstall'] = 'requires file cache directory writeable.';
        } elseif (false === check_theme_dir()) {
            $errors['errorInstall'] = 'requires theme directory writeable.';
        } elseif (false === check_plugin_dir()) {
            $errors['errorInstall'] = 'requires plugin directory writeable.';
        } elseif (false === check_session_dir()) {
            $errors['errorInstall'] = 'requires sessions directory writeable.';
        }
    }

    if ($csrf_valid && empty($errors)) {
        // Defense in depth: never mint a new administrator while any user
        // account already exists, even if the table check is bypassed.
        $usersTable = preg_replace('/[^A-Za-z0-9_]/', '', $prefix . 'tbl_users');

        if (is_table_exists($dbconnect, $usersTable)) {
            $existingUsers = $dbconnect->query("SELECT COUNT(*) AS total FROM `" . $usersTable . "`");
            $existingRow = ($existingUsers) ? $existingUsers->fetch_assoc() : null;
            $userTotal = (is_array($existingRow) && isset($existingRow['total'])) ? (int) $existingRow['total'] : 0;

            if ($userTotal > 0) {
                $errors['errorInstall'] = 'An administrator account already exists. Delete or rename config.php to reinstall.';
            }
        }
    }

    if ($csrf_valid && empty($errors)) {
        try {
            // generate installation key
            $key = installation_key(32);

            $_SESSION['install'] = true;
            $_SESSION['token'] = $key;

            if (!check_mysql_version($dbconnect, '5.7')) {
                throw new RuntimeException('MySQL 5.7 or newer is required.');
            }

            // Default site language
            $site_language = 'en';

            // Generate encryption key before database installation
            $defuse_key_path = '';
            try {
                $defuse_key_path = generate_defuse_key();
            } catch (Exception $e) {
                error_log("Failed to generate defuse key: " . $e->getMessage());
                $defuse_key_path = dirname(__DIR__) . '/lib/utility/.lts/lts.php';
            }

            install_database_table(
                $dbconnect,
                $protocol,
                $server_host,
                $username,
                $password,
                $email,
                $key,
                $prefix,
                $site_language,
                $defuse_key_path,
                isset($db_config['host']) ? $db_config['host'] : ''
            );

            $configResult = write_config_file(
                $protocol,
                $server_host,
                isset($db_config['host']) ? $db_config['host'] : '',
                isset($db_config['pass']) ? $db_config['pass'] : '',
                isset($db_config['user']) ? $db_config['user'] : '',
                isset($db_config['name']) ? $db_config['name'] : '',
                isset($db_config['port']) ? $db_config['port'] : 3306,
                $email,
                $key,
                false,
                $prefix,
                $defuse_key_path
            );

            if (!$configResult) {
                throw new RuntimeException('Failed to update configuration files. Please check file permissions.');
            }

            // Generate server config file based on web server
            $server_config = generate_server_config();
            $_SESSION['server_config'] = $server_config;

            $completed = true;
            header('Location: ' . current_url() . 'finish.php?status=success&token=' . rawurlencode($key), true, 302);
            exit;
        } catch (RuntimeException $e) {
            $errors['errorInstall'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Installer recovery failed: ' . $e->getMessage());
            $errors['errorInstall'] = 'Installation failed unexpectedly. Please check the server error log and try again.';
        }
    }
}

install_header($install_path);
?>

<main id="main-content" class="container my-5">
    <div class="text-center mb-5">
      <img class="install-icon" src="<?= htmlspecialchars($install_path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>assets/img/icon612x612.png" alt="Scriptlog Logo">
      <h1 class="h3 font-weight-bold">Scriptlog Installation</h1>
      <p class="text-muted">Database setup already exists. Let's finish the installation.</p>
    </div>

    <div class="row">
      <div class="col-lg-4 order-lg-2 mb-4">
        <div class="card bg-transparent shadow-none border-0">
            <?= get_sisfo(); ?>
            <?= required_settings(); ?>
            <?php if (strtolower(check_web_server()['WebServer']) != 'nginx') : ?>
                <?= check_mod_rewrite(); ?>
            <?php endif; ?>
            <?= check_dir_file($permissionRepair); ?>
        </div>
      </div>

      <div class="col-lg-8 order-lg-1">
        <?php if (isset($errors['errorInstall']) && (!$completed)) : ?>
          <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fa fa-exclamation-triangle mr-2" aria-hidden="true"></i> <?= htmlspecialchars((string) $errors['errorInstall'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
          </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white border-bottom-0 pt-4">
                <h2 class="h4 mb-0 text-primary"><i class="fa fa-user-circle mr-2" aria-hidden="true"></i> Administrator Account</h2>
            </div>
            <div class="card-body">
                <div class="alert alert-success py-2 small shadow-none">
                    <i class="fa fa-check-circle mr-1" aria-hidden="true"></i> <code>config.php</code> found! Please create your administrator account to complete setup.
                </div>

                <form method="post" action="<?= htmlspecialchars($install_path . 'setup-db.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="needs-validation" novalidate>

                  <div class="mb-3">
                    <label for="username" class="font-weight-bold">Username</label>
                    <input type="text" class="form-control" name="user_login" id="username" placeholder="Admin username" autocomplete="username" value="<?= (isset($_POST['user_login'])) ? htmlspecialchars((string) $_POST['user_login'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : ''; ?>" required>
                    <div class="invalid-feedback">Your username is required.</div>
                  </div>

                  <div class="row">
                      <div class="col-md-6 mb-3">
                        <label for="pass1" class="font-weight-bold">Password</label>
                        <input type="password" class="form-control" name="user_pass1" id="pass1" placeholder="Admin password" autocomplete="new-password" aria-describedby="passwordHelp" required>
                        <div class="invalid-feedback">Please enter your password.</div>
                      </div>
                      <div class="col-md-6 mb-3">
                        <label for="pass2" class="font-weight-bold">Confirm Password</label>
                        <input type="password" class="form-control" name="user_pass2" id="pass2" placeholder="Confirm password" autocomplete="new-password" aria-describedby="passwordHelp" required>
                        <div class="invalid-feedback">Please confirm your password.</div>
                      </div>
                  </div>
                  <p class="small text-muted mb-3" id="passwordHelp">8+ characters, including uppercase, lowercase, numbers, and symbols.</p>

                  <div class="mb-4">
                    <label for="email" class="font-weight-bold">Email Address</label>
                    <input type="email" class="form-control" id="email" name="user_email" placeholder="admin@example.com" autocomplete="email" value="<?= (isset($_POST['user_email'])) ? htmlspecialchars((string) $_POST['user_email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : ''; ?>" required>
                    <div class="invalid-feedback">Please enter a valid email address.</div>
                  </div>

                  <hr class="my-4">
                  <input type="hidden" name="setup" value="install">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($install_csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                  <button class="btn btn-success btn-lg btn-block shadow-sm" type="submit">
                      <i class="fa fa-rocket mr-2" aria-hidden="true"></i> Complete Installation
                  </button>
                </form>
            </div>
        </div>
      </div>
    </div>
</main>

    <?php
      install_footer($install_path);
