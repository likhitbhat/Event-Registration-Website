<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'student') {
    header("Location: ../../login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$current_tab = sanitizeInput($_GET['tab'] ?? 'all'); 

// --- CANCELLATION LOGIC (Reusing previous logic) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'cancel') {
    $cancel_reg_id = sanitizeInput($_POST['registration_id']);
    $event_id_to_update = sanitizeInput($_POST['event_id']);
    $cancellation_window = 300; // 5 minutes in seconds (5 * 60)

    try {
        $db->beginTransaction();

        $check_stmt = $db->prepare("
            SELECT registration_date, payment_status 
            FROM event_registrations 
            WHERE id = ? AND student_id = ? AND payment_status != 'paid' AND approval_status = 'pending'
        ");
        $check_stmt->execute([$cancel_reg_id, $student_id]);
        $reg = $check_stmt->fetch(PDO::FETCH_ASSOC);

        if ($reg) {
            $registration_time = strtotime($reg['registration_date']);
            $current_time = time();

            if (($current_time - $registration_time) <= $cancellation_window) {
                // Delete the registration record
                $delete_stmt = $db->prepare("DELETE FROM event_registrations WHERE id = ?");
                $delete_stmt->execute([$cancel_reg_id]);

                // Decrement the participant count
                $update_event_stmt = $db->prepare("UPDATE events SET current_participants = current_participants - 1 WHERE id = ? AND current_participants > 0");
                $update_event_stmt->execute([$event_id_to_update]);
                
                $db->commit();
                $success_message = "Registration successfully cancelled!";
            } else {
                $error_message = "Cancellation failed: The 5-minute window for free/unpaid cancellation has expired.";
                $db->rollBack();
            }
        } else {
            $error_message = "Cancellation failed: Registration not found, already paid, or approved.";
            $db->rollBack();
        }

    } catch (PDOException $e) {
        $db->rollBack();
        $error_message = "Cancellation failed due to a database error: " . $e->getMessage();
    }
}

// --- SQL to fetch all registrations for the current student ---
$sql = "
    SELECT 
        r.registration_date, 
        r.payment_status, 
        r.payment_amount,
        r.approval_status,
        r.id AS registration_id,
        r.event_id AS event_id,
        e.title, 
        e.event_date, 
        e.event_time, 
        e.venue,
        e.category,
        e.registration_fee
    FROM 
        event_registrations r
    JOIN 
        events e ON r.event_id = e.id
    WHERE 
        r.student_id = ?
    ORDER BY 
        e.event_date DESC;
";

try {
    $stmt = $db->prepare($sql);
    $stmt->execute([$student_id]);
    $all_registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message .= (empty($error_message) ? "" : " ") . "Error fetching your registrations: " . $e->getMessage();
}

// --- Status Classification and Filtering Logic ---
$today = date('Y-m-d');
$classified_registrations = [
    'all' => [],
    'upcoming' => [],
    'completed' => [],
    'pending' => [],
    'cancelled' => [],
    'total' => 0,
];

foreach ($all_registrations as $reg) {
    $classified_registrations['total']++;
    $status_data = getDisplayStatus($reg);
    $reg['display_status'] = $status_data;
    $event_date = $reg['event_date'];

    // Classification based on status
    if ($status_data['label'] === 'PENDING APPROVAL' || $status_data['label'] === 'PENDING PAYMENT' || $status_data['label'] === 'PAYMENT FAILED') {
        $classified_registrations['pending'][] = $reg;
    } elseif ($status_data['label'] === 'CONFIRMED' || $status_data['label'] === 'CONFIRMED (Free)') {
        if ($event_date >= $today) {
            $classified_registrations['upcoming'][] = $reg;
        } else {
            $classified_registrations['completed'][] = $reg;
        }
    } elseif ($status_data['label'] === 'REJECTED') {
        $classified_registrations['cancelled'][] = $reg;
    }
    
    $classified_registrations['all'][] = $reg;
}

$registrations_to_display = $classified_registrations[$current_tab];


// --- Helper Functions (Reused) ---
function getDisplayStatus($registration) {
    $fee = (float)$registration['registration_fee'];
    $payment_status = $registration['payment_status'];
    $approval_status = $registration['approval_status'];

    $status = ['label' => 'Unknown', 'class' => 'status-default', 'action' => ''];

    // 1. PENDING ORGANIZER APPROVAL 
    if ($approval_status === 'pending') {
        $status['label'] = 'PENDING APPROVAL';
        $status['class'] = 'status-pending-approval';
        $status['action'] = 'Wait';
        return $status;
    }
    
    // 2. REJECTED BY ORGANIZER
    if ($approval_status === 'rejected') {
        $status['label'] = 'REJECTED';
        $status['class'] = 'status-rejected'; 
        $status['action'] = 'Contact Organizer';
        return $status;
    }

    // 3. PENDING PAYMENT (Only if approved)
    if ($fee > 0 && $payment_status === 'pending' && $approval_status === 'approved') {
        $status['label'] = 'PENDING PAYMENT';
        $status['class'] = 'status-pending-payment';
        $status['action'] = 'Pay Now';
        return $status;
    } 

    // 4. CONFIRMED/PAID
    if ($approval_status === 'approved' && ($payment_status === 'paid' || $fee == 0)) {
        $status['label'] = 'CONFIRMED';
        $status['class'] = 'status-confirmed';
        $status['action'] = 'View Details'; // Changed from View Ticket
        return $status;
    }

    // 5. PAYMENT FAILED 
    if ($payment_status === 'failed') {
        $status['label'] = 'PAYMENT FAILED';
        $status['class'] = 'status-rejected'; 
        $status['action'] = 'Retry Payment';
        return $status;
    }
    
    return $status;
}

function isCancellationAllowed($registration_date, $payment_status, $approval_status) {
    // Only allow if not paid AND approval is pending AND within 5 mins
    if ($payment_status === 'paid' || $approval_status === 'approved') {
        return false;
    }
    
    $registration_time = strtotime($registration_date);
    $current_time = time();
    $cancellation_window = 300; 

    return ($current_time - $registration_time) <= $cancellation_window;
}

function formatDateTime($date, $time) {
    return date('M j, Y @ h:i A', strtotime($date . ' ' . $time));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Registrations - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* [Ensure the custom CSS for reg-summary-cards and event-registration-card is present in dashboard.css] */
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="my-registrations-container">
                <h1 style="font-size: 36px; color: #333; margin-bottom: 5px;">My Registrations</h1>
                <p style="color: #777; margin-bottom: 30px; font-size: 16px;">Manage your event registrations and download tickets</p>

                <div class="reg-summary-cards">
                    <div class="summary-card">
                        <div class="summary-card-value"><?php echo $classified_registrations['total']; ?></div>
                        <div class="summary-card-title">Total Registrations</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-card-value"><?php echo count($classified_registrations['upcoming']); ?></div>
                        <div class="summary-card-title">Upcoming Events</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-card-value"><?php echo count($classified_registrations['completed']); ?></div>
                        <div class="summary-card-title">Completed</div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-card-value"><?php echo count($classified_registrations['pending']); ?></div>
                        <div class="summary-card-title">Pending</div>
                    </div>
                </div>

                <div class="reg-tabs">
                    <a href="?tab=all" class="reg-tab-button <?php echo ($current_tab === 'all') ? 'active' : ''; ?>">
                        All (<?php echo count($classified_registrations['all']); ?>)
                    </a>
                    <a href="?tab=upcoming" class="reg-tab-button <?php echo ($current_tab === 'upcoming') ? 'active' : ''; ?>">
                        Upcoming (<?php echo count($classified_registrations['upcoming']); ?>)
                    </a>
                    <a href="?tab=completed" class="reg-tab-button <?php echo ($current_tab === 'completed') ? 'active' : ''; ?>">
                        Completed (<?php echo count($classified_registrations['completed']); ?>)
                    </a>
                    <a href="?tab=pending" class="reg-tab-button <?php echo ($current_tab === 'pending') ? 'active' : ''; ?>">
                        Pending (<?php echo count($classified_registrations['pending']); ?>)
                    </a>
                    <a href="?tab=cancelled" class="reg-tab-button <?php echo ($current_tab === 'cancelled') ? 'active' : ''; ?>">
                        Cancelled (<?php echo count($classified_registrations['cancelled']); ?>)
                    </a>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-error"><?php echo $error_message; ?></div>
                <?php endif; ?>
                <?php if ($success_message): ?>
                    <div class="alert alert-success"><?php echo $success_message; ?></div>
                <?php endif; ?>

                <div class="registration-list">
                    <?php if (empty($registrations_to_display)): ?>
                        <p style="text-align: center; padding: 50px; background: white; border-radius: 10px; color: #777;">
                            No <?php echo htmlspecialchars($current_tab); ?> registrations found.
                        </p>
                    <?php else: ?>
                        <?php foreach ($registrations_to_display as $reg): 
                            $status = $reg['display_status'];
                            $can_cancel = isCancellationAllowed($reg['registration_date'], $reg['payment_status'], $reg['approval_status']);
                        ?>
                            <div class="event-registration-card">
                                <div class="event-card-details">
                                    <div class="event-card-header">
                                        <h3><?php echo htmlspecialchars($reg['title']); ?></h3>
                                        <span class="event-card-status <?php echo $status['class']; ?>">
                                            <?php echo $status['label']; ?>
                                        </span>
                                    </div>
                                    <span class="event-tag"><?php echo htmlspecialchars(ucfirst($reg['category'])); ?></span>

                                    <div style="display: flex; gap: 40px; margin-top: 15px;">
                                        <div>
                                            <div class="detail-row-item"><i class="fas fa-calendar-alt"></i> <?php echo date('Y-m-d', strtotime($reg['event_date'])); ?></div>
                                            <div class="detail-row-item"><i class="fas fa-clock"></i> <?php echo date('h:i A', strtotime($reg['event_time'])); ?></div>
                                            <div class="detail-row-item"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($reg['venue']); ?></div>
                                        </div>
                                        <div>
                                            <div class="detail-row-item"><i class="fas fa-ticket-alt"></i> Reg ID: <?php echo str_pad($reg['registration_id'], 4, '0', STR_PAD_LEFT); ?></div>
                                            <div class="detail-row-item"><i class="fas fa-money-bill-wave"></i> Fee: <?php echo ($reg['registration_fee'] > 0) ? '₹' . number_format($reg['registration_fee'], 2) : 'Free'; ?></div>
                                            <div class="detail-row-item"><i class="fas fa-user-check"></i> Registered on: <?php echo date('Y-m-d', strtotime($reg['registration_date'])); ?></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="event-card-actions">
                                    <?php if ($status['action'] === 'Pay Now' || $status['action'] === 'Retry Payment'): ?>
                                        <a href="payment_gateway.php?reg_id=<?php echo $reg['registration_id']; ?>" class="action-button btn-primary-purple">
                                            <?php echo ($status['action'] === 'Pay Now') ? 'Pay Now' : 'Retry Payment'; ?>
                                        </a>
                                    <?php elseif ($status['action'] === 'View Details'): ?>
                                        <a href="#" class="action-button btn-primary-purple">View Details</a>
                                        <?php endif; ?>
                                    
                                    <?php if ($can_cancel): ?>
                                        <form method="POST" onsubmit="return confirm('Are you sure you want to cancel? This is only possible in the next 5 mins.')" style="width: 100%;">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="registration_id" value="<?php echo $reg['registration_id']; ?>">
                                            <input type="hidden" name="event_id" value="<?php echo $reg['event_id']; ?>">
                                            <button type="submit" class="action-button btn-secondary-white" style="border-color: #dc3545; color: #dc3545;">Cancel</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>