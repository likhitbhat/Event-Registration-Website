<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK: Ensure user is logged in and is an ADMIN ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    // If not admin, redirect to their home page or login
    if (getUserRole() === 'organizer') {
         header("Location: ../organizer/organizer_dashboard.php");
    } elseif (getUserRole() === 'student') {
         header("Location: ../student/student_dashboard.php");
    } else {
         header("Location: ../../login.php");
    }
    exit();
}

$admin_id = $_SESSION['user_id'];
$admin_name = $_SESSION['user_name'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';

// --- FETCH ADMIN STATS ---
$stats = [
    'total_users' => 0,
    'total_events' => 0,
    'total_participants' => 0,
    'pending_organizers' => 0,
];

try {
    // 1. Total Users (excluding Admin)
    $stmt = $db->prepare("SELECT COUNT(id) FROM users WHERE role != 'admin'");
    $stmt->execute();
    $stats['total_users'] = $stmt->fetchColumn();

    // 2. Total Events
    $stmt = $db->prepare("SELECT COUNT(id) FROM events");
    $stmt->execute();
    $stats['total_events'] = $stmt->fetchColumn();
    
    // 3. Total Participants (FIXED QUERY)
    // We count participants who have paid OR are approved (for free events)
    // The error was caused by checking 'registration_fee' on the registrations table directly.
    $stmt = $db->prepare("SELECT COUNT(id) FROM event_registrations WHERE payment_status = 'paid' OR approval_status = 'approved'");
    $stmt->execute();
    $stats['total_participants'] = $stmt->fetchColumn();

    // 4. Pending Organizer Approvals
    $stmt = $db->prepare("SELECT COUNT(id) FROM users WHERE role = 'organizer' AND status = 'pending'");
    $stmt->execute();
    $stats['pending_organizers'] = $stmt->fetchColumn();
    
} catch (PDOException $e) {
    $error_message = "Error loading system statistics: " . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* --- Styles for Admin Dashboard Home (reusing Organizer styles) --- */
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

        /* Stats Cards - Reusing student/organizer card styles */
        .admin-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr); 
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card-admin {
            background-color: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            transition: transform 0.2s;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .stat-card-admin:hover {
            transform: translateY(-3px);
        }

        .stat-value-large {
            font-size: 36px;
            font-weight: 800;
            color: #333; /* Default dark color for system stats */
        }

        .stat-title-small {
            font-size: 14px;
            color: #777;
            margin-top: 5px;
        }
        
        .stat-icon {
            font-size: 40px;
            color: #6200ea30; /* Light purple */
        }
        
        .pending-count-tag {
            background-color: #ff4d4f; /* Red for alerts/pending */
            color: white;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
            margin-top: 5px;
            display: inline-block;
        }

        /* Action Grid */
        .admin-actions-grid {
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
        
        /* Responsive */
        @media (max-width: 1200px) {
            .admin-stats-grid {
                grid-template-columns: repeat(2, 1fr); 
            }
        }
        @media (max-width: 768px) {
            .admin-stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="dashboard-welcome">
                <h1>Welcome, <?php echo htmlspecialchars($admin_name); ?>!</h1>
                <p>You have full oversight of the FESdmIT platform. Review pending requests and monitor system health.</p>
            </div>
            
            <?php if ($error_message): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <h2>System Overview</h2>
            <div class="admin-stats-grid">
                <div class="stat-card-admin">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['total_users']); ?></div>
                        <div class="stat-title-small">Total Users (S/O)</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>

                <div class="stat-card-admin">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['total_events']); ?></div>
                        <div class="stat-title-small">Events on Platform</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
                </div>
                
                <div class="stat-card-admin">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['total_participants']); ?></div>
                        <div class="stat-title-small">Confirmed Participants</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-user-check"></i></div>
                </div>
                
                <div class="stat-card-admin">
                    <div>
                        <div class="stat-value-large"><?php echo htmlspecialchars($stats['pending_organizers']); ?></div>
                        <div class="stat-title-small">Organizer Requests</div>
                        <?php if ($stats['pending_organizers'] > 0): ?>
                            <span class="pending-count-tag"><?php echo htmlspecialchars($stats['pending_organizers']); ?> Pending</span>
                        <?php endif; ?>
                    </div>
                    <div class="stat-icon"><i class="fas fa-user-plus"></i></div>
                </div>
            </div>

            <h2>Admin Actions</h2>
            <div class="admin-actions-grid">
                
                <a href="manage_users.php?tab=pending" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-user-shield"></i></div>
                    <h3>User & Organizer Approval</h3>
                    <p>Review, approve, or reject new Organizer applications.</p>
                </a>
                
                <a href="manage_events.php" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-clipboard-check"></i></div>
                    <h3>Event Moderation</h3>
                    <p>Approve or deny new event submissions and manage all platform events.</p>
                </a>
                
                <a href="analytics.php" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-chart-bar"></i></div>
                    <h3>System Analytics</h3>
                    <p>View registration trends, participant demographics, and financial reports.</p>
                </a>
                
                <a href="system_settings.php" class="action-card">
                    <div class="action-icon-lg"><i class="fas fa-cogs"></i></div>
                    <h3>System Configuration</h3>
                    <p>Change site settings, email configurations, and platform defaults.</p>
                </a>
                
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>