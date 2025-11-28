<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    exit('Unauthorized Access.');
}

$database = new Database();
$db = $database->getConnection();

// --- GET FILTERS (Same as manage_events.php) ---
$status_filter = sanitizeInput($_GET['status'] ?? 'all');
$category_filter = sanitizeInput($_GET['category'] ?? 'all');
$date_filter = sanitizeInput($_GET['date'] ?? '');
$organizer_filter = sanitizeInput($_GET['organizer'] ?? 'all');


// --- 1. BUILD FILTERED QUERY ---
$sql_select = "
    SELECT 
        e.id, e.title, e.description, e.event_date, e.event_time, e.venue, e.registration_fee, e.max_participants, e.status,
        u.name AS organizer_name,
        c.name AS category_name
    FROM 
        events e
    LEFT JOIN
        users u ON e.organizer_id = u.id
    LEFT JOIN
        categories c ON e.category = c.name
    WHERE 1=1
";

$params = [];
$conditions = [];

if ($status_filter !== 'all') {
    $conditions[] = "e.status = ?";
    $params[] = $status_filter;
}
if ($category_filter !== 'all') {
    $conditions[] = "c.name = ?";
    $params[] = $category_filter;
}
if ($date_filter !== '') {
    $conditions[] = "e.event_date = ?";
    $params[] = $date_filter;
}
if ($organizer_filter !== 'all') {
    $conditions[] = "u.name = ?";
    $params[] = $organizer_filter;
}

if (!empty($conditions)) {
    $sql_events = $sql_select . " AND " . implode(' AND ', $conditions) . " ORDER BY e.event_date DESC";
} else {
     $sql_events = $sql_select . " ORDER BY e.event_date DESC";
}

try {
    $stmt = $db->prepare($sql_events);
    $stmt->execute($params);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    exit("Database Error during export: " . $e->getMessage());
}

// --- 2. GENERATE XLS OUTPUT ---

$filename = "FESDMIT_Events_Export_" . date('Ymd_His') . ".xls";

// Set headers to force download as an XLS file
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen("php://output", "w");

// Write header row
$header = ['ID', 'Title', 'Category', 'Date', 'Time', 'Venue', 'Fee', 'Max Participants', 'Status', 'Organizer'];
fputcsv($output, $header, "\t"); 

// Write data rows
foreach ($events as $row) {
    $data = [
        $row['id'],
        $row['title'],
        $row['category_name'],
        $row['event_date'],
        $row['event_time'],
        $row['venue'],
        $row['registration_fee'],
        $row['max_participants'],
        ucwords($row['status']),
        $row['organizer_name']
    ];
    fputcsv($output, $data, "\t");
}

fclose($output);
exit;
?>