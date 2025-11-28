<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'organizer' || ($_SESSION['status'] ?? '') !== 'approved') {
    exit("Your Organizer account status is " . strtoupper($_SESSION['status'] ?? 'pending') . ". You must be approved by the admin to manage events.");
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';

// --- ACTION HANDLING: DELETE EVENT ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $event_id = (int)sanitizeInput($_POST['event_id']);

    try {
        $stmt = $db->prepare("DELETE FROM events WHERE id = ? AND organizer_id = ?");
        $stmt->execute([$event_id, $organizer_id]);
        
        if ($stmt->rowCount() > 0) {
            $_SESSION['success_message'] = "Event successfully deleted.";
        } else {
            $_SESSION['error_message'] = "Deletion failed: Event not found or access denied.";
        }
        header("Location: manage_my_events.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Failed to delete event: " . $e->getMessage();
        header("Location: manage_my_events.php");
        exit();
    }
}

// --- FETCH EVENTS ---
$sql = "
    SELECT 
        e.id, e.title, e.event_date, e.status, e.category, e.max_participants, e.image_url,
        (SELECT COUNT(r.id) FROM event_registrations r WHERE r.event_id = e.id) AS registered_participants
    FROM 
        events e
    WHERE 
        e.organizer_id = ?
    ORDER BY 
        e.event_date DESC
";

try {
    $stmt = $db->prepare($sql);
    $stmt->execute([$organizer_id]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Error fetching your events: " . $e->getMessage();
    $events = [];
}

if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

function getStatusClass($status) {
    switch (strtolower($status)) {
        case 'pending': return 'status-pending';
        case 'approved': return 'status-approved';
        case 'rejected': return 'status-rejected';
        default: return 'status-draft';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage My Events - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        .manage-events-container { max-width: 1200px; margin: 0 auto; }
        .events-list-table { width: 100%; border-collapse: separate; border-spacing: 0 10px; background-color: #fff; border-radius: 10px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); }
        .events-list-table th, .events-list-table td { padding: 15px 20px; text-align: left; border-bottom: 1px solid #f0f0f0; font-size: 15px; }
        .events-list-table th { background-color: #f7f9fc; color: #555; text-transform: uppercase; font-size: 13px; }
        .events-list-table tbody tr { box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03); border-radius: 5px; }
        .events-list-table tbody tr:hover { background-color: #f9fbfd; }
        
        .event-title-cell { display: flex; align-items: center; gap: 15px; }
        .event-thumbnail { width: 40px; height: 40px; border-radius: 5px; object-fit: cover; flex-shrink: 0; }
        .event-title-info strong { display: block; font-size: 15px; color: #333; }
        .event-title-info small { color: #777; font-size: 12px; }

        .status-badge { padding: 5px 10px; border-radius: 5px; font-size: 12px; font-weight: 600; text-transform: uppercase; }
        .status-pending { background-color: #fff3e0; color: #ff9800; }
        .status-approved { background-color: #e8f5e9; color: #4caf50; }
        .status-rejected { background-color: #ffcdd2; color: #f44336; }
        .status-draft { background-color: #f0f4ff; color: #6200ea; }

        .action-icon-btn { background: none; border: none; font-size: 18px; cursor: pointer; color: #6200ea; margin-right: 10px; opacity: 0.8; }
        .action-icon-btn:hover { opacity: 1; }
        .action-icon-btn.edit { color: #2196f3; }
        .action-icon-btn.delete { color: #f44336; }
        .btn-create-event { padding: 10px 20px; background-color: #6200ea; color: white; border-radius: 8px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; float: right; margin-bottom: 20px; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="manage-events-container">
                <h1><i class="fas fa-list-alt" style="color:#6200ea; margin-right: 10px;"></i> Manage My Events</h1>
                <p style="color: #777; margin-bottom: 30px;">View the status and manage registrations for your submitted events.</p>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <a href="create_event.php" class="btn-create-event"><i class="fas fa-plus-circle"></i> Submit New Event</a>

                <table class="events-list-table">
                    <thead>
                        <tr>
                            <th style="width: 30%;">Event Title</th>
                            <th style="width: 15%;">Category</th>
                            <th style="width: 15%;">Date</th>
                            <th style="width: 10%;">Status</th>
                            <th style="width: 10%;">Participants</th>
                            <th style="width: 20%;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($events)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 30px; color: #777;">
                                    You have not submitted any events yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($events as $event): ?>
                                <tr>
                                    <td class="event-title-cell">
                                        <img src="<?php echo htmlspecialchars($event['image_url'] ?? '../../frontend/assets/images/default-event.jpg'); ?>" alt="Thumbnail" class="event-thumbnail">
                                        <div class="event-title-info">
                                            <strong><?php echo htmlspecialchars($event['title']); ?></strong>
                                            <small><?php echo date('M d, Y', strtotime($event['event_date'])); ?></small>
                                        </div>
                                    </td>
                                    <td><span class="category-badge" style="background-color: #f0f4ff; color:#6200ea;"><?php echo htmlspecialchars(ucfirst($event['category'])); ?></span></td>
                                    <td><?php echo date('M d, Y', strtotime($event['event_date'])); ?></td>
                                    <td><span class="status-badge <?php echo getStatusClass($event['status']); ?>"><?php echo htmlspecialchars(ucfirst($event['status'])); ?></span></td>
                                    <td><?php echo $event['registered_participants'] . " / " . $event['max_participants']; ?></td>
                                    <td>
                                        <button title="Edit Event" class="action-icon-btn edit"><i class="fas fa-edit"></i></button>
                                        
                                        <?php if ($event['status'] === 'approved'): ?>
                                            <a href="participants.php?event_id=<?php echo $event['id']; ?>" title="View Participants" class="action-icon-btn"><i class="fas fa-users"></i></a>
                                        <?php else: ?>
                                            <button title="View Submission" class="action-icon-btn"><i class="fas fa-eye"></i></button>
                                        <?php endif; ?>
                                        
                                        <form method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to permanently delete this event?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                            <button type="submit" title="Delete Event" class="action-icon-btn delete"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>