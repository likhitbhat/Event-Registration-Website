<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'organizer' || ($_SESSION['status'] ?? '') !== 'approved') {
    exit('Unauthorized Access: You must be an approved organizer to generate reports.');
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();

// --- GET FORM PARAMETERS ---
$event_id = sanitizeInput($_REQUEST['event_id'] ?? 'all');
$report_type = sanitizeInput($_REQUEST['report_type'] ?? 'participants_list');
$format = strtolower(sanitizeInput($_REQUEST['format'] ?? 'csv'));
$from_date = sanitizeInput($_REQUEST['from_date'] ?? null);
$to_date = sanitizeInput($_REQUEST['to_date'] ?? null);
$fields = $_REQUEST['fields'] ?? ['name', 'email', 'registration_date', 'payment_status']; 

// Ensure fields is an array
if (!is_array($fields)) {
    $fields = explode(',', $fields);
}

// --- Report Generation Logic ---
$filename_base = "report_" . $report_type . "_" . date('Ymd_His');

try {
    if ($report_type === 'participants_list') {
        // --- 1. Build SQL Query for Participants List ---
        $sql = "
            SELECT 
                u.name AS student_name,
                u.email AS student_email,
                u.phone AS student_phone,
                u.college AS student_college,
                e.title AS event_title,
                e.event_date,
                e.registration_fee,
                r.registration_date,
                r.payment_status,
                r.approval_status
            FROM 
                event_registrations r
            JOIN 
                users u ON r.student_id = u.id
            JOIN 
                events e ON r.event_id = e.id
            WHERE 
                e.organizer_id = ? 
        ";
        $params = [$organizer_id];

        if ($event_id !== 'all') {
            $sql .= " AND e.id = ?";
            $params[] = $event_id;
        }
        if ($from_date) {
            $sql .= " AND r.registration_date >= ?";
            $params[] = $from_date . " 00:00:00"; // Include start of day
        }
        if ($to_date) {
            $sql .= " AND r.registration_date <= ?";
            $params[] = $to_date . " 23:59:59"; // Include end of day
        }
        
        $sql .= " ORDER BY r.registration_date ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $participants_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // --- 2. Define Headers & Content ---
        $header_map = [
            'name' => 'Participant Name',
            'email' => 'Email',
            'phone' => 'Phone',
            'college' => 'College',
            'event_title' => 'Event Title', 
            'event_date' => 'Event Date',
            'registration_date' => 'Registration Date',
            'payment_status' => 'Payment Status',
            'approval_status' => 'Approval Status',
            'registration_fee' => 'Event Fee'
        ];
        
        $headers_output = [];
        $selected_fields = [];
        
        // Define the order of fields to output
        $allowed_fields = ['name', 'email', 'phone', 'college', 'event_title', 'event_date', 'registration_date', 'payment_status', 'approval_status', 'registration_fee'];
        
        foreach ($allowed_fields as $field) {
            if (in_array($field, $fields)) {
                $headers_output[] = $header_map[$field];
                $selected_fields[] = $field; 
            }
        }

        // --- 3. Output Report (CSV/XLS) ---
        if ($format === 'csv' || $format === 'excel') {
            // Set headers for file download
            header('Content-Type: application/vnd.ms-excel');
            header('Content-Disposition: attachment; filename="' . $filename_base . '.xls"'); // Use .xls for broader Excel compatibility
            header('Pragma: no-cache');
            header('Expires: 0');

            $output = fopen("php://output", "w");
            fputcsv($output, $headers_output, "\t"); // Use tab delimiter for XLS compatibility

            foreach ($participants_data as $row) {
                $data = [];
                foreach ($selected_fields as $field) {
                    $value = '';
                    if ($field === 'name') $value = $row['student_name'];
                    else if ($field === 'email') $value = $row['student_email'];
                    else if ($field === 'phone') $value = $row['student_phone'];
                    else if ($field === 'college') $value = $row['student_college'];
                    else if ($field === 'event_title') $value = $row['event_title'];
                    else if ($field === 'event_date') $value = date('Y-m-d', strtotime($row['event_date']));
                    else if ($field === 'registration_date') $value = date('Y-m-d H:i:s', strtotime($row['registration_date']));
                    else if ($field === 'payment_status') $value = ucwords($row['payment_status']);
                    else if ($field === 'approval_status') $value = ucwords($row['approval_status']);
                    else if ($field === 'registration_fee') $value = $row['registration_fee'];
                    
                    $data[] = $value;
                }
                fputcsv($output, $data, "\t");
            }
            fclose($output);
            exit;

        } else {
            // Handle unimplemented formats
            $_SESSION['error_message'] = "Download format '{$format}' is not yet implemented. Please choose CSV.";
            header("Location: download_reports.php");
            exit();
        }

    } else {
        $_SESSION['error_message'] = "Report type '{$report_type}' is not yet implemented.";
        header("Location: download_reports.php");
        exit();
    }

} catch (PDOException $e) {
    $_SESSION['error_message'] = "Report generation failed due to a database error: " . $e->getMessage();
    error_log("Report Generation DB Error: " . $e->getMessage());
    header("Location: download_reports.php");
    exit();
}
?>