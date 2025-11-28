<?php
session_start();
require_once 'db_connection.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'organizer' || ($_SESSION['status'] ?? '') !== 'approved') {
    echo json_encode(['error' => 'Unauthorized Access']);
    exit();
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();

$event_id = sanitizeInput($_GET['event_id'] ?? '');

if (empty($event_id)) {
    echo json_encode(['error' => 'Event ID is required.']);
    exit();
}

try {
    // Verify the event belongs to this organizer before fetching participants
    $event_check_stmt = $db->prepare("SELECT id FROM events WHERE id = ? AND organizer_id = ? AND status = 'approved'");
    $event_check_stmt->execute([$event_id, $organizer_id]);
    if (!$event_check_stmt->fetch()) {
        echo json_encode(['error' => 'Event not found or not accessible.']);
        exit();
    }

    $stmt = $db->prepare("
        SELECT u.id AS student_id, u.name AS student_name, u.email AS student_email
        FROM event_registrations er
        JOIN users u ON er.student_id = u.id
        WHERE er.event_id = ? AND er.approval_status = 'approved' AND er.payment_status = 'paid'
        ORDER BY u.name ASC
    ");
    $stmt->execute([$event_id]);
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($participants);

} catch (PDOException $e) {
    error_log("Error fetching participants for certificate: " . $e->getMessage());
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>