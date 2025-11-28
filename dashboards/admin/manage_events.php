<?php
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

// Default filter values
$status_filter = sanitizeInput($_GET['status'] ?? 'all');
$category_filter = sanitizeInput($_GET['category'] ?? 'all');
$date_filter = sanitizeInput($_GET['date'] ?? '');
$organizer_filter = sanitizeInput($_GET['organizer'] ?? 'all');
$entries_per_page = (int)sanitizeInput($_GET['show'] ?? 25);
$current_page = (int)sanitizeInput($_GET['page'] ?? 1);


// --- LIVE DATA FETCHING FOR SUMMARY CARDS ---
$event_summary = [
    'pending_approval' => 0,
    'active_events' => 0,
    'rejected_events' => 0,
    'total_events' => 0,
];

try {
    $event_summary['pending_approval'] = $db->query("SELECT COUNT(id) FROM events WHERE status = 'pending'")->fetchColumn() ?? 0;
    $event_summary['active_events'] = $db->query("SELECT COUNT(id) FROM events WHERE status = 'approved' AND event_date >= CURDATE()")->fetchColumn() ?? 0;
    $event_summary['rejected_events'] = $db->query("SELECT COUNT(id) FROM events WHERE status = 'rejected'")->fetchColumn() ?? 0;
    $event_summary['total_events'] = $db->query("SELECT COUNT(id) FROM events")->fetchColumn() ?? 0;
} catch (PDOException $e) {
    $error_message = "Error fetching summary statistics: " . $e->getMessage();
}

// --- Fetch Filter Options ---
$all_categories = $db->query("SELECT DISTINCT name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$all_organizers_query = $db->query("SELECT name FROM users WHERE role = 'organizer' ORDER BY name");
$all_organizers = $all_organizers_query->fetchAll(PDO::FETCH_COLUMN);

// --- Build Event Query ---

// Base join clause (FIXED: Joining categories by name)
$sql_base_join = "
    FROM 
        events e
    LEFT JOIN
        users u ON e.organizer_id = u.id
    LEFT JOIN
        categories c ON e.category = c.name
";

// Select clause
$sql_select = "
    SELECT 
        e.id, e.title, e.description, e.event_date, e.event_time AS start_time, e.event_time AS end_time, e.venue AS location, e.status,
        e.max_participants, e.image_url,
        u.name AS organizer_name,
        c.name AS category_name,
        (SELECT COUNT(r.id) FROM event_registrations r WHERE r.event_id = e.id) AS registered_participants
";

$sql_count = "SELECT COUNT(e.id) ";

$conditions = [];
$params = [];

// Apply filtering based on URL parameters
if ($status_filter !== 'all') {
    $conditions[] = "e.status = ?";
    $params[] = $status_filter;
}
if ($category_filter !== 'all') {
    $conditions[] = "c.name = ?";
    $params[] = $category_filter;
}
if ($date_filter !== '') {
    $conditions[] = "e.event_date = ?";
    $params[] = $date_filter;
}
if ($organizer_filter !== 'all') {
    $conditions[] = "u.name = ?";
    $params[] = $organizer_filter;
}

$where_clause = '';
if (!empty($conditions)) {
    $where_clause = " WHERE " . implode(' AND ', $conditions);
}

// 1. Get total filtered count
try {
    $count_stmt = $db->prepare($sql_count . $sql_base_join . $where_clause);
    $count_stmt->execute($params);
    $total_filtered_events = $count_stmt->fetchColumn();
} catch (PDOException $e) {
    $total_filtered_events = 0;
    $error_message = "Error counting filtered events: " . $e->getMessage();
}

// Pagination calculations
$total_pages = ceil($total_filtered_events / $entries_per_page);
if ($current_page < 1) $current_page = 1;
if ($current_page > $total_pages && $total_pages > 0) $current_page = $total_pages;
$offset = ($current_page - 1) * $entries_per_page;
$offset = max(0, $offset);

// Final paginated query
$sql_events = $sql_select . $sql_base_join . $where_clause . " ORDER BY e.event_date DESC LIMIT ? OFFSET ?";
$params_for_exec = $params; 

try {
    $stmt = $db->prepare($sql_events);
    
    $param_index = 1;
    foreach ($params_for_exec as $param) {
        $stmt->bindValue($param_index++, $param, PDO::PARAM_STR);
    }
    
    // CRITICAL FIX: BIND LIMIT and OFFSET EXPLICITLY as INTEGERS
    $stmt->bindValue($param_index++, (int)$entries_per_page, PDO::PARAM_INT);
    $stmt->bindValue($param_index++, (int)$offset, PDO::PARAM_INT);

    $stmt->execute();
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Error fetching events: " . $e->getMessage();
    $events = [];
}

// --- Action Handling (Approve/Reject) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $event_id = (int)sanitizeInput($_POST['event_id']);
    $new_status = sanitizeInput($_POST['status']);
    
    $redirect_params = $_GET; 
    
    try {
        $stmt = $db->prepare("UPDATE events SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $event_id]);
        
        $_SESSION['success_message'] = "Event " . ($new_status === 'approved' ? 'approved' : 'rejected') . " successfully!";
        header("Location: manage_events.php?" . http_build_query($redirect_params));
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Failed to update event status: " . $e->getMessage();
        header("Location: manage_events.php?" . http_build_query($redirect_params));
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Moderation - FESdmIT</title>
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* General Dashboard Layout adjustments */
        .main-content {
            padding: 20px;
        }

        /* Event Moderation Header */
        .event-moderation-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .event-moderation-header h1 {
            font-size: 32px;
            color: #333;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .event-moderation-header h1 i {
            font-size: 36px;
            color: #6200ea; /* Primary color */
        }
        .event-moderation-header-actions {
            display: flex;
            gap: 15px;
        }
        .btn-action-primary, .btn-action-secondary {
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background-color 0.3s ease;
            border: none;
        }
        .btn-action-primary {
            background-color: #6200ea; /* Primary purple */
            color: white;
        }
        .btn-action-primary:hover {
            background-color: #4c00b0;
        }
        .btn-action-secondary {
            background-color: #f0f4ff; /* Light purple */
            color: #6200ea; /* Primary purple */
            border: 1px solid #6200ea;
        }
        .btn-action-secondary:hover {
            background-color: #e6e9ff;
        }

        /* Summary Cards */
        .summary-card-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        .summary-card {
            background-color: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center; /* Vertically align icon and text */
            gap: 15px;
        }
        .summary-card-icon {
            font-size: 36px;
            padding: 10px;
            border-radius: 8px;
            background-color: #f0f4ff; 
            color: #6200ea; 
            width: 50px; 
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        /* Specific card colors */
        .summary-card.pending .summary-card-icon { background-color: #ffe0b2; color: #ff9800; } 
        .summary-card.active .summary-card-icon { background-color: #c8e6c9; color: #4caf50; } 
        .summary-card.rejected .summary-card-icon { background-color: #ffcdd2; color: #f44336; } 
        .summary-card.total .summary-card-icon { background-color: #e3f2fd; color: #2196f3; } 

        .summary-card-details h3 {
            font-size: 16px;
            color: #777;
            margin-bottom: 5px;
            font-weight: 500;
        }
        .summary-card-details p {
            font-size: 28px;
            font-weight: 700;
            color: #333;
            margin: 0;
        }
        .summary-card-details small {
            font-size: 13px;
            color: #555;
            display: block;
            margin-top: 5px;
        }

        /* Filters Section */
        .filters-container {
            background-color: #fff;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap; 
        }
        .filter-group label {
            font-weight: 600;
            color: #555;
            margin-right: 10px;
        }
        .filters-container select, .filters-container input[type="date"] {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            min-width: 150px;
        }
        .filters-container .btn-reset {
            background-color: #f0f4ff;
            color: #6200ea;
            border: 1px solid #6200ea;
            padding: 8px 15px;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .filters-container .btn-reset:hover {
            background-color: #e6e9ff;
        }
        .filters-container .show-entries {
            margin-left: auto; 
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .filters-container .show-entries select {
            min-width: unset;
        }


        /* Event Table */
        .event-table-wrapper {
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }
        .event-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .event-table th, .event-table td {
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
            font-size: 14px;
        }
        .event-table th {
            background-color: #f7f9fc;
            color: #555;
            font-weight: 600;
            text-transform: uppercase;
        }
        .event-table tbody tr:hover {
            background-color: #f9fbfd;
        }

        .event-title-cell {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .event-thumbnail {
            width: 60px;
            height: 60px;
            border-radius: 8px;
            object-fit: cover;
            flex-shrink: 0;
        }
        .event-title-info strong {
            display: block;
            font-size: 15px;
            color: #333;
            margin-bottom: 3px;
        }
        .event-title-info small {
            color: #777;
            font-size: 12px;
        }
        .organizer-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .organizer-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background-color: #6200ea; /* Primary color */
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 600;
            flex-shrink: 0;
        }
        .category-badge {
            background-color: #e0f2f7; /* Light blue */
            color: #007bb6; /* Darker blue */
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .status-pending { background-color: #fff3e0; color: #ff9800; } /* Orange */
        .status-approved { background-color: #e8f5e9; color: #4caf50; } /* Green */
        .status-rejected { background-color: #ffebee; color: #f44336; } /* Red */
        .status-cancelled { background-color: #eceff1; color: #607d8b; } /* Grey */


        /* UPDATED ACTION STYLES with Participant info */
        .actions-cell {
            min-width: 200px;
        }
        .actions-cell .action-wrapper {
            display: flex;
            flex-direction: column;
            gap: 8px;
            align-items: flex-start;
        }
        .participants-info {
            font-weight: 500;
            color: #555;
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 13px;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        .btn-action {
            background: none;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s, color 0.2s;
        }
        .btn-action:hover { transform: scale(1.1); }
        
        .btn-approve { color: #2ecc71; } /* Green check */
        .btn-approve:hover { color: #27ae60; }

        .btn-reject { color: #e74c3c; } /* Red cross */
        .btn-reject:hover { color: #c0392b; }

        .btn-view { color: #3498db; } /* Blue eye */
        .btn-view:hover { color: #2980b9; }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
            gap: 5px;
        }
        .pagination button, .pagination a {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background-color: #fff;
            color: #6200ea;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .pagination button:hover, .pagination a:hover {
            background-color: #f0f4ff;
        }
        .pagination .active {
            background-color: #6200ea;
            color: white;
            border-color: #6200ea;
        }
        .pagination .disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="event-moderation-container">
                <div class="event-moderation-header">
                    <h1><i class="fas fa-calendar-check"></i> Event Moderation</h1>
                    <div class="event-moderation-header-actions">
                        <button class="btn-action-secondary" onclick="alert('Bulk Approve functionality to be implemented.')"><i class="fas fa-check-double"></i> Bulk Approve</button>
                        
                        <a href="export_events.php?<?php echo http_build_query($_GET); ?>" class="btn-action-secondary"><i class="fas fa-file-export"></i> Export Events</a>
                        
                        <a href="create_event.php" class="btn-action-primary"><i class="fas fa-plus-circle"></i> Create Event</a>
                    </div>
                </div>
                <p style="color: #777; margin-bottom: 30px; font-size: 16px;">Review, approve, and manage event submissions</p>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="summary-card-grid">
                    <div class="summary-card pending">
                        <div class="summary-card-icon"><i class="fas fa-hourglass-half"></i></div>
                        <div class="summary-card-details">
                            <h3>Pending Approval</h3>
                            <p><?php echo $event_summary['pending_approval']; ?></p>
                            <small>Needs review</small>
                        </div>
                    </div>
                    <div class="summary-card active">
                        <div class="summary-card-icon"><i class="fas fa-calendar-alt"></i></div>
                        <div class="summary-card-details">
                            <h3>Active Events</h3>
                            <p><?php echo $event_summary['active_events']; ?></p>
                            <small>+8% this week</small>
                        </div>
                    </div>
                    <div class="summary-card rejected">
                        <div class="summary-card-icon"><i class="fas fa-times-circle"></i></div>
                        <div class="summary-card-details">
                            <h3>Rejected Events</h3>
                            <p><?php echo $event_summary['rejected_events']; ?></p>
                            <small>This month</small>
                        </div>
                    </div>
                    <div class="summary-card total">
                        <div class="summary-card-icon"><i class="fas fa-layer-group"></i></div>
                        <div class="summary-card-details">
                            <h3>Total Events</h3>
                            <p><?php echo $event_summary['total_events']; ?></p>
                            <small>All time</small>
                        </div>
                    </div>
                </div>

                <form method="GET" action="manage_events.php" class="filters-container">
                    <div class="filter-group">
                        <label for="status">Status</label>
                        <select id="status" name="status" onchange="this.form.submit()">
                            <option value="all" <?php echo ($status_filter === 'all') ? 'selected' : ''; ?>>All Status</option>
                            <option value="pending" <?php echo ($status_filter === 'pending') ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo ($status_filter === 'approved') ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo ($status_filter === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                            <option value="cancelled" <?php echo ($status_filter === 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="category">Category</label>
                        <select id="category" name="category" onchange="this.form.submit()">
                            <option value="all" <?php echo ($category_filter === 'all') ? 'selected' : ''; ?>>All Categories</option>
                            <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($category_filter === $cat) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="date">Date</label>
                        <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>" onchange="this.form.submit()">
                    </div>
                    <div class="filter-group">
                        <label for="organizer">Organizer</label>
                        <select id="organizer" name="organizer" onchange="this.form.submit()">
                            <option value="all" <?php echo ($organizer_filter === 'all') ? 'selected' : ''; ?>>All Organizers</option>
                            <?php foreach ($all_organizers as $org): ?>
                                <option value="<?php echo htmlspecialchars($org); ?>" <?php echo ($organizer_filter === $org) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($org); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="btn-reset" onclick="window.location.href='manage_events.php'"><i class="fas fa-sync-alt"></i> Reset</button>

                    <div class="show-entries">
                        <label for="show">Show:</label>
                        <select id="show" name="show" onchange="this.form.submit()">
                            <option value="10" <?php echo ($entries_per_page === 10) ? 'selected' : ''; ?>>10 entries</option>
                            <option value="25" <?php echo ($entries_per_page === 25) ? 'selected' : ''; ?>>25 entries</option>
                            <option value="50" <?php echo ($entries_per_page === 50) ? 'selected' : ''; ?>>50 entries</option>
                            <option value="100" <?php echo ($entries_per_page === 100) ? 'selected' : ''; ?>>100 entries</option>
                        </select>
                    </div>
                </form>

                <div class="event-table-wrapper">
                    <table class="event-table">
                        <thead>
                            <tr>
                                <th style="width: 5%;"><input type="checkbox"></th>
                                <th style="width: 25%;">Event</th>
                                <th style="width: 15%;">Organizer</th>
                                <th style="width: 10%;">Category</th>
                                <th style="width: 15%;">Date & Time</th>
                                <th style="width: 10%;">Status</th>
                                <th style="width: 20%;">Actions</th> </tr>
                        </thead>
                        <tbody>
    <?php if (empty($events)): ?>
        <tr>
            <td colspan="8" style="text-align: center; padding: 30px; color: #777;">
                No events found matching your criteria.
            </td>
        </tr>
    <?php else: ?>
        <?php foreach ($events as $event): ?>
            <tr>
                <td><input type="checkbox" name="selected_events[]" value="<?php echo $event['id']; ?>"></td>
                
                <td class="event-title-cell">
                    <img src="<?php echo htmlspecialchars($event['image_url'] ?? '../../frontend/assets/images/default-event.jpg'); ?>" alt="Event Thumbnail" class="event-thumbnail">
                    <div class="event-title-info">
                        <strong><?php echo htmlspecialchars($event['title']); ?></strong>
                        <small><?php echo substr(htmlspecialchars($event['description']), 0, 50); ?>...</small>
                    </div>
                </td>

                <td class="organizer-cell">
                    <div class="organizer-avatar"><?php echo strtoupper(substr($event['organizer_name'], 0, 1)); ?></div>
                    <?php echo htmlspecialchars($event['organizer_name']); ?>
                </td>

                <td><span class="category-badge"><?php echo htmlspecialchars($event['category_name']); ?></span></td>

                <td>
                    <?php echo date('M d, Y', strtotime($event['event_date'])); ?><br>
                    <small><?php echo date('h:i A', strtotime($event['start_time'])); ?> - <?php echo date('h:i A', strtotime($event['end_time'])); ?></small>
                </td>

                <td>
                    <span class="status-badge status-<?php echo htmlspecialchars($event['status']); ?>">
                        <?php echo htmlspecialchars(ucfirst($event['status'])); ?>
                    </span>
                </td>

                <td class="participants-cell">
                    <?php echo $event['registered_participants']; ?> / <?php echo $event['max_participants']; ?>
                </td>

                <td class="actions-cell">
                    <?php if ($event['status'] === 'pending'): ?>
                        <form method="POST" style="display:inline-block; margin:0;">
                            <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                            <input type="hidden" name="action" value="update_status">
                            <button type="submit" name="status" value="approved" class="btn-action btn-approve" title="Approve"><i class="fas fa-check-circle"></i></button>
                        </form>
                        <form method="POST" style="display:inline-block; margin:0;" onsubmit="return confirm('Reject this event?');">
                            <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                            <input type="hidden" name="action" value="update_status">
                            <button type="submit" name="status" value="rejected" class="btn-action btn-reject" title="Reject"><i class="fas fa-times-circle"></i></button>
                        </form>
                    <?php else: ?>
                        <a href="participants.php?event_id=<?php echo $event['id']; ?>" class="btn-action btn-view" title="View Participants"><i class="fas fa-eye"></i></a>
                        
                        <a href="export_participants.php?event_id=<?php echo $event['id']; ?>" class="btn-action btn-view" title="Export Participants"><i class="fas fa-file-export"></i></a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
</tbody>
                    </table>
                </div>

                <div class="pagination">
                    <?php 
                    $current_url_params = $_GET; 
                    if ($total_pages > 1): ?>
                        <a href="?status=<?php echo $status_filter; ?>&category=<?php echo $category_filter; ?>&date=<?php echo $date_filter; ?>&organizer=<?php echo $organizer_filter; ?>&show=<?php echo $entries_per_page; ?>&page=<?php echo $current_page - 1; ?>" class="<?php echo ($current_page <= 1) ? 'disabled' : ''; ?>"><i class="fas fa-chevron-left"></i> Previous</a>
                    <?php else: ?>
                        <button disabled class="disabled"><i class="fas fa-chevron-left"></i> Previous</button>
                    <?php endif; ?>

                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?status=<?php echo $status_filter; ?>&category=<?php echo $category_filter; ?>&date=<?php echo $date_filter; ?>&organizer=<?php echo $organizer_filter; ?>&show=<?php echo $entries_per_page; ?>&page=<?php echo $i; ?>" class="<?php echo ($i === $current_page) ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($current_page < $total_pages): ?>
                        <a href="?status=<?php echo $status_filter; ?>&category=<?php echo $category_filter; ?>&date=<?php echo $date_filter; ?>&organizer=<?php echo $organizer_filter; ?>&show=<?php echo $entries_per_page; ?>&page=<?php echo $current_page + 1; ?>">Next <i class="fas fa-chevron-right"></i></a>
                    <?php else: ?>
                        <button disabled class="disabled">Next <i class="fas fa-chevron-right"></i></button>
                    <?php endif; ?>
                </div>

            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>

    <script>
        // Placeholder for any future JavaScript interactions (e.g., bulk actions)
    </script>
</body>
</html>