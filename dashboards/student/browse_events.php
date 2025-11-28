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

// --- GET FILTERS AND ACTIONS ---
$category_filter = sanitizeInput($_GET['category'] ?? 'all');
$raw_search_term = sanitizeInput($_GET['search'] ?? '');
$search_term = $raw_search_term; // Keep the actual search term for LIKE queries
$action = sanitizeInput($_GET['action'] ?? null); 

$sql = "SELECT id, title, description, category, event_date, event_time, venue, registration_fee, max_participants, current_participants FROM events WHERE status = 'approved'";
$params = [];
$conditions = [];
$page_title = "Discover Events"; 
$page_subtitle = "Find amazing events happening around you";

// Get all distinct categories for comparison
$all_categories_stmt = $db->query("SELECT DISTINCT category FROM events WHERE status = 'approved'");
$all_categories = $all_categories_stmt->fetchAll(PDO::FETCH_COLUMN);
$categories_lower = array_map('strtolower', $all_categories); // Create a list of lowercase categories for easy comparison

// --- NEW INTELLIGENT SEARCH LOGIC ---
if (!empty($raw_search_term)) {
    $search_lower = strtolower($raw_search_term);
    
    // Check if the raw search term matches a category
    if (in_array($search_lower, $categories_lower)) {
        // If it matches a category, set the category filter and clear the search term
        $category_filter = $search_lower;
        $search_term = ''; // Clear search term so it doesn't try to find 'technical' in titles/descriptions
    }
}
// --- END NEW INTELLIGENT SEARCH LOGIC ---


// --- Apply ACTION Filter ('register') ---
if ($action === 'register') {
    $conditions[] = "current_participants < max_participants";
    $page_title = "Events Open for Registration";
    $page_subtitle = "Select an event below to secure your spot!";
}

// Apply Category Filter
if ($category_filter !== 'all') {
    $conditions[] = "category = ?";
    $params[] = $category_filter;
}

// Apply Search Term Filter (Only runs if search_term wasn't cleared by category match)
if (!empty($search_term)) {
    $conditions[] = "(title LIKE ? OR description LIKE ? OR venue LIKE ?)";
    $params[] = "%" . $search_term . "%";
    $params[] = "%" . $search_term . "%";
    $params[] = "%" . $search_term . "%";
}

// Build the final query
if (!empty($conditions)) {
    $sql .= " AND " . implode(' AND ', $conditions);
}

$sql .= " ORDER BY event_date ASC, event_time ASC";

try {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $events = [];
    $error_message = "Error fetching events: " . $e->getMessage();
}

// Get distinct categories for the filter tabs (using the initial fetch)
$categories = $all_categories;


// Helper function to get event status and corresponding class
function getEventStatus($event) {
    $available = $event['max_participants'] - $event['current_participants'];
    $percentage = ($available / $event['max_participants']) * 100;

    if ($event['max_participants'] == 0 || $percentage >= 50) {
        return ['label' => 'Open', 'class' => 'open'];
    } elseif ($percentage > 0) {
        return ['label' => 'Almost Full', 'class' => 'almost-full'];
    } else {
        return ['label' => 'Full', 'class' => 'full'];
    }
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
    <title><?php echo htmlspecialchars($page_title); ?> - FESdmIT</title>
    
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
            
            <div class="event-page-header">
                <h1><?php echo htmlspecialchars($page_title); ?></h1>
                <p><?php echo htmlspecialchars($page_subtitle); ?></p>
            </div>
            
            <div class="category-tabs">
                <a href="browse_events.php?action=<?php echo htmlspecialchars($action); ?>" 
                   class="category-tab-button <?php echo ($category_filter === 'all') ? 'active' : ''; ?>">
                    All
                </a>
                
                <?php foreach ($categories as $cat): 
                    $cat_slug = strtolower($cat); 
                ?>
                    <a href="browse_events.php?category=<?php echo htmlspecialchars($cat_slug); ?>&action=<?php echo htmlspecialchars($action); ?>" 
                       class="category-tab-button <?php echo ($category_filter === $cat_slug) ? 'active' : ''; ?>">
                        <?php echo htmlspecialchars(ucfirst($cat)); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;">
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <div class="event-grid-cards">
                <?php if (empty($events)): ?>
                    <p style="grid-column: 1 / -1; text-align: center; padding: 50px; background: white; border-radius: 10px;">
                        No events found matching your filter criteria.
                    </p>
                <?php else: ?>
                    <?php foreach ($events as $event): 
                        $status = getEventStatus($event);
                        $is_full = ($status['label'] === 'Full');
                        $registration_link = $is_full ? '#' : 'register_event.php?event_id=' . $event['id'];
                    ?>
                        <div class="event-card-modern">
                            <div class="event-image-container">
                                <span class="status-overlay <?php echo $status['class']; ?>">
                                    <?php echo $status['label']; ?>
                                </span>
                                <span class="category-badge-overlay">
                                    <?php echo htmlspecialchars(ucfirst($event['category'])); ?>
                                </span>
                                <img src="../../frontend/assets/images/event-<?php echo strtolower($event['category']); ?>.png" 
                                     alt="<?php echo htmlspecialchars($event['title']); ?>" 
                                     style="width: 100%; height: 100%; object-fit: cover;">
                            </div>
                            
                            <div class="card-content-body">
                                <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                                <p><?php echo htmlspecialchars(substr($event['description'], 0, 80)) . '...'; ?></p>

                                <div class="event-meta-list">
                                    <li><i class="fas fa-calendar-alt"></i> <?php echo date('M j, Y', strtotime($event['event_date'])); ?></li>
                                    <li><i class="fas fa-clock"></i> <?php echo formatTime($event['event_time']); ?></li>
                                    <li><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($event['venue']); ?></li>
                                </div>

                                <a href="<?php echo $registration_link; ?>" 
                                   class="register-action-button <?php echo $is_full ? 'disabled' : ''; ?>">
                                    <?php echo $is_full ? 'View Details' : 'Register Now'; ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>