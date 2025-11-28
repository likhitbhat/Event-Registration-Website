<?php
session_start();
// Go up two levels to the root/backend directory
require_once '../../backend/db_connection.php'; 
require_once '../../includes/functions.php';

// Set header for JSON response before any output
header('Content-Type: application/json');

// --- SECURITY CHECK (CRITICAL) ---
// 1. Check if user is logged in
// 2. Check if the user is an Admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized access. You must be an Admin.']);
    exit();
}

// --- DATABASE CONNECTION ---
// FIX: Instantiate and connect the database correctly
$database = new Database();
$db = $database->getConnection();
// If connection fails, getConnection() usually handles the error, but we'll check the result
if (!$db) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed.']);
    exit();
}
// -----------------------------

$user_id = sanitizeInput($_GET['user_id'] ?? null);

$response = [
    'events_created' => [],
    'events_registered' => [],
    'error' => null
];

if (!$user_id) {
    $response['error'] = 'No user ID provided.';
    http_response_code(400); // Bad Request
    echo json_encode($response);
    exit();
}

try {
    // 1. Check User Role
    $role_stmt = $db->prepare("SELECT role FROM users WHERE id = ?");
    $role_stmt->execute([$user_id]);
    $user_role = $role_stmt->fetchColumn();

    // 2. Fetch Events Created/Organized (for Organizers/Admins)
    if ($user_role === 'organizer' || $user_role === 'admin') {
        $created_sql = "
            SELECT id, title, status, event_date, category 
            FROM events 
            WHERE organizer_id = ?
            ORDER BY event_date DESC
        ";
        $created_stmt = $db->prepare($created_sql);
        $created_stmt->execute([$user_id]);
        $response['events_created'] = $created_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // 3. Fetch Events Registered (for Students/Organizers)
    if ($user_role === 'student' || $user_role === 'organizer') {
        $registered_sql = "
            SELECT 
                e.title, e.event_date, e.category, r.payment_status, r.approval_status
            FROM 
                event_registrations r
            JOIN 
                events e ON r.event_id = e.id
            WHERE 
                r.student_id = ?
            ORDER BY e.event_date DESC
        ";
        $registered_stmt = $db->prepare($registered_sql);
        $registered_stmt->execute([$user_id]);
        $response['events_registered'] = $registered_stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $response['error'] = 'Database query failed: ' . $e->getMessage();
    http_response_code(500); // Internal Server Error
}

// Final output of collected data
echo json_encode($response);

?>