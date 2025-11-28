<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- 1. Session Security Check ---
if (!isLoggedIn() || getUserRole() !== 'organizer') {
    header("Location: ../../login.php");
    exit();
}

$organizer_id = $_SESSION['user_id'];
$organizer_name = $_SESSION['user_name'];
$database = new Database();
$db = $database->getConnection();

// --- 2. FIX: Self-Repair Missing Status ---
// If 'status' is not in the session, fetch it from the database now
if (!isset($_SESSION['status'])) {
    $stmt = $db->prepare("SELECT status FROM users WHERE id = ?");
    $stmt->execute([$organizer_id]);
    $user_status = $stmt->fetchColumn();
    $_SESSION['status'] = $user_status; // Update session
}

// --- 3. FIX: Handle Non-Approved Status (Stop Redirect Loop) ---
if (($_SESSION['status'] ?? '') !== 'approved') {
    // Show a message instead of redirecting to login
    include '../../frontend/components/sidebar_organizer.php'; 
    echo '<div class="main-content" style="margin-left: 250px; padding: 50px; text-align: center;">';
    echo '<h1 style="color: #ff9800;">Account Pending Approval</h1>';
    echo '<p style="font-size: 18px; color: #555; margin-top: 20px;">Your organizer account is currently <strong>' . htmlspecialchars($_SESSION['status']) . '</strong>.</p>';
    echo '<p>Please wait for the Administrator to approve your account before you can manage events.</p>';
    echo '<a href="../../logout.php" style="display: inline-block; margin-top: 20px; padding: 10px 20px; background: #6200ea; color: white; text-decoration: none; border-radius: 5px;">Logout</a>';
    echo '</div>';
    exit();
}

// --- 4. Normal Dashboard Logic ---
$error_message = '';

// --- FETCH ORGANIZER STATS ---
$stats = [
    'total_events' => 0,
    'pending_approval' => 0,
    'total_participants' => 0,
    'events_live' => 0,
];

try {
    // 1. Total Events Created
    $stmt = $db->prepare("SELECT COUNT(id) FROM events WHERE organizer_id = ?");
    $stmt->execute([$organizer_id]);
    $stats['total_events'] = $stmt->fetchColumn();

    // 2. Events Pending Approval
    $stmt = $db->prepare("SELECT COUNT(id) FROM events WHERE organizer_id = ? AND status IN ('draft', 'pending')");
    $stmt->execute([$organizer_id]);
    $stats['pending_approval'] = $stmt->fetchColumn();
    
    // 3. Total Participants (in all approved events this organizer runs)
    $stmt = $db->prepare("
        SELECT COUNT(r.id) 
        FROM event_registrations r
        JOIN events e ON r.event_id = e.id
        WHERE e.organizer_id = ? AND e.status = 'approved' AND r.payment_status IN ('paid', 'approved')
    ");
    $stmt->execute([$organizer_id]);
    $stats['total_participants'] = $stmt->fetchColumn();

    // 4. Events Currently Live (Upcoming)
    $stmt = $db->prepare("SELECT COUNT(id) FROM events WHERE organizer_id = ? AND status = 'approved' AND event_date >= CURDATE()");
    $stmt->execute([$organizer_id]);
    $stats['events_live'] = $stmt->fetchColumn();
    
} catch (PDOException $e) {
    $error_message = "Error loading statistics: " . $e->getMessage();
}

// --- FETCH QUICK ACTIONS (Recent Participants) ---
$recent_participants = [];
try {
    $stmt = $db->prepare("
        SELECT r.registration_date, u.name AS participant_name, e.title AS event_title
        FROM event_registrations r
        JOIN users u ON r.student_id = u.id
        JOIN events e ON r.event_id = e.id
        WHERE e.organizer_id = ?
        ORDER BY r.registration_date DESC
        LIMIT 5
    ");
    $stmt->execute([$organizer_id]);
    $recent_participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organizer Dashboard - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Reusing Admin/Student Dashboard Styles */
        .dashboard-welcome {
            background: linear-gradient(135deg, #6200ea, #9c27b0); /* Purple gradient */
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }
        
        .dashboard-welcome h1 {
            font-size: 32px;
            margin-bottom: 5px;
            font-weight: 700;
        }
        
        .dashboard-welcome p {
            font-size: 16px;
            opacity: 0.9;
        }

        /* Stats Cards */
        .organizer-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr); 
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card-organizer {
            background-color: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            transition: transform 0.2s;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .stat-value-large {
            font-size: 36px;
            font-weight: 800;
            color: #6200ea;
        }

        .stat-title-small {
            font-size: 14px;
            color: #777;
            margin-top: 5px;
        }
        
        .stat-icon {
            font-size: 40px;
            color: #6200ea30; 
        }
        
        .pending-count-tag {
            background-color: #ffb74d; 
            color: #7c4d00;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
            margin-top: 5px;
            display: inline-block;
        }

        /* Action Grid */
        .organizer-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }
        
        .action-card {
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 30px;
            transition: border 0.3s;
            text-decoration: none;
            color: inherit;
            border-bottom: 4px solid transparent;
        }
        
        .action-card:hover {
            border-bottom-color: #6200ea;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
.action-icon-lg {
 font-size: 36px;
color: #6200ea;
 margin-bottom: 15px;
}
        
        .action-card h3 {
            font-size: 20px;
            margin: 0 0 5px 0;
            font-weight: 700;
        }
        
        .action-card p {
            font-size: 14px;
            color: #777;
        }
        
        /* Recent Activity */
        .recent-activity {
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 30px;
            margin-top: 30px;
        }

        .recent-activity h3 {
            font-size: 24px;
            color: #333;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
        }

        .participant-list-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px dashed #eee;
            font-size: 15px;
        }

        .participant-list-item:last-child {
            border-bottom: none;
        }

        .participant-name {
            font-weight: 600;
            color: #333;
        }

        .event-info {
            color: #6200ea;
            font-style: italic;
        }
        
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="dashboard-welcome">
                <h1>Welcome, <?php echo htmlspecialchars($organizer_name); ?>! 👋</h1>
                <p>Welcome to your event control center. Manage submissions and track your audience.</p>
            </div>
            
            <?php if ($error_message): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <div class="organizer-stats-grid">
                <div class="stat-card-organizer">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['total_events']); ?></div>
                        <div class="stat-title-small">Events Created</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
                </div>

                <div class="stat-card-organizer">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['events_live']); ?></div>
                        <div class="stat-title-small">Upcoming Events</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-running"></i></div>
                </div>
                
                <div class="stat-card-organizer">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['total_participants']); ?></div>
                        <div class="stat-title-small">Total Participants</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>
                
                <div class="stat-card-organizer">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['pending_approval']); ?></div>
                        <div class="stat-title-small">Pending Approval</div>
                        <?php if ($stats['pending_approval'] > 0): ?>
                            <span class="pending-count-tag"><?php echo htmlspecialchars($stats['pending_approval']); ?> Events</span>
                        <?php endif; ?>
                    </div>
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                </div>
            </div>

            <h2>Quick Actions</h2>
            <div class="organizer-actions-grid">
                
                <a href="create_event.php" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-calendar-plus"></i></div>
                    <h3>Create New Event</h3>
                    <p>Submit a new event proposal to the Admin team for review.</p>
                </a>
                
                <a href="manage_my_events.php" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-list-alt"></i></div>
                    <h3>Manage My Events</h3>
                    <p>Edit, update, and view statuses for all your submitted events.</p>
                </a>
                
                <a href="participants.php" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-user-friends"></i></div>
                    <h3>View Participants</h3>
                    <p>Track registration numbers and attendance across your events.</p>
                </a>
                
            </div>
            
            <div class="recent-activity">
                <h3>Recent Registrations for Your Events</h3>
                <?php if (empty($recent_participants)): ?>
                    <p style="color: #777; text-align: center; padding: 20px;">No recent participants yet.</p>
                <?php else: ?>
                    <?php foreach ($recent_participants as $p): ?>
                        <div class="participant-list-item">
                            <span class="participant-name"><?php echo htmlspecialchars($p['participant_name']); ?></span>
                            <span>registered for <strong class="event-info"><?php echo htmlspecialchars($p['event_title']); ?></strong></span>
                            <span style="color: #999;"><?php echo date('M j, h:i A', strtotime($p['registration_date'])); ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>