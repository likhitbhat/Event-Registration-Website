<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';
require_once '../../includes/send_mail_utility.php'; // <--- NEW INCLUDE

// Set header for JSON response
header('Content-Type: application/json');

// --- SECURITY CHECK (CRITICAL) ---
$is_admin_or_organizer = (isLoggedIn() && (getUserRole() === 'admin' || (getUserRole() === 'organizer' && $_SESSION['status'] === 'approved')));

if (!$is_admin_or_organizer) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

// --- INSTANTIATE DATABASE CONNECTION ---
$database = new Database();
$db = $database->getConnection();

if (!$db) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit();
}
// ----------------------------------------------

// --- ACTION: SEND EMAIL ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_email') {
    
    // 1. Sanitize Inputs
    $title = sanitizeInput($_POST['title']);
    $message = sanitizeInput($_POST['message']);
    $audience = sanitizeInput($_POST['target_audience']);
    
    // 2. Determine Target Emails
    $email_list = [];
    $user_sql = "SELECT email FROM users WHERE 1=1 AND status = 'approved'"; 

    if ($audience === 'students') {
        $user_sql .= " AND role = 'student'";
    } elseif ($audience === 'organizers') {
        $user_sql .= " AND role = 'organizer'";
    } 

    try {
        $emails_stmt = $db->query($user_sql);
        $email_list = $emails_stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error fetching audience.']);
        exit;
    }
    // 3. EXECUTE SENDING USING PHPMailer UTILITY
    $send_result = sendBulkEmail($email_list, "[FESdmIT] " . $title, $message);

    // 4. Final Response and LOGGING FIX
    if ($send_result['success']) {
        
        // --- NEW LOGGING CODE ---
        try {
            $log_message = "Bulk announcement sent (Success Count: {$send_result['count']}) to audience: {$audience}. Title: {$title}";
            
            // Insert log into system_audit_logs table
            $log_stmt = $db->prepare("
                INSERT INTO system_audit_logs (user_id, action_type, log_message, severity) 
                VALUES (?, 'OTHER', ?, 'INFO')
            ");
            // Note: We use 'OTHER' as the specific 'BULK_COMMUNICATION' action_type isn't defined, but 'INFO' is correct.
            $log_stmt->execute([$_SESSION['user_id'], $log_message]);
        } catch (PDOException $log_e) {
            // Log failure silently, as the email send was already successful
            error_log("Failed to insert audit log for email send: " . $log_e->getMessage());
        }
        // --- END NEW LOGGING CODE ---


        echo json_encode([
            'success' => true, 
            'message' => "Campaign sent successfully!",
            'sent_count' => $send_result['count']
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => "Email failed to send. Check SMTP settings. Error: " . $send_result['message']
        ]);
    }

    exit;
}

// Default error response for non-POST requests
echo json_encode(['success' => false, 'message' => 'Invalid API method or required data missing.']);
?>