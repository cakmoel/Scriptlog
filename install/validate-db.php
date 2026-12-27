<?php

/**
 * validate-db.php
 *
 * AJAX endpoint for database connectivity testing.
 * Part of the Scriptlog installation system hardening.
 */

require dirname(__FILE__) . '/include/settings.php';
require dirname(__FILE__) . '/include/setup.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// 0. Hard Lock: Prevent access if installation is already complete
if (file_exists(__DIR__ . '/../config.php')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Installation is already complete.']);
    exit;
}

// 1. Only POST requests may test credentials
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// 2. CSRF Check (constant-time comparison: plain !== leaks prefix timing)
if (
    empty($_POST['csrf_token'])
    || empty($_SESSION['csrf_token'])
    || !hash_equals((string) $_SESSION['csrf_token'], (string) $_POST['csrf_token'])
) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF validation failed.']);
    exit;
}

// 3. Step gate: database validation requires the wizard beyond step 1
if (!isset($_SESSION['install_step_reached']) || (int) $_SESSION['install_step_reached'] < 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Complete the system requirements step before testing the database.']);
    exit;
}

// 4. Raw credentials: escaping here would break passwords with &, quotes or < >
$dbhost = isset($_POST['db_host']) ? trim((string) $_POST['db_host']) : '';
$dbname = isset($_POST['db_name']) ? trim((string) $_POST['db_name']) : '';
$dbport = isset($_POST['db_port']) ? trim((string) $_POST['db_port']) : '3306';
$dbuser = isset($_POST['db_user']) ? trim((string) $_POST['db_user']) : '';
$dbpass = isset($_POST['db_pass']) ? (string) $_POST['db_pass'] : '';

// 5. Hard Error Validation
if ($dbhost === '' || $dbname === '' || $dbuser === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'All database fields are required.']);
    exit;
}

if (!installer_validate_database_port($dbport)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Port must be a valid number between 1 and 65535.']);
    exit;
}

// 6. Test Connection
try {
    $link = make_connection($dbhost, $dbuser, $dbpass, $dbname, $dbport);

    if ($link) {
        // Unlock Step 4; progress must never move backwards
        $_SESSION['install_step_reached'] = max((int) ($_SESSION['install_step_reached'] ?? 0), 3);
        echo json_encode(['success' => true, 'message' => 'Connection successful! Database is online.']);
        $link->close();
    }
} catch (mysqli_sql_exception $e) {
    $code = (int) $e->getCode();
    if ($code === 1049) {
        $msg = "Database '{$dbname}' not found. Please create it first.";
    } elseif ($code === 1045) {
        $msg = "Access denied for user '{$dbuser}'. Check your password.";
    } elseif ($code === 2002) {
        $msg = "Server '{$dbhost}' not found or unreachable.";
    } else {
        $msg = friendly_mysql_error($code, $e->getMessage(), $dbhost, $dbuser, $dbname);
    }
    echo json_encode(['success' => false, 'message' => $msg]);
} catch (Throwable $e) {
    error_log('Installer database validation failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Connection failed. Please verify the database settings and try again.']);
}
