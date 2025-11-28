<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK: Organizer can only view their own events ---
if (!isLoggedIn() || getUserRole() !== 'organizer') {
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

if (!$event_id) {
    $error_message = "No event specified.";
    $event_title = "Error";
    $participants = [];
} else {
    // Check ownership: Organizer must own the event
    $check_sql = "SELECT title FROM events WHERE id = ? AND organizer_id = ?";
    $check_params = [$event_id, $user_id];

    $event_stmt = $db->prepare($check_sql);
    $event_stmt->execute($check_params);
    $event_info = $event_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event_info) {
        $error_message = "Event not found or access denied.";
        $event_title = "Error";
        $participants = [];
    } else {
        $event_title = htmlspecialchars($event_info['title']);
        
        // Fetch participants for this event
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
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="participants-container">
                <h1>Participant Tracking</h1>
                <h2>Event: <?php echo $event_title; ?></h2>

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
                                <th style="width: 25%;">Name</th>
                                <th style="width: 20%;">Email / Phone</th>
                                <th style="width: 20%;">College</th>
                                <th style="width: 15%;">Reg Date</th>
                                <th style="width: 10%;">Payment</th>
                                <th style="width: 10%;">Approval</th>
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
                                        <td><?php echo date('M d, Y', strtotime($p['registration_date'])); ?></td>
                                        <td><span class="status-badge <?php echo getStatusBadgeClass($p['payment_status']); ?>"><?php echo htmlspecialchars(ucfirst($p['payment_status'])); ?></span></td>
                                        <td><span class="status-badge <?php echo getStatusBadgeClass($p['approval_status']); ?>"><?php echo htmlspecialchars(ucfirst($p['approval_status'])); ?></span></td>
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