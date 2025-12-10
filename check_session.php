<?php
// API endpoint to check if user session is still valid
// Used by JavaScript to detect stale cached pages after logout

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');

session_start();

// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']) ? true : false;

// Return JSON response
echo json_encode([
    'logged_in' => $is_logged_in,
    'user_id' => $is_logged_in ? $_SESSION['user_id'] : null,
    'user_role' => $is_logged_in ? ($_SESSION['user_role'] ?? null) : null
]);

exit();
?>
