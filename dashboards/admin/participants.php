<?php
// Location: dashboards/admin/participants.php

session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

$user_role = getUserRole();
$user_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$event_id = sanitizeInput($_GET['event_id'] ?? null);

// --- ACTION HANDLING: APPROVE/REJECT PARTICIPATION ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['registration_id'])) {
    $reg_id = (int)sanitizeInput($_POST['registration_id']);
    $new_approval_status = sanitizeInput($_POST['status']);
    
    try {
        // Update the approval status for the specific registration
        $stmt = $db->prepare("UPDATE event_registrations SET approval_status = ? WHERE id = ?");
        $stmt->execute([$new_approval_status, $reg_id]);

        $success_message = "Registration ID " . $reg_id . " successfully updated to " . strtoupper($new_approval_status) . ".";
        
        // Log the action (Assuming logAdminAction function exists)
        // logAdminAction($user_id, 'REGISTRATION_APPROVAL', 'Registration ID: ' . $reg_id . ' changed to ' . $new_approval_status);

    } catch (PDOException $e) {
        $error_message = "Action failed: " . $e->getMessage();
    }
    // Redirect to clear POST data and display message
    header("Location: participants.php?event_id=" . $event_id);
    exit();
}

// --- EVENT FETCHING (View Participants) ---
if (!$event_id) {
    $error_message = "No event specified.";
    $event_title = "Error";
    $participants = [];
} else {
    // Admin has universal permission to view any event
    $check_sql = "SELECT title FROM events WHERE id = ?";
    $event_stmt = $db->prepare($check_sql);
    $event_stmt->execute([$event_id]);
    $event_info = $event_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event_info) {
        $error_message = "Event not found.";
        $event_title = "Error";
        $participants = [];
    } else {
        $event_title = htmlspecialchars($event_info['title']);
        
        // Fetch participants for this event, including registration ID
        $sql = "
            SELECT 
                r.id AS registration_id, 
                u.name, u.email, u.phone, u.college, r.registration_date,
                r.payment_status, r.approval_status
            FROM 
                event_registrations r
            JOIN 
                users u ON r.student_id = u.id
            WHERE 
                r.event_id = ?
            ORDER BY 
                r.registration_date DESC
        ";
        
        try {
            $stmt = $db->prepare($sql);
            $stmt->execute([$event_id]);
            $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $error_message = "Error fetching participant data: " . $e->getMessage();
            $participants = [];
        }
    }
}

function getStatusBadgeClass($status) {
    switch (strtolower($status)) {
        case 'paid': 
        case 'approved': return 'badge-success';
        case 'pending': return 'badge-warning';
        case 'rejected': return 'badge-danger';
        default: return 'badge-secondary';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Participants - <?php echo $event_title; ?></title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        .participants-container { max-width: 1200px; margin: 0 auto; }
        .participants-container h1 { font-size: 32px; color: #6200ea; margin-bottom: 5px; }
        .participants-container h2 { font-size: 24px; color: #333; margin-bottom: 25px; }
        .participants-table { width: 100%; border-collapse: separate; border-spacing: 0 10px; background-color: #fff; border-radius: 10px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); }
        .participants-table th, .participants-table td { padding: 15px 20px; text-align: left; border-bottom: 1px solid #f0f0f0; font-size: 15px; }
        .participants-table th { background-color: #f7f9fc; color: #555; text-transform: uppercase; font-size: 13px; }
        .participants-table tbody tr { box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03); border-radius: 5px; }
        .participants-table tbody tr:hover { background-color: #f9fbfd; }
        .status-badge { padding: 5px 10px; border-radius: 5px; font-size: 12px; font-weight: 600; text-transform: uppercase; }
        .badge-warning { background-color: #fff3cd; color: #856404; }
        .badge-success { background-color: #d4edda; color: #155724; }
        .badge-danger { background-color: #f8d7da; color: #721c24; }
        .export-btn { float: right; margin-bottom: 20px; }
        .btn-export { padding: 10px 20px; background-color: #2196f3; color: white; border-radius: 8px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        
        /* NEW ACTION STYLES */
        .action-icon-btn { background: none; border: none; font-size: 18px; cursor: pointer; margin-right: 5px; opacity: 0.8; transition: opacity 0.2s; }
        .action-icon-btn:hover { opacity: 1; }
        .btn-approve-reg { color: #4caf50; }
        .btn-reject-reg { color: #f44336; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="participants-container">
                <h1>Participant Tracking (Admin View)</h1>
                <h2>Event: <?php echo $event_title; ?></h2>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <?php if ($event_id && !$error_message): ?>
                    <div class="export-btn">
                        <a href="export_participants.php?event_id=<?php echo $event_id; ?>" class="btn-export"><i class="fas fa-file-export"></i> Export Participants (XLS)</a>
                    </div>

                    <table class="participants-table">
                        <thead>
                            <tr>
                                <th style="width: 20%;">Name</th>
                                <th style="width: 15%;">Email / Phone</th>
                                <th style="width: 15%;">College</th>
                                <th style="width: 10%;">Payment</th>
                                <th style="width: 15%;">Approval Status</th>
                                <th style="width: 10%;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($participants)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 30px; color: #777;">
                                        No participants have registered for this event yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($participants as $p): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($p['name']); ?></strong></td>
                                        <td>
                                            <?php echo htmlspecialchars($p['email']); ?><br>
                                            <small><?php echo htmlspecialchars($p['phone'] ?? 'N/A'); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($p['college']); ?></td>
                                        <td><span class="status-badge <?php echo getStatusBadgeClass($p['payment_status']); ?>"><?php echo htmlspecialchars(ucfirst($p['payment_status'])); ?></span></td>
                                        <td><span class="status-badge <?php echo getStatusBadgeClass($p['approval_status']); ?>"><?php echo htmlspecialchars(ucfirst($p['approval_status'])); ?></span></td>
                                        <td style="white-space: nowrap;">
                                            <?php if ($p['approval_status'] === 'pending'): ?>
                                                <form method="POST" style="display:inline-block;">
                                                    <input type="hidden" name="registration_id" value="<?php echo $p['registration_id']; ?>">
                                                    <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                                                    <input type="hidden" name="status" value="approved">
                                                    <button type="submit" title="Approve Registration" class="action-icon-btn btn-approve-reg"><i class="fas fa-check-circle"></i></button>
                                                </form>
                                                <form method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to REJECT this registration?');">
                                                    <input type="hidden" name="registration_id" value="<?php echo $p['registration_id']; ?>">
                                                    <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                                                    <input type="hidden" name="status" value="rejected">
                                                    <button type="submit" title="Reject Registration" class="action-icon-btn btn-reject-reg"><i class="fas fa-times-circle"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>