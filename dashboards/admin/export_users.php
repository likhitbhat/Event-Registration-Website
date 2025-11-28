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

// --- GET FILTERS (Same as manage_users.php) ---
$filter_role = sanitizeInput($_GET['role'] ?? 'all');
$filter_status = sanitizeInput($_GET['status'] ?? 'all');
$filter_date = sanitizeInput($_GET['date'] ?? '');
$admin_id = $_SESSION['user_id'];


// --- 1. BUILD FILTERED QUERY ---
$sql_users = "
    SELECT name, email, role, college, status, created_at
    FROM users
";

$params = [];
$conditions = [];

// Apply filtering based on selected filters
if ($filter_role !== 'all') {
    if ($filter_role === 'pending') {
        $conditions[] = "role = 'organizer' AND status = 'pending'";
    } elseif ($filter_role === 'organizers') {
        $conditions[] = "role = 'organizer' AND status != 'pending'";
    } elseif ($filter_role === 'students') {
        $conditions[] = "role = 'student'";
    } elseif ($filter_role === 'banned') {
        $conditions[] = "status = 'banned'";
    }
}

if ($filter_status !== 'all') {
    $conditions[] = "status = ?";
    $params[] = $filter_status;
}

if ($filter_date) {
    $conditions[] = "DATE(created_at) = ?";
    $params[] = $filter_date;
}

$conditions[] = "id != ?"; // Exclude the admin
$params[] = $admin_id;


if (!empty($conditions)) {
    $sql_users .= " WHERE " . implode(' AND ', $conditions);
}

$sql_users .= " ORDER BY created_at DESC";

try {
    $stmt = $db->prepare($sql_users);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    exit("Database Error during export: " . $e->getMessage());
}

// --- 2. GENERATE XLS OUTPUT (using simple CSV-like format for compatibility) ---

$filename = "FESDMIT_Users_Export_" . date('Ymd_His') . ".xls";

// Set headers to force download as an XLS file
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen("php://output", "w");

// Write header row
$header = ['Name', 'Email', 'Role', 'College', 'Status', 'Registration Date'];
// Use tab (\t) delimiter for simple XLS compatibility
fputcsv($output, $header, "\t"); 

// Write data rows
foreach ($users as $row) {
    $data = [
        $row['name'],
        $row['email'],
        ucwords($row['role']),
        $row['college'],
        ucwords($row['status']),
        date('Y-m-d H:i:s', strtotime($row['created_at']))
    ];
    fputcsv($output, $data, "\t");
}

fclose($output);
exit;
?>