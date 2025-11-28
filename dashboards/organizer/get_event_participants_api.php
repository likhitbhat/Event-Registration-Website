<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

if (!isLoggedIn() || getUserRole() !== 'organizer') { exit(); }

$database = new Database();
$db = $database->getConnection();
$event_id = sanitizeInput($_GET['event_id'] ?? 0);

$response = [];

if ($event_id) {
    $stmt = $db->prepare("
        SELECT u.id, u.name, u.email 
        FROM event_registrations r 
        JOIN users u ON r.student_id = u.id 
        WHERE r.event_id = ?
    ");
    $stmt->execute([$event_id]);
    $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

header('Content-Type: application/json');
echo json_encode($response);
?>