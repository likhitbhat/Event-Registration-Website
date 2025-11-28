<?php
// Location: dashboards/admin/export_participants.php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    exit('Unauthorized Access.');
}

$user_role = getUserRole();
$user_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$event_id = sanitizeInput($_GET['event_id'] ?? null);

if (!$event_id) {
    exit('Error: No event ID specified.');
}

// Admin has universal permission
$check_sql = "SELECT title FROM events WHERE id = ?";
$check_stmt = $db->prepare($check_sql);
$check_stmt->execute([$event_id]);
$event_info = $check_stmt->fetch(PDO::FETCH_ASSOC);

if (!$event_info) {
    exit('Error: Event not found.');
}

$event_title = str_replace([' ', '/', '\\'], '_', $event_info['title']);

// --- Fetch Participants Data ---
$sql = "
    SELECT 
        u.name, u.email, u.phone, u.college, r.registration_date,
        r.payment_status, r.approval_status
    FROM 
        event_registrations r
    JOIN 
        users u ON r.student_id = u.id
    WHERE 
        r.event_id = ?
    ORDER BY 
        r.registration_date ASC
";

try {
    $stmt = $db->prepare($sql);
    $stmt->execute([$event_id]);
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    exit("Database Error during export: " . $e->getMessage());
}

// --- GENERATE XLS OUTPUT ---
$filename = "Participants_Export_" . $event_title . "_" . date('Ymd') . ".xls";

// Set headers to force download as an XLS file
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen("php://output", "w");

// Write header row
$header = ['Name', 'Email', 'Phone', 'College', 'Payment Status', 'Approval Status', 'Registration Date'];
fputcsv($output, $header, "\t"); 

// Write data rows
foreach ($participants as $row) {
    $data = [
        $row['name'],
        $row['email'],
        $row['phone'],
        $row['college'],
        ucwords($row['payment_status']),
        ucwords($row['approval_status']),
        date('Y-m-d H:i:s', strtotime($row['registration_date']))
    ];
    fputcsv($output, $data, "\t");
}

fclose($output);
exit;
?>