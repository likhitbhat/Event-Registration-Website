<?php
session_start();
require_once 'db_connection.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

// --- SECURITY CHECK ---
if (!isLoggedIn() || (getUserRole() !== 'organizer' && getUserRole() !== 'admin')) {
    echo json_encode(['error' => 'Unauthorized Access']);
    exit();
}

$database = new Database();
$db = $database->getConnection();
$event_id = sanitizeInput($_GET['event_id'] ?? '');

if (empty($event_id)) {
    echo json_encode(['error' => 'Event ID is required.']);
    exit();
}

try {
    // Fetch participants: Join Users and Event Registrations
    // FIX: Removed "AND r.payment_status = 'paid'" check. 
    // FIX: Removed "AND r.approval_status = 'approved'" if you want to see pending ones too.
    // We now just check if they are registered for this event ID.
    
    $sql = "
        SELECT 
            u.id AS student_id, 
            u.name AS student_name, 
            u.email AS student_email
        FROM event_registrations r
        JOIN users u ON r.student_id = u.id
        WHERE r.event_id = ? 
        ORDER BY u.name ASC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute([$event_id]);
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Return empty array [] if no results, ensuring JSON format is valid
    echo json_encode($participants);

} catch (PDOException $e) {
    // Log error internally but show safe message
    error_log("Error fetching participants: " . $e->getMessage());
    echo json_encode(['error' => 'Database error']);
}
?>