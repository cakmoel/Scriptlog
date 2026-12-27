<?php
// Clear cache based on PHP version
(version_compare(PHP_VERSION, '7.4', '>=')) ? clearstatcache() : clearstatcache(true);
/**
 * index.php file
 *
 * @category  installation the index.php file
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   0.1
 * @since     Since Release 0.1
 *
 */
// Include necessary files
require dirname(__FILE__) . '/include/settings.php';
require dirname(__FILE__) . '/include/setup.php';
require dirname(__FILE__) . '/install-layout.php';

// Repair/create writable runtime directories before requirement checks.
$permissionRepair = installer_prepare_application_permissions(dirname(__DIR__));

// Initialize variables
$ca = false; // certificate authority
$current_path = current_url();

// 1. Hard Lock: Prevent re-installation if config.php exists
if (file_exists(__DIR__ . '/../config.php')) {
    $base_url = rtrim(setup_base_url($protocol, $server_host), '/') . '/';

    // Output a clean 'Already Installed' dashboard
    install_header($current_path);
    ?>
    <main id="main-content" class="container py-5 fade-in text-center">
        <div class="card border-0 shadow-lg mx-auto" style="max-width: 600px; border-radius: 20px; overflow: hidden;">
            <div class="card-header bg-navy text-white py-4" style="background: #000080;">
                <i class="fa fa-shield fa-3x mb-3 text-chartreuse" aria-hidden="true"></i>
                <h1 class="h4 mb-0">System Already Installed</h1>
            </div>
            <div class="card-body py-5">
                <p class="lead mb-4 text-muted">A configuration file was found. Scriptlog is already set up and secured.</p>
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

// 2. CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 3. Sequential Step Tracking - Initialization
if (!isset($_SESSION['install_step_reached'])) {
    $_SESSION['install_step_reached'] = (are_all_requirements_met()) ? 1 : 0;
}

// 4. Initializations
$generated_prefix = generate_table_prefix(6);
$completed = false;
$errors = [];
$error_step = 0;
$installation_path = current_url();

// 4b. Step Gatekeeper: Prevent bypassing via direct URL or DOM manipulation
$step_to_show = 1;
if (isset($_SESSION['install_step_reached'])) {
    $step_to_show = min($_SESSION['install_step_reached'] + 1, 4);
}

// Ensure requirements are met to move beyond step 1
if (!are_all_requirements_met() && $step_to_show > 1) {
    $step_to_show = 1;
    $_SESSION['install_step_reached'] = 1;
}

// 5. POST Handler with Security Gatekeepers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Check (constant-time comparison)
    $posted_csrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    $session_csrf = isset($_SESSION['csrf_token']) ? (string) $_SESSION['csrf_token'] : '';
    if ($session_csrf === '' || $posted_csrf === '' || !hash_equals($session_csrf, $posted_csrf)) {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden", true, 403);
        exit("CSRF validation failed! Please refresh and try again.");
    }

    // Step Verification: Ensure they reached Step 4 (Account) via Step 3 (Database)
    if (!isset($_SESSION['install_step_reached']) || (int) $_SESSION['install_step_reached'] < 3) {
        header($_SERVER["SERVER_PROTOCOL"] . " 403 Forbidden", true, 403);
        exit("Security Error: You must complete the database configuration before creating an account.");
    }

    // Read raw input; escape only on output. HTML-escaping credentials would
    // alter passwords containing "&", quotes or angle brackets before hashing
    // and connecting to MySQL.
    $dbhost = isset($_POST['db_host']) ? trim((string) $_POST['db_host']) : "";
    $dbname = isset($_POST['db_name']) ? trim((string) $_POST['db_name']) : "";
    $dbport = isset($_POST['db_port']) ? trim((string) $_POST['db_port']) : "";
    $dbpass = isset($_POST['db_pass']) ? (string) $_POST['db_pass'] : "";
    $dbuser = isset($_POST['db_user']) ? trim((string) $_POST['db_user']) : "";
    $username = isset($_POST['user_login']) ? trim((string) $_POST['user_login']) : "";
    $password = isset($_POST['user_pass1']) ? (string) $_POST['user_pass1'] : "";
    $confirm = isset($_POST['user_pass2']) ? (string) $_POST['user_pass2'] : "";
    $email = isset($_POST['user_email']) ? trim((string) $_POST['user_email']) : "";
    $site_language = isset($_POST['site_language']) && installer_is_supported_language((string) $_POST['site_language'])
        ? (string) $_POST['site_language']
        : 'en';

    // Hard-stop Requirement Validation
    if (!are_all_requirements_met()) {
        $error_step = 1;
        $errors['errorSetup'] = "Your server does not meet the minimum requirements. Please fix the items in Step 1.";
    }

    // Validate database credentials
    if (empty($errors) && ($dbhost === '' || $dbname === '' || $dbuser === '' || $dbpass === '')) {
        $error_step = 3;
        $errors['errorSetup'] = "Database settings are missing required fields.";
    }

    // Validate port
    if (empty($errors) && !installer_validate_database_port($dbport)) {
        $error_step = 3;
        $errors['errorSetup'] = "Database port must be a valid number between 1 and 65535.";
    }

    // Validate account details
    if (empty($errors)) {
        if ($username === '' || $password === '' || $email === '') {
            $error_step = 4;
            $errors['errorSetup'] = "Administrator account settings are incomplete.";
        } elseif (!installer_validate_admin_username($username)) {
            $error_step = 4;
            $errors['errorSetup'] = "Username must be 8-20 characters long and contain only alphanumerics, underscores, and dots, with at least one letter.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_step = 4;
            $errors['errorSetup'] = "Please enter a valid email address.";
        } elseif (!installer_validate_admin_password($password, $confirm)) {
            $error_step = 4;
            $errors['errorSetup'] = "Password must be at least 8 characters long and include uppercase, lowercase, numbers, and special characters.";
        }
    }

    // If no errors, proceed with installation
    if (empty($errors)) {
        try {
            $error_step = 3;

            // Generate a secure key
            $key = installation_key(32);

            // Use user-provided prefix or generate random one
            $table_prefix = isset($_POST['tbl_prefix']) ? trim((string) $_POST['tbl_prefix']) : '';
            if ($table_prefix === '' || !installer_validate_table_prefix($table_prefix)) {
                $table_prefix = $generated_prefix;
            }

            // Create database connection
            $link = make_connection($dbhost, $dbuser, $dbpass, $dbname, $dbport);

            if (!check_mysql_version($link, "5.7")) {
                $link->close();
                throw new RuntimeException('MySQL 5.7 or newer is required.');
            }

            // Generate encryption key BEFORE database installation to get the path
            $defuse_key_path = '';
            try {
                $defuse_key_path = generate_defuse_key();
            } catch (Exception $e) {
                error_log("Failed to generate defuse key: " . $e->getMessage());
                $defuse_key_path = dirname(__DIR__) . '/lib/utility/.lts/lts.php';
            }

            install_database_table($link, $protocol, $server_host, $username, $password, $email, $key, $table_prefix, $site_language, $defuse_key_path, $dbhost);

            $_SESSION['install'] = true;
            $_SESSION['token'] = $key;

            // Write configuration file - system generates encryption key automatically outside web root
            $error_step = 4;
            $configResult = write_config_file($protocol, $server_host, $dbhost, $dbpass, $dbuser, $dbname, $dbport, $email, $key, $ca, $table_prefix, $defuse_key_path);

            if (!$configResult) {
                $errors['errorSetup'] = "Failed to create configuration files. Please check file permissions.";
            } else {
                # Generate server config file based on web server
                $server_config = generate_server_config();
                $_SESSION['server_config'] = $server_config;

                $completed = true;
                header("Location: " . current_url() . "finish.php?status=success&token=" . rawurlencode($key), true, 302);
                exit;
            }
        } catch (RuntimeException $e) {
            $errors['errorSetup'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Installation failed: ' . $e->getMessage());
            $errors['errorSetup'] = "Installation failed unexpectedly. Please check the server error log and try again.";
        }
    }
}

// Display installation form
install_header($current_path);
?>

<!-- Theme Toggle Button -->
<div class="theme-toggle-wrap">
    <button type="button" class="theme-btn" id="themeToggle" title="Toggle Dark/Light Mode" aria-label="Toggle dark mode" aria-pressed="false">
        <i class="fa fa-moon-o" id="themeIcon" aria-hidden="true"></i>
    </button>
</div>

<main id="main-content" class="container py-5 fade-in">
    <div class="text-center mb-5">
        <div class="install-icon-wrap">
            <img class="install-icon" src="<?= htmlspecialchars($current_path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>assets/img/icon612x612.png" alt="Scriptlog Logo">
        </div>
        <h1 class="h2 mb-1 font-weight-bold">Scriptlog</h1>
        <p class="text-muted small-caps">Installation Management System</p>
    </div>

    <!-- Step Indicator -->
    <ol class="step-container mx-auto" aria-label="Installation progress" style="max-width: 800px;">
        <li class="step-item active" id="step-marker-1" aria-current="step">
            <div class="step-number" aria-hidden="true">1</div>
            <div class="step-label">Requirements</div>
        </li>
        <li class="step-item" id="step-marker-2">
            <div class="step-number" aria-hidden="true">2</div>
            <div class="step-label">Preferences</div>
        </li>
        <li class="step-item" id="step-marker-3">
            <div class="step-number" aria-hidden="true">3</div>
            <div class="step-label">Database</div>
        </li>
        <li class="step-item" id="step-marker-4">
            <div class="step-number" aria-hidden="true">4</div>
            <div class="step-label">Account</div>
        </li>
    </ol>

    <div class="row justify-content-center">
        <div class="col-xl-10 col-lg-11">
            <?php if (isset($errors['errorSetup']) && !$completed) : ?>
                <div class="alert alert-danger shadow-sm mb-4 border-0 rounded-lg py-3 px-4 d-flex align-items-center" role="alert" style="background: rgba(220, 38, 38, 0.1); color: var(--danger);">
                    <i class="fa fa-exclamation-triangle fa-lg mr-3" aria-hidden="true"></i>
                    <div>
                        <strong class="d-block">Installation Error</strong>
                        <span class="small"><?= htmlspecialchars((string) $errors['errorSetup'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= htmlspecialchars($installation_path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="needs-validation" id="installForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                <input type="hidden" id="install_step_reached" value="<?= (int) $_SESSION['install_step_reached']; ?>">

                <!-- Step 1: Requirements Dashboard -->
                <div class="install-step" id="step-1">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center">
                                <i class="fa fa-tasks mr-3 text-success fa-lg" aria-hidden="true"></i>
                                <h2 class="h6 mb-0 font-weight-bold">Step 1: System Requirements</h2>
                            </div>
                            <span class="badge badge-success px-3 py-2 rounded-pill">Pre-flight Check</span>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6">
                                    <?= get_sisfo(); ?>
                                    <?= required_settings(); ?>
                                </div>
                                <div class="col-lg-6">
                                    <?php if (strtolower(check_web_server()['WebServer']) != 'nginx') : ?>
                                        <?= check_mod_rewrite(); ?>
                                    <?php endif; ?>
                                    <?= check_dir_file($permissionRepair); ?>
                                </div>
                            </div>

                            <div class="alert alert-info mt-4 border-0" style="background: rgba(0, 0, 128, 0.05); color: var(--primary);">
                                <small><i class="fa fa-info-circle mr-2" aria-hidden="true"></i> If any item above is marked in red, please fix it before proceeding to ensure a stable installation.</small>
                            </div>

                            <div class="text-right mt-5">
                                <?php if (are_all_requirements_met()) : ?>
                                    <button type="button" class="btn btn-primary px-5 shadow-sm" onclick="goToStep(2)">
                                        All Good! Continue <i class="fa fa-chevron-right ml-2" aria-hidden="true"></i>
                                    </button>
                                <?php else : ?>
                                    <button type="button" class="btn btn-secondary px-5 shadow-sm disabled" disabled aria-disabled="true" style="cursor: not-allowed;" title="Please fix requirements to proceed">
                                        Requirements Not Met <i class="fa fa-lock ml-2" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Language & Preferences -->
                <div class="install-step d-none" id="step-2">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header d-flex align-items-center">
                            <i class="fa fa-globe mr-3 text-success fa-lg" aria-hidden="true"></i>
                            <h2 class="h6 mb-0 font-weight-bold">Step 2: Language &amp; Region</h2>
                        </div>
                        <div class="card-body py-5">
                            <div class="row justify-content-center">
                                <div class="col-md-8 text-center">
                                    <h3 class="h4 mb-4"><label for="siteLanguage" class="mb-0">Choose your preferred language</label></h3>
                                    <div class="mb-4">
                                        <select class="form-control form-control-lg text-center" id="siteLanguage" name="site_language" aria-describedby="languageHelp" style="height: 4rem; font-size: 1.25rem; border-width: 2px;">
                                            <option value="en" selected>English (US)</option>
                                            <option value="id">Bahasa Indonesia</option>
                                            <option value="fr">Français</option>
                                            <option value="es">Español</option>
                                            <option value="ru">Русский</option>
                                            <option value="zh">中文</option>
                                            <option value="ar">العربية</option>
                                        </select>
                                    </div>
                                    <p class="text-muted small" id="languageHelp">You can change this later in the settings menu.</p>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between mt-5">
                                <button type="button" class="btn btn-link text-muted font-weight-bold" onclick="goToStep(1)">
                                    <i class="fa fa-chevron-left mr-2" aria-hidden="true"></i> Back to Requirements
                                </button>
                                <button type="button" class="btn btn-primary px-5 shadow-sm" onclick="goToStep(3)">
                                    Next: Database <i class="fa fa-chevron-right ml-2" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Database Settings -->
                <div class="install-step d-none" id="step-3">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header d-flex align-items-center">
                            <i class="fa fa-database mr-3 text-success fa-lg" aria-hidden="true"></i>
                            <h2 class="h6 mb-0 font-weight-bold">Step 3: Database Configuration</h2>
                        </div>
                        <div class="card-body">
                            <div id="dbValidationError" class="alert alert-danger rounded-lg py-3" role="alert" aria-live="assertive" hidden></div>

                            <div class="row">
                                <div class="col-md-9 mb-4">
                                    <label for="databaseHost" class="font-weight-bold">Database Host</label>
                                    <input type="text" class="form-control form-control-lg" id="databaseHost" name="db_host" placeholder="localhost" autocomplete="off" aria-describedby="databaseHostHelp" value="<?= htmlspecialchars($dbhost ?? 'localhost', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" required>
                                    <span class="help-text" id="databaseHostHelp">Standard host is usually "localhost".</span>
                                </div>
                                <div class="col-md-3 mb-4">
                                    <label for="databasePort" class="font-weight-bold">Port</label>
                                    <input type="text" class="form-control form-control-lg" id="databasePort" name="db_port" inputmode="numeric" placeholder="3306" autocomplete="off" aria-describedby="databasePortHelp" value="<?= htmlspecialchars($dbport ?? '3306', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" required>
                                    <span class="help-text" id="databasePortHelp">Default: 3306</span>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="databaseName" class="font-weight-bold">Database Name</label>
                                <input type="text" class="form-control form-control-lg" id="databaseName" name="db_name" placeholder="scriptlog_db" autocomplete="off" aria-describedby="databaseNameHelp" value="<?= htmlspecialchars($dbname ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" required>
                                <span class="help-text" id="databaseNameHelp">Enter the name of your pre-created SQL database.</span>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label for="databaseUser" class="font-weight-bold">Database Username</label>
                                    <input type="text" class="form-control form-control-lg" id="databaseUser" name="db_user" placeholder="db_user" autocomplete="off" value="<?= htmlspecialchars($dbuser ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" required>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label for="databasePass" class="font-weight-bold">Database Password</label>
                                    <input type="password" class="form-control form-control-lg" id="databasePass" name="db_pass" placeholder="••••••••" autocomplete="new-password" required>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="tablePrefix" class="font-weight-bold">Table Prefix</label>
                                <input type="text" class="form-control form-control-lg" id="tablePrefix" name="tbl_prefix" autocomplete="off" aria-describedby="tablePrefixHelp" placeholder="<?= htmlspecialchars($generated_prefix, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" value="<?= htmlspecialchars($generated_prefix, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>">
                                <span class="help-text" id="tablePrefixHelp">For security, we recommend using the generated prefix.</span>
                            </div>

                            <div class="d-flex justify-content-between mt-5">
                                <button type="button" class="btn btn-link text-muted font-weight-bold" onclick="goToStep(2)">
                                    <i class="fa fa-chevron-left mr-2" aria-hidden="true"></i> Back
                                </button>
                                <button type="button" class="btn btn-primary px-5 shadow-sm" id="btn-validate-db" onclick="validateDatabaseStep()">
                                    Next: Account <i class="fa fa-chevron-right ml-2" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="btn btn-primary d-none px-5 shadow-sm" id="btn-next-account" onclick="goToStep(4)">
                                    Continue to Account <i class="fa fa-chevron-right ml-2" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 4: Administrator Account -->
                <div class="install-step d-none" id="step-4">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header d-flex align-items-center">
                            <i class="fa fa-user-circle mr-3 text-success fa-lg" aria-hidden="true"></i>
                            <h2 class="h6 mb-0 font-weight-bold">Step 4: Administrator Account</h2>
                        </div>
                        <div class="card-body">
                            <div class="mb-4">
                                <label for="username" class="font-weight-bold">Create Admin Username</label>
                                <input type="text" class="form-control form-control-lg" name="user_login" id="username" placeholder="admin" autocomplete="username" aria-describedby="usernameHelp" value="<?= htmlspecialchars($username ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" required>
                                <span class="help-text" id="usernameHelp">This is what you'll use to log in.</span>
                            </div>

                            <div class="mb-4">
                                <label for="email" class="font-weight-bold">Email Address</label>
                                <input type="email" class="form-control form-control-lg" id="email" name="user_email" placeholder="admin@example.com" autocomplete="email" aria-describedby="emailHelp" value="<?= htmlspecialchars($email ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401); ?>" required>
                                <span class="help-text" id="emailHelp">For recovery and system notifications.</span>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <label for="pass1" class="font-weight-bold">Password</label>
                                    <input type="password" class="form-control form-control-lg" name="user_pass1" id="pass1" placeholder="••••••••" autocomplete="new-password" aria-describedby="passwordHelp" required>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label for="pass2" class="font-weight-bold">Confirm Password</label>
                                    <input type="password" class="form-control form-control-lg" name="user_pass2" id="pass2" placeholder="••••••••" autocomplete="new-password" aria-describedby="passwordHelp" required>
                                </div>
                            </div>

                            <div class="alert alert-info py-3 mb-4 rounded-lg d-flex align-items-center" style="background: var(--info-bg); color: var(--info-color); border: 1px solid var(--info-border);">
                                <i class="fa fa-shield mr-3 fa-lg" aria-hidden="true" style="color: var(--info-icon);"></i>
                                <small id="passwordHelp"><strong>Password Tip:</strong> Strong passwords improve your site security. Aim for 8+ characters with a mix of letters, numbers, and special characters.</small>
                            </div>

                            <input type="hidden" name="setup" value="install">
                            <div class="d-flex justify-content-between mt-5">
                                <button type="button" class="btn btn-link text-muted font-weight-bold" onclick="goToStep(3)">
                                    <i class="fa fa-chevron-left mr-2" aria-hidden="true"></i> Access Database
                                </button>
                                <button type="submit" class="btn btn-success px-5 shadow-sm py-3 text-uppercase">
                                    <i class="fa fa-rocket mr-2" aria-hidden="true"></i> Launch My Blog
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</main>

<script>
const themeBtn = document.getElementById('themeToggle');
const themeIcon = document.getElementById('themeIcon');

themeBtn.addEventListener('click', () => {
    const currentTheme = document.documentElement.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('scriptlog_install_theme', newTheme);
    updateThemeIcon(newTheme);
});

function updateThemeIcon(theme) {
    const isDark = theme === 'dark';
    themeIcon.className = isDark ? 'fa fa-sun-o' : 'fa fa-moon-o';
    themeBtn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    themeBtn.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
}

updateThemeIcon(document.documentElement.getAttribute('data-theme') || 'light');

function postUpdateStep(step) {
    const csrf = document.querySelector('input[name="csrf_token"]');
    if (!csrf) {
        return;
    }

    const payload = new FormData();
    payload.append('step', String(step));
    payload.append('csrf_token', csrf.value);

    fetch('update-step.php', {
        method: 'POST',
        body: payload,
        headers: { 'Accept': 'application/json' }
    }).then(function(response) {
        return response.json();
    }).catch(function() {
        // Progress sync is best-effort; server-side gates still apply.
    });
}

function goToStep(step) {
    // Client-side Gatekeeper: Prevent skipping steps
    const reachedInput = document.getElementById('install_step_reached');
    let reached = parseInt(reachedInput.value, 10) || 0;

    if (step > reached + 1) {
        alert("Please complete the previous steps first.");
        return;
    }

    // Successfully moving to step
    document.querySelectorAll('.install-step').forEach(el => el.classList.add('d-none'));
    const target = document.getElementById('step-' + step);
    if (target) {
        target.classList.remove('d-none');
        target.classList.add('fade-in');
    }

    // Only the preferences step can be advanced client-side. Database and
    // account progression is unlocked by validate-db.php on the server.
    if (step === 2 && step > reached) {
        reachedInput.value = String(step);
        reached = step;
        postUpdateStep(step);
    }

    document.querySelectorAll('.step-item').forEach(el => {
        el.classList.remove('active', 'completed', 'blocked');
        el.removeAttribute('aria-current');
    });
    for (let i = 1; i <= 4; i++) {
        const marker = document.getElementById('step-marker-' + i);
        if (!marker) continue;
        if (i < step) marker.classList.add('completed');
        if (i === step) {
            marker.classList.add('active');
            marker.setAttribute('aria-current', 'step');
        }
        if (i > reached + 1) marker.classList.add('blocked');
    }

    if (target) {
        const focusable = target.querySelector('input:not([type="hidden"]), select, button:not(.d-none)');
        if (focusable instanceof HTMLElement) {
            focusable.focus({ preventScroll: true });
        }
    }

    window.scrollTo({ top: 0, behavior: 'auto' });
}

function showDbError(message) {
    const box = document.getElementById('dbValidationError');
    if (!box) return;
    box.textContent = message;
    box.hidden = false;
    box.classList.remove('d-none');
}

function clearDbError() {
    const box = document.getElementById('dbValidationError');
    if (!box) return;
    box.textContent = '';
    box.hidden = true;
    box.classList.add('d-none');
}

async function validateDatabaseStep() {
    const btn = document.getElementById('btn-validate-db');
    const originalText = btn.innerHTML;

    clearDbError();

    const host = document.getElementById('databaseHost').value.trim();
    const name = document.getElementById('databaseName').value.trim();
    const user = document.getElementById('databaseUser').value.trim();

    if (!host || !name || !user) {
        showDbError('Database Host, Name, and Username are required.');
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin mr-2" aria-hidden="true"></i> Verifying...';

    const formData = new FormData();
    formData.append('db_host', host);
    formData.append('db_name', name);
    formData.append('db_port', document.getElementById('databasePort').value.trim());
    formData.append('db_user', user);
    formData.append('db_pass', document.getElementById('databasePass').value);
    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

    try {
        const response = await fetch('validate-db.php', {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' }
        });

        let data = null;
        try {
            data = await response.json();
        } catch (parseError) {
            data = null;
        }

        if (data && data.success) {
            document.getElementById('install_step_reached').value = "3";
            btn.classList.add('d-none');
            document.getElementById('btn-next-account').classList.remove('d-none');
            clearDbError();
            goToStep(4);
        } else {
            const message = (data && data.message) ? data.message : 'Could not validate the database connection.';
            showDbError("Database Connection Failed: " + message);
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    } catch (error) {
        showDbError("System Error: Could not reach the validation endpoint.");
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

<?php if (isset($errors['errorSetup'])) : ?>
    document.addEventListener('DOMContentLoaded', function() {
        goToStep(<?= (int) ($error_step ?: $step_to_show); ?>);
    });
<?php else : ?>
    document.addEventListener('DOMContentLoaded', function() {
        goToStep(<?= (int) $step_to_show; ?>);
    });
<?php endif; ?>
</script>



<?php
install_footer($current_path);
ob_end_flush();
