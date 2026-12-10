<?php
header('Content-Type: application/json');

require_once __DIR__ . '/lib/main.php';

$post_id = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

if ($post_id <= 0) {
    echo json_encode([]);
    exit;
}

try {
    $comments = fetch_comments($post_id, $offset);
} catch (Throwable $e) {
    // Never leak a non-JSON response (fatal error body) to the comment feed
    // consumer; an empty batch keeps the lazy UI in its idle state.
    error_log('Error fetching comments: ' . $e->getMessage());
    $comments = [];
}

echo json_encode(is_array($comments) ? $comments : [], JSON_PRETTY_PRINT);
