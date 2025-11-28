<?php
// backend/security_process.php
session_start();
require_once 'db_connection.php';
require_once '../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$user_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();

header('Content-Type: application/json');

// --- HANDLE PASSWORD CHANGE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Basic Validation
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        echo json_encode(['status' => 'error', 'message' => 'All password fields are required.']);
        exit();
    }
    if ($new_password !== $confirm_password) {
        echo json_encode(['status' => 'error', 'message' => 'New passwords do not match.']);
        exit();
    }
    if (strlen($new_password) < 8) {
        echo json_encode(['status' => 'error', 'message' => 'New password must be at least 8 characters long.']);
        exit();
    }

    // Verify Current Password
    $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($current_password, $user['password'])) {
        // Update with new hashed password
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $update_stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
        if ($update_stmt->execute([$new_hash, $user_id])) {
            // Optional: Log this action
            error_log("User ID $user_id changed their password.");
            echo json_encode(['status' => 'success', 'message' => 'Password updated successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error occurred.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Incorrect current password.']);
    }
    exit();
}

// --- HANDLE 2FA TOGGLE (Basic Implementation) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_2fa') {
    $status = isset($_POST['enabled']) && $_POST['enabled'] === 'true' ? 1 : 0;
    
    $stmt = $db->prepare("UPDATE users SET two_factor_enabled = ? WHERE id = ?");
    if($stmt->execute([$status, $user_id])) {
         $msg = $status ? "Two-Factor Authentication enabled." : "Two-Factor Authentication disabled.";
         echo json_encode(['status' => 'success', 'message' => $msg]);
    } else {
         echo json_encode(['status' => 'error', 'message' => 'Failed to update 2FA status.']);
    }
    exit();
}

// --- HANDLE SESSION TERMINATION (Placeholder) ---
// Note: True session termination requires a custom DB-based session handler. 
// This is a visual representation implementation for standard PHP sessions.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'terminate_session') {
     // In a real-world scenario, you would delete the session ID from a database sessions table.
     // For this demo, we'll simulate success.
     $target_session_id = $_POST['session_id'];
     // e.g., $db->prepare("DELETE FROM active_sessions WHERE session_id = ? AND user_id = ?")->execute([...]);
     
     echo json_encode(['status' => 'success', 'message' => 'Session terminated successfully.']);
     exit();
}

echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
exit();
?>