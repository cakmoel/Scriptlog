<?php

/**
 * update-step.php
 *
 * POST + CSRF endpoint that records the preferences step in the installer session.
 * Database and account progression are unlocked only by validate-db.php and the
 * final installation POST.
 */

require dirname(__FILE__) . '/include/settings.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// 0. Hard Lock: Prevent access if installation is already complete
if (file_exists(__DIR__ . '/../config.php')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Installation is already complete.']);
    exit;
}

// 1. Only POST state changes are accepted
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// 2. CSRF validation (constant-time)
if (
    empty($_POST['csrf_token'])
    || empty($_SESSION['csrf_token'])
    || !hash_equals((string) $_SESSION['csrf_token'], (string) $_POST['csrf_token'])
) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF validation failed.']);
    exit;
}

// 3. Only step 2 (preferences) is client-recordable
$rawStep = isset($_POST['step']) ? (string) $_POST['step'] : '';
if ($rawStep === '' || !ctype_digit($rawStep)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid step.']);
    exit;
}

$step = (int) $rawStep;

if ($step < 1 || $step > 2) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'This step is controlled by server validation.']);
    exit;
}

$current = isset($_SESSION['install_step_reached']) ? (int) $_SESSION['install_step_reached'] : 0;
if ($step > $current) {
    $_SESSION['install_step_reached'] = $step;
}

echo json_encode(['success' => true, 'step_reached' => (int) $_SESSION['install_step_reached']]);
