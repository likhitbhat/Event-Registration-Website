<?php
session_start();
require_once '../backend/db_connection.php';
require_once '../includes/functions.php';

// Define the directory for uploads (relative to the root of the project)
$UPLOAD_DIR = '../../frontend/assets/uploads/event_posters/';

// Ensure the upload directory exists
if (!is_dir($UPLOAD_DIR)) {
    if (!mkdir($UPLOAD_DIR, 0777, true)) {
        echo json_encode(['success' => false, 'message' => 'Failed to create upload directory. Check permissions.']);
        exit;
    }
}

// --- SECURITY CHECK (CRITICAL) ---
// Only Admin or APPROVED Organizer should be able to upload
$is_admin_or_organizer = (isLoggedIn() && (getUserRole() === 'admin' || (getUserRole() === 'organizer' && $_SESSION['status'] === 'approved')));

if (!$is_admin_or_organizer) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

// Set header for JSON response
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['poster_file'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request or no file submitted.']);
    exit;
}

$file = $_FILES['poster_file'];
$max_size = 5 * 1024 * 1024; // 5 MB limit
$allowed_types = ['image/jpeg', 'image/png', 'application/pdf'];

// --- VALIDATION ---
if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'File upload error: Code ' . $file['error']]);
} elseif ($file['size'] > $max_size) {
    echo json_encode(['success' => false, 'message' => 'File size exceeds 5MB limit.']);
} elseif (!in_array($file['type'], $allowed_types)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type. Only JPEG, PNG, and PDF are allowed.']);
} else {
    // Generate a unique file name to prevent collision and security risks
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $new_filename = uniqid('asset_', true) . '.' . $extension;
    $target_path = $UPLOAD_DIR . $new_filename;

    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        // Success: Return the relative URL of the saved file
        echo json_encode(['success' => true, 'filename' => $new_filename, 'url' => 'frontend/assets/uploads/event_posters/' . $new_filename]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to move uploaded file.']);
    }
}
?>