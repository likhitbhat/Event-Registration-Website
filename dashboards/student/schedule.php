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
$events_by_date = [];

// --- GET FILTER PARAMETER ---
$filter_registered = isset($_GET['filter']) && $_GET['filter'] === 'registered'; // Check for ?filter=registered

// --- DATABASE LOGIC ---

// Base SQL query selects approved events
$sql = "
    SELECT 
        e.id, e.title, e.description, e.category, e.event_date, e.event_time, e.venue, e.current_participants, e.max_participants 
    FROM 
        events e
    WHERE 
        e.status = 'approved'
";

// If the filter is active, join with event_registrations and filter by student_id
if ($filter_registered) {
    $sql = "
        SELECT 
            e.id, e.title, e.description, e.category, e.event_date, e.event_time, e.venue, e.current_participants, e.max_participants
        FROM 
            events e
        JOIN 
            event_registrations r ON e.id = r.event_id
        WHERE 
            e.status = 'approved' AND r.student_id = :student_id
        GROUP BY
            e.id
    ";
}

$sql .= " ORDER BY e.event_date ASC, e.event_time ASC";

try {
    $stmt = $db->prepare($sql);
    
    // Bind student_id only if the filter is active
    if ($filter_registered) {
        $stmt->bindParam(':student_id', $student_id, PDO::PARAM_INT);
    }
    
    $stmt->execute();
    $all_events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group events by date for the timeline structure
    foreach ($all_events as $event) {
        $date_key = date('l, F j', strtotime($event['event_date']));
        if (!isset($events_by_date[$date_key])) {
            $events_by_date[$date_key] = [];
        }
        $events_by_date[$date_key][] = $event;
    }
} catch (PDOException $e) {
    $error_message = "Error fetching schedule: " . $e->getMessage();
}

// --- Helper Functions (Remaining functions are reused) ---

// Function to format the time for the timeline dot
function formatTimelineTime($time) {
    return date('h:i A', strtotime($time));
}

// Function to get the registration status badge
function getRegStatusBadge($event) {
    $available = $event['max_participants'] - $event['current_participants'];
    $is_full = $available <= 0;
    
    $status = [
        'label' => $is_full ? 'Registration Closed' : 'Registration Open',
        'class' => $is_full ? 'closed' : 'open'
    ];
    return $status;
}

// Function to get the correct link based on event status
function getEventLink($event) {
    $available = $event['max_participants'] - $event['current_participants'];
    $is_full = $available <= 0;
    
    return $is_full ? '#' : 'register_event.php?event_id=' . $event['id'];
}

// Function to get event category color/class
function getCategoryClass($category) {
    $color_map = [
        'technical' => 'tech',
        'cultural' => 'cultural',
        'workshop' => 'workshop',
        'seminar' => 'seminar',
        'sports' => 'sports',
        'competition' => 'comp'
    ];
    $cat = strtolower($category);
    return $color_map[$cat] ?? 'default';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Schedule - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* --- Schedule Page Custom Styles (Ensure these are in dashboard.css) --- */
        /* Schedule Page Custom Styles */
        
.schedule-header {
    text-align: center;
    margin-bottom: 20px; /* Reduced margin */
}

/* NEW CONTAINER for alignment */
.schedule-filter-bar {
    max-width: 900px;
    margin: 0 auto 30px auto; /* Center the filter bar below the title and add bottom space */
    width: 100%;
}

/* Filter Toggle Styles - REMOVE ABSOLUTE POSITIONING */
.filter-toggle-container {
    display: flex;
    align-items: center;
    justify-content: flex-end; /* Align buttons to the right */
    gap: 15px;
    width: 100%;
}
/* End Filter Toggle Styles */
        .filter-button {
            padding: 8px 15px;
            border: 2px solid #6200ea;
            border-radius: 20px;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.2s, color 0.2s;
            font-size: 14px;
        }

        .filter-button.active {
            background-color: #6200ea;
            color: white;
        }

        .filter-button.inactive {
            background-color: transparent;
            color: #6200ea;
        }
        /* End Filter Toggle Styles */


        .schedule-header h1 {
            font-size: 38px;
            color: #6200ea; /* Purple theme */
            margin-bottom: 5px;
        }

        .schedule-header p {
            font-size: 18px;
            color: #777;
        }
        
        .timeline-container {
            position: relative;
            max-width: 900px;
            margin: 0 auto;
            padding: 20px 0;
        }

        /* Vertical Line */
        .timeline-container::after {
            content: '';
            position: absolute;
            width: 3px;
            background-color: #e0e0e0;
            top: 0;
            bottom: 0;
            left: 30px;
            margin-left: -3px;
        }

        /* Date Separator */
        .date-separator {
            padding: 5px 15px;
            background-color: #f0f0f0;
            border-radius: 20px;
            font-weight: 600;
            color: #444;
            margin: 20px 0 20px 60px; /* Offset from the line */
            position: relative;
            z-index: 10;
            display: inline-block;
        }

        /* Individual Event Item */
        .timeline-item {
            padding: 10px 0;
            position: relative;
            background-color: inherit;
            width: 100%;
        }

        /* Time Dot */
        .timeline-time {
            padding: 0 10px;
            position: absolute;
            width: 60px;
            text-align: right;
            font-size: 15px;
            font-weight: 600;
            color: #6200ea;
            left: -15px;
            top: 20px;
        }
        
        .timeline-time::after {
            content: '';
            position: absolute;
            width: 15px;
            height: 15px;
            right: -15px;
            background-color: #6200ea;
            border: 3px solid #fff;
            top: 50%;
            transform: translateY(-50%);
            border-radius: 50%;
            z-index: 1;
        }
        
        /* Event Card Container - Set cursor and remove default link underline */
        .timeline-content {
            margin-left: 100px; /* Offset past the time/dot */
            padding: 20px;
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            position: relative;
            margin-bottom: 20px;
            transition: box-shadow 0.3s;
            cursor: pointer; /* Indicate it's clickable */
            text-decoration: none; /* Remove underline from the anchor tag */
            display: block; /* Make the anchor tag act as a block */
        }

        .timeline-content:hover {
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .timeline-content h3 {
            font-size: 22px;
            color: #333;
            margin-top: 0;
            margin-bottom: 5px;
            text-decoration: none; /* Ensure text inside is not underlined */
        }
        
        .timeline-content p {
            font-size: 15px;
            color: #777;
            margin-bottom: 10px;
        }

        .event-meta-line {
            display: flex;
            align-items: center;
            margin-top: 10px;
            font-size: 14px;
            color: #555;
            gap: 15px;
        }
        
        .meta-venue, .meta-status {
            display: flex;
            align-items: center;
        }

        .meta-venue i {
            margin-right: 5px;
            color: #6200ea;
        }

        /* Status Badges */
        .reg-status-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: 600;
            font-size: 13px;
        }

        .reg-status-badge.open {
            background-color: #d4edda;
            color: #155724;
        }

        .reg-status-badge.closed {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        /* Category Badges */
        .category-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 13px;
            font-weight: 600;
        }

        .category-badge.tech { background-color: #e6e9ff; color: #4a67ff; }
        .category-badge.cultural { background-color: #d1f7e0; color: #28a745; }
        .category-badge.workshop { background-color: #fff0e0; color: #ff9800; }
        .category-badge.sports { background-color: #f7e0ff; color: #bb33ff; }
        .category-badge.default { background-color: #eee; color: #555; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="schedule-header">
    <h1>Event Schedule</h1>
    <p>Explore the timeline of all our exciting events.</p>
</div>

<div class="schedule-filter-bar">
    <div class="filter-toggle-container">
        <a href="schedule.php" class="filter-button <?php echo !$filter_registered ? 'active' : 'inactive'; ?>">
            <i class="fas fa-list-ul"></i> All Events
        </a>
        <a href="schedule.php?filter=registered" class="filter-button <?php echo $filter_registered ? 'active' : 'inactive'; ?>">
            <i class="fas fa-user-check"></i> My Schedule
        </a>
    </div>
</div>
            <?php if ($error_message): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <div class="timeline-container">
                <?php if (empty($events_by_date)): ?>
                    <p style="text-align: center; padding: 50px; background: white; border-radius: 10px; color: #777;">
                        <?php echo $filter_registered ? "You are not registered for any upcoming events." : "No approved events are currently scheduled."; ?>
                    </p>
                <?php else: ?>
                    <?php foreach ($events_by_date as $date_label => $events_on_day): ?>
                        
                        <div class="date-separator"><?php echo htmlspecialchars($date_label); ?></div>
                        
                        <?php foreach ($events_on_day as $event): 
                            $status = getRegStatusBadge($event);
                            $link = getEventLink($event); 
                        ?>
                            <div class="timeline-item">
                                <div class="timeline-time"><?php echo formatTimelineTime($event['event_time']); ?></div>
                                
                                <a href="<?php echo htmlspecialchars($link); ?>" 
                                   class="timeline-content <?php echo ($link === '#') ? 'disabled' : ''; ?>">

                                    <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                                    <p><?php echo htmlspecialchars($event['description']); ?></p>

                                    <div class="event-meta-line">
                                        <span class="meta-venue">
                                            <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($event['venue']); ?>
                                        </span>
                                        <span class="meta-status">
                                            <span class="reg-status-badge <?php echo $status['class']; ?>">
                                                <?php echo htmlspecialchars($status['label']); ?>
                                            </span>
                                        </span>
                                        <span class="category-badge <?php echo getCategoryClass($event['category']); ?>">
                                            <?php echo htmlspecialchars(ucfirst($event['category'])); ?>
                                        </span>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                        
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>