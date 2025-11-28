<?php
session_start();
// Relative paths assume this file is in /fesdmit/dashboards/student/
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'student') {
    header("Location: ../../login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['user_name'];

// --- DATABASE CONNECTION ---
$database = new Database();
$db = $database->getConnection();

$event = null;
$error = '';
$success = '';
$is_registered = false;
$event_id = sanitizeInput($_GET['event_id'] ?? null);

// 1. Fetch Event Details and Check Availability
if (!empty($event_id)) {
    try {
        // Fetch event details
        $event_stmt = $db->prepare("SELECT id, title, description, category, event_date, event_time, venue, registration_fee, max_participants, current_participants FROM events WHERE id = ? AND status = 'approved'");
        $event_stmt->execute([$event_id]);
        $event = $event_stmt->fetch(PDO::FETCH_ASSOC);

        if (!$event) {
            $error = "Error: Event not found or not currently open for registration.";
        } else {
            // Check if student is already registered
            $reg_check_stmt = $db->prepare("SELECT id FROM event_registrations WHERE student_id = ? AND event_id = ?");
            $reg_check_stmt->execute([$student_id, $event_id]);
            
            if ($reg_check_stmt->rowCount() > 0) {
                $is_registered = true;
                $success = "You are already registered for this event!";
            }
        }
    } catch (PDOException $e) {
        $error = "Database Error: " . $e->getMessage();
    }
} else {
    $error = "Error: No event specified.";
}

// 2. Handle Registration Submission (POST Request)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$is_registered && $event) {
    if ($event['current_participants'] < $event['max_participants']) {
        try {
            // Begin transaction for safety
            $db->beginTransaction();

            // Insert new registration record
$insert_reg_stmt = $db->prepare("INSERT INTO event_registrations (event_id, student_id, payment_status, payment_amount, approval_status) VALUES (?, ?, 'pending', ?, 'pending')");
$insert_reg_stmt->execute([
    $event['id'],
    $student_id,
    $event['registration_fee']
]);

            // Update participant count in the events table
            $update_event_stmt = $db->prepare("UPDATE events SET current_participants = current_participants + 1 WHERE id = ?");
            $update_event_stmt->execute([$event['id']]);

            $db->commit();
            
            // Registration successful! Determine next action based on fee
            if ($event['registration_fee'] > 0) {
                // Redirect to payment gateway page (next file we will build)
                header("Location: payment_gateway.php?reg_id=" . $db->lastInsertId());
                exit();
            } else {
                $success = "Registration successful! You are confirmed for " . htmlspecialchars($event['title']) . ".";
                $is_registered = true; // Prevents re-submission on refresh
            }

        } catch (PDOException $e) {
            $db->rollBack();
            $error = "Registration failed due to a database error. Please try again. " . $e->getMessage();
        }
    } else {
        $error = "Registration failed: This event is full.";
    }
}

// Function to format the date
function formatDate($date) {
    return date('M j, Y', strtotime($date));
}

// Function to format the time
function formatTime($time) {
    return date('h:i A', strtotime($time));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register for Event - FESdmiT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        .registration-page {
            max-width: 800px;
            margin: 0 auto;
            background: #fff;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }
        
        .registration-page h1 {
            color: #6200ea;
            font-size: 32px;
            border-bottom: 2px solid #eee;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }

        .event-details-section {
            padding: 20px;
            background: #f8f8ff;
            border-radius: 8px;
            margin-bottom: 25px;
            border: 1px solid #e6e9ff;
        }

        .event-details-section h2 {
            font-size: 24px;
            color: #333;
            margin-top: 0;
            margin-bottom: 15px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1px dashed #e9e9e9;
        }

        .detail-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .detail-label {
            font-weight: 600;
            color: #555;
            display: flex;
            align-items: center;
        }

        .detail-label i {
            margin-right: 10px;
            color: #6200ea;
        }

        .detail-value {
            color: #333;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
            text-align: center;
        }

        .alert-error {
            background-color: #fcd7d7;
            color: #dc3545;
            border: 1px solid #feb2b2;
        }

        .alert-success {
            background-color: #d1f7e0;
            color: #28a745;
            border: 1px solid #9ae6b4;
        }

        .register-btn {
            display: block;
            width: 100%;
            padding: 15px;
            background-color: #6200ea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 18px;
            cursor: pointer;
            transition: background-color 0.3s ease;
            margin-top: 20px;
        }

        .register-btn:hover {
            background-color: #4c00b0;
        }
        
        .register-btn.disabled {
            background-color: #ccc;
            cursor: not-allowed;
        }
        
        .fee-warning {
            text-align: center;
            margin-top: 15px;
            font-size: 14px;
            color: #ff9800;
            font-weight: 500;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="registration-page">
                <h1>Event Registration</h1>

                <?php if ($error): ?>
                    <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success; ?></div>
                <?php endif; ?>

                <?php if ($event && !$is_registered): ?>
                    
                    <div class="event-details-section">
                        <h2><?php echo htmlspecialchars($event['title']); ?></h2>
                        <p style="color: #666; margin-bottom: 20px;"><?php echo htmlspecialchars($event['description']); ?></p>

                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-calendar-alt"></i> Date & Time:</span>
                            <span class="detail-value"><?php echo formatDate($event['event_date']) . " @ " . formatTime($event['event_time']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-map-marker-alt"></i> Venue:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($event['venue']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-tags"></i> Category:</span>
                            <span class="detail-value"><?php echo htmlspecialchars(ucfirst($event['category'])); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-users"></i> Seats Available:</span>
                            <?php $available = $event['max_participants'] - $event['current_participants']; ?>
                            <span class="detail-value" style="color: <?php echo $available > 5 ? '#28a745' : '#ff9800'; ?>">
                                <?php echo htmlspecialchars($available); ?> / <?php echo htmlspecialchars($event['max_participants']); ?>
                            </span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label"><i class="fas fa-money-bill-wave"></i> Registration Fee:</span>
                            <span class="detail-value" style="font-weight: 700;">
                                <?php echo ($event['registration_fee'] > 0) ? '₹' . number_format($event['registration_fee'], 2) : 'Free'; ?>
                            </span>
                        </div>
                    </div>
                    
                    <?php 
                    $is_full = $event['current_participants'] >= $event['max_participants'];
                    $button_text = $is_full ? "Event is Full" : "Confirm Registration";
                    $fee_notice = ($event['registration_fee'] > 0) ? 
                        "Note: Clicking 'Confirm Registration' will redirect you to the payment page." : 
                        "Note: Clicking 'Confirm Registration' finalizes your spot.";
                    ?>
                    
                    <form method="POST">
                        <input type="hidden" name="event_id" value="<?php echo htmlspecialchars($event['id']); ?>">
                        <button type="submit" class="register-btn <?php echo $is_full ? 'disabled' : ''; ?>" <?php echo $is_full ? 'disabled' : ''; ?>>
                            <?php echo $button_text; ?>
                        </button>
                    </form>
                    
                    <div class="fee-warning"><?php echo $fee_notice; ?></div>

                <?php elseif ($is_registered): ?>
                    <p style="text-align: center; margin-top: 30px; font-size: 18px; color: #6200ea;">
                        You are all set for this event! Check your status on the <a href="my_registrations.php" style="color: #4c00b0; font-weight: 600;">My Registrations</a> page.
                    </p>
                <?php endif; ?>
                
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>