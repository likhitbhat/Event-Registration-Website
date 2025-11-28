<?php
// dashboards/admin/bulk_approve.php (Placeholder)

session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$events_approved = 0;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['event_ids']) && isset($_POST['bulk_action'])) {
    $event_ids = $_POST['event_ids'];
    $bulk_action = sanitizeInput($_POST['bulk_action']);
    
    if (empty($event_ids) || !is_array($event_ids) || !in_array($bulk_action, ['approve', 'reject'])) {
        $error_message = "Invalid selection or action.";
    } else {
        $placeholder = implode(',', array_fill(0, count($event_ids), '?'));
        $new_status = ($bulk_action === 'approve') ? 'approved' : 'rejected';

        try {
            $db->beginTransaction();
            $sql = "UPDATE events SET status = ? WHERE id IN ({$placeholder}) AND status != 'approved'";
            $params = array_merge([$new_status], $event_ids);
            
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $events_approved = $stmt->rowCount();
            $db->commit();

            $_SESSION['success_message'] = "Successfully processed {$events_approved} events. Status set to " . strtoupper($new_status) . ".";
            header("Location: manage_events.php");
            exit();

        } catch (PDOException $e) {
            $db->rollBack();
            $_SESSION['error_message'] = "Bulk action failed: " . $e->getMessage();
            header("Location: manage_events.php");
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Action Handler</title>
</head>
<body>
    <?php if ($error_message): ?>
        <div class="alert alert-error"><?php echo $error_message; ?></div>
    <?php else: ?>
        <p>This script handles bulk actions via POST submission and should redirect automatically.</p>
        <a href="manage_events.php">Return to Event Moderation</a>
    <?php endif; ?>
</body>
</html>