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

// --- FETCH STATISTICS ---
$stats = [
    'registered' => 0,
    'total_participants' => 0, // Platform-wide
    'certificates' => 0,
    'points' => 0
];

try {
    // 1. Events Registered
    $stmt = $db->prepare("SELECT COUNT(*) FROM event_registrations WHERE student_id = ?");
    $stmt->execute([$student_id]);
    $stats['registered'] = $stmt->fetchColumn();

    // 2. Total Participants (Platform-wide unique students)
    $stmt = $db->query("SELECT COUNT(DISTINCT student_id) FROM event_registrations");
    $stats['total_participants'] = $stmt->fetchColumn();

    // 3. Certificates (Based on 'present' attendance)
    $stmt = $db->prepare("SELECT COUNT(*) FROM event_registrations WHERE student_id = ? AND attendance_status = 'present'");
    $stmt->execute([$student_id]);
    $stats['certificates'] = $stmt->fetchColumn();

    // 4. Points (Mock calculation: 50 points per registration)
    $stats['points'] = $stats['registered'] * 50;

    // --- FETCH UPCOMING EVENTS ---
    $events_sql = "SELECT id, title, description, event_date, venue, image_url, category 
                   FROM events 
                   WHERE status = 'approved' AND event_date >= CURDATE() 
                   ORDER BY event_date ASC 
                   LIMIT 3";
    $upcoming_events = $db->query($events_sql)->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    // Handle error silently or log it
    $upcoming_events = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Dashboard Specific Styles */
        .welcome-banner {
            background: linear-gradient(135deg, #6200ea 0%, #9c27b0 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
            box-shadow: 0 10px 20px rgba(98, 0, 234, 0.2);
        }
        .welcome-banner h1 { font-size: 32px; margin-bottom: 10px; font-weight: 800; }
        .welcome-banner p { font-size: 16px; opacity: 0.9; margin-bottom: 25px; }
        
        .banner-buttons .btn {
            padding: 12px 25px;
            border-radius: 30px;
            text-decoration: none;
            font-weight: 600;
            margin: 0 10px;
            transition: transform 0.2s;
            display: inline-block;
        }
        .btn-browse-events { background: rgba(255,255,255,0.2); color: white; border: 1px solid rgba(255,255,255,0.4); }
        .btn-view-schedule { background: white; color: #6200ea; }
        .banner-buttons .btn:hover { transform: translateY(-3px); }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            transition: transform 0.3s;
        }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-icon {
            width: 50px; height: 50px;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 24px; margin-right: 15px;
        }
        .icon-blue { background: #e3f2fd; color: #2196f3; }
        .icon-green { background: #e8f5e9; color: #4caf50; }
        .icon-orange { background: #fff3e0; color: #ff9800; }
        .icon-purple { background: #f3e5f5; color: #9c27b0; }
        
        .stat-info h3 { margin: 0; font-size: 28px; color: #333; }
        .stat-info p { margin: 5px 0 0; color: #666; font-size: 14px; }

        .section-title { font-size: 20px; color: #333; margin-bottom: 20px; font-weight: 700; }
        
        .event-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
        }
        .dashboard-event-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        .dashboard-event-card:hover { transform: translateY(-5px); }
        .card-img-top {
            height: 160px;
            background-color: #eee;
            position: relative;
            overflow: hidden;
        }
        .card-img-top img { width: 100%; height: 100%; object-fit: cover; }
        .category-badge {
            position: absolute;
            top: 15px; right: 15px;
            background: rgba(0,0,0,0.6);
            color: white;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 12px;
            text-transform: uppercase;
        }
        .card-body { padding: 20px; }
        .event-date-badge {
            display: inline-block;
            background: #f0f4ff;
            color: #6200ea;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .card-title { font-size: 18px; margin: 0 0 10px; color: #333; font-weight: 700; }
        .card-text { color: #666; font-size: 14px; margin-bottom: 20px; line-height: 1.5; }
        .btn-card {
            display: block;
            width: 100%;
            padding: 10px;
            background: #f8f9fa;
            color: #333;
            text-align: center;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: background 0.2s;
        }
        .btn-card:hover { background: #e2e6ea; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="welcome-banner">
                <h1>Welcome back, <?php echo htmlspecialchars($student_name); ?>! 👋</h1>
                <p>Ready to discover amazing events and connect with your community?</p>
                <div class="banner-buttons">
                    <a href="browse_events.php" class="btn btn-browse-events"><i class="fas fa-search"></i> Browse Events</a>
                    <a href="schedule.php" class="btn btn-view-schedule"><i class="fas fa-calendar-check"></i> View Schedule</a>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon icon-blue"><i class="far fa-calendar-check"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['registered']; ?></h3>
                        <p>Events Registered</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-green"><i class="fas fa-users"></i></div>
                    <div class="stat-info">
                        <h3><?php echo number_format($stats['total_participants']); ?></h3>
                        <p>Total Participants</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-orange"><i class="fas fa-certificate"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['certificates']; ?></h3>
                        <p>Certificates Earned</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon icon-purple"><i class="fas fa-star"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['points']; ?></h3>
                        <p>Points Earned</p>
                    </div>
                </div>
            </div>

            <h2 class="section-title">📅 Upcoming Events</h2>
            
            <?php if (empty($upcoming_events)): ?>
                <div class="empty-state" style="text-align:center; padding: 40px; background:white; border-radius:12px;">
                    <p style="color:#777;">No upcoming events found at the moment.</p>
                    <a href="browse_events.php" style="color:#6200ea; text-decoration:none; font-weight:600;">Browse All Events</a>
                </div>
            <?php else: ?>
                <div class="event-cards-grid">
                    <?php foreach ($upcoming_events as $event): ?>
                        <div class="dashboard-event-card">
                            <div class="card-img-top">
                                <img src="<?php echo htmlspecialchars($event['image_url'] ?? '../../frontend/assets/images/default-event.jpg'); ?>" 
                                     alt="<?php echo htmlspecialchars($event['title']); ?>"
                                     onerror="this.src='../../frontend/assets/images/event-placeholder.jpg'">
                                <span class="category-badge"><?php echo htmlspecialchars($event['category']); ?></span>
                            </div>
                            <div class="card-body">
                                <div class="event-date-badge">
                                    <i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($event['event_date'])); ?>
                                </div>
                                <h3 class="card-title"><?php echo htmlspecialchars($event['title']); ?></h3>
                                <p class="card-text">
                                    <?php echo htmlspecialchars(substr($event['description'], 0, 80)) . '...'; ?>
                                </p>
                                <a href="register_event.php?event_id=<?php echo $event['id']; ?>" class="btn-card">View Details</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div style="height: 50px;"></div>
        </div>
    </div>

</body>
</html>