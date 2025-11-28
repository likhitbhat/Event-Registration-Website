<?php
session_start();
// Relative paths assume this file is in /fesdmit/dashboards/student/
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK: Ensure user is logged in and is a student ---
if (!isLoggedIn() || getUserRole() !== 'student') {
    // Redirect unauthenticated or wrong-role users to login
    header("Location: ../../login.php");
    exit();
}

// --- DATA FETCHING (Placeholders for now, will connect to DB later) ---
$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['user_name'];

$events_registered = 12; 
$total_participants = '2.5k'; 
$certificates_earned = 8; 
$points_earned = 450;

$upcoming_events = [
    [
        'id' => 1,
        'title' => 'Annual Tech Fest',
        'date' => 'NOV 15',
        'description' => 'A day full of tech talks and workshops.'
    ],
    [
        'id' => 2,
        'title' => 'Cultural Night 2024',
        'date' => 'DEC 01',
        'description' => 'Music, dance, and drama performances.'
    ],
    [
        'id' => 3,
        'title' => 'Sports Meet',
        'date' => 'JAN 20',
        'description' => 'Inter-college sports competition.'
    ],
];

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

            <div class="summary-cards">
                <div class="card">
                    <div class="card-icon events"><i class="fas fa-calendar-check"></i></div>
                    <div class="card-content">
                        <div class="card-title">Events Registered</div>
                        <div class="card-value"><?php echo htmlspecialchars($events_registered); ?></div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-icon participants"><i class="fas fa-users"></i></div>
                    <div class="card-content">
                        <div class="card-title">Total Participants</div>
                        <div class="card-value"><?php echo htmlspecialchars($total_participants); ?></div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-icon certificates"><i class="fas fa-award"></i></div>
                    <div class="card-content">
                        <div class="card-title">Certificates Earned</div>
                        <div class="card-value"><?php echo htmlspecialchars($certificates_earned); ?></div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-icon points"><i class="fas fa-star"></i></div>
                    <div class="card-content">
                        <div class="card-title">Points Earned</div>
                        <div class="card-value"><?php echo htmlspecialchars($points_earned); ?></div>
                    </div>
                </div>
            </div>

            <div class="upcoming-events">
                <h2>Upcoming Events</h2>
                <div class="event-list">
                    <?php if (!empty($upcoming_events)): ?>
                        <?php foreach ($upcoming_events as $event): ?>
                            <div class="event-item">
                                <div class="event-date">
                                    <span class="day"><?php echo htmlspecialchars(explode(' ', $event['date'])[1]); ?></span>
                                    <span class="month"><?php echo htmlspecialchars(explode(' ', $event['date'])[0]); ?></span>
                                </div>
                                <div class="event-details">
                                    <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                                    <p><?php echo htmlspecialchars($event['description']); ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No upcoming events at the moment. Check back later!</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div style="height: 50px;"></div> </div>
    </div>
</body>
</html>