<?php

/**
 * File finish.php
 *
 * @category  installation file -- finish.php
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   0.1
 * @since     Since Release 0.1
 *
 */

require dirname(__FILE__) . '/include/settings.php';
require dirname(__FILE__) . '/include/setup.php';
require dirname(__FILE__) . '/install-layout.php';

$current_path = current_url();
$login_url = setup_base_url($protocol, $server_host) . '/admin/login.php';

$status = isset($_GET['status']) ? (string) $_GET['status'] : '';
$token = isset($_GET['token']) ? (string) $_GET['token'] : '';
$session_token = isset($_SESSION['token']) ? (string) $_SESSION['token'] : '';

$installation_verified = (
    $status === 'success'
    && $token !== ''
    && $session_token !== ''
    && hash_equals($session_token, $token)
);

install_header($current_path);

?>

<main id="main-content" class="container my-5">
    <div class="row justify-content-center">
        <div class="col-md-8 text-center">
            <div class="card shadow-sm border-0 py-5">
                <div class="card-body">
                    <img class="install-icon mb-4" src="<?= htmlspecialchars($current_path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>assets/img/icon612x612.png" alt="Scriptlog Logo">
                    <h1 class="h2 font-weight-bold mb-3">Scriptlog</h1>

                    <?php if (!$installation_verified) : ?>
                        <div class="py-4" role="status">
                            <i class="fa fa-exclamation-circle text-warning fa-4x mb-3" aria-hidden="true"></i>
                            <p class="lead">Oops! Installation is already complete.</p>
                            <p class="text-muted">Redirecting you to the login page...</p>
                            <p class="mb-0">
                                <a href="<?= htmlspecialchars($login_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="btn btn-outline-primary mt-2">
                                    Go to the login page
                                </a>
                            </p>
                        </div>

                        <script>
                        window.setTimeout(function() {
                            window.location.href = <?= json_encode($login_url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                        }, 3000);
                        </script>

                    <?php else : ?>
                        <div class="py-4">
                            <i class="fa fa-check-circle text-success fa-4x mb-3" aria-hidden="true"></i>
                            <h2 class="h3 text-success mb-3">Installation Successful!</h2>
                            <p class="lead mb-4">Your blog is ready to go. You can now log in to the admin panel and start blogging.</p>

                            <?php
                                # Show server-specific instructions
                            if (isset($_SESSION['server_config']) && is_array($_SESSION['server_config']) && $_SESSION['server_config']['web_server'] === 'Nginx') :
                                $nginx_config_path = dirname(__DIR__) . '/nginx-rewrites.conf';
                                ?>
                                <div class="alert alert-warning text-left mt-3 mb-4">
                                    <h2 class="h5"><i class="fa fa-info-circle" aria-hidden="true"></i> Nginx Configuration Required</h2>
                                    <p class="mb-2">Since you're using Nginx, please add this to your Nginx vhost config:</p>
                                    <pre class="bg-light p-3 rounded"><code>include <?= htmlspecialchars($nginx_config_path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>;</code></pre>
                                    <p class="mb-0 text-muted"><small>Then restart Nginx for changes to take effect.</small></p>
                                </div>
                            <?php elseif (isset($_SESSION['server_config']) && is_array($_SESSION['server_config']) && $_SESSION['server_config']['web_server'] === 'Microsoft-IIS') : ?>
                                <div class="alert alert-info text-left mt-3 mb-4">
                                    <h2 class="h5"><i class="fa fa-info-circle" aria-hidden="true"></i> IIS Configuration Note</h2>
                                    <p class="mb-2">A <code>web.config</code> file has been generated automatically for IIS.</p>
                                    <p class="mb-0 text-muted"><small>Ensure the URL Rewrite Module 2.0 and FastCGI Module are installed for proper URL routing.</small></p>
                                </div>
                            <?php endif; ?>

                            <a href="<?= htmlspecialchars($login_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" class="btn btn-success btn-lg shadow-sm px-5">
                                <i class="fa fa-sign-in mr-2" aria-hidden="true"></i> Log In to Dashboard
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php

if ($installation_verified) {
    purge_installation();
}

install_footer($current_path);

?>
