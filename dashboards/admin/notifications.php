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
$current_tab = sanitizeInput($_GET['tab'] ?? 'system');

// --- ACTION HANDLING: CLEAR OLD LOGS ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['clear_old_logs'])) {
    try {
        // FIX: Updated column names 'created_at' and 'severity'
        $db->query("DELETE FROM system_audit_logs WHERE created_at < DATE_SUB(CURDATE(), INTERVAL 30 DAY) OR severity = 'info'");
        $success_message = "Old system logs cleared successfully!";
    } catch (PDOException $e) {
        $error_message = "Failed to clear logs: " . $e->getMessage();
    }
}

// --- LIVE DATA FETCHING FOR SUMMARY CARDS ---
$notifications_summary = [
    'unread_notifications' => 0, 
    'sent_today' => 0,
    'security_events' => 0,
    'user_actions' => 0,
    'active_campaigns' => 0, 
    'open_rate' => 'N/A', 
];

try {
    // 1. Communications sent today (FIX: Checking 'category' instead of 'action_type')
    // Assuming bulk emails are logged with category 'Communication' or 'OTHER'
    $notifications_summary['sent_today'] = $db->query("
        SELECT COUNT(id) 
        FROM system_audit_logs 
        WHERE category IN ('Communication', 'OTHER') AND DATE(created_at) = CURDATE()
    ")->fetchColumn() ?? 0;
    
    // 2. Security Events (CRITICAL + WARN)
    $notifications_summary['security_events'] = $db->query("
        SELECT COUNT(id) 
        FROM system_audit_logs 
        WHERE severity IN ('critical', 'warning') AND DATE(created_at) = CURDATE()
    ")->fetchColumn() ?? 0;

    // 3. User Actions Today
    $notifications_summary['user_actions'] = $db->query("
        SELECT COUNT(id) 
        FROM system_audit_logs 
        WHERE category IN ('User', 'Login') AND DATE(created_at) = CURDATE()
    ")->fetchColumn() ?? 0;
    
    // 4. Active Campaigns (Mocked)
    $notifications_summary['active_campaigns'] = 0; 
    $notifications_summary['unread_notifications'] = 23; // Mocked
    
} catch (PDOException $e) {
    $error_message = "Error fetching summary statistics: " . $e->getMessage();
}


// --- LIVE DATA FETCHING FOR TABS (LOGS/CAMPAIGNS) ---
// FIX: Querying 'category' instead of 'action_type'
$categories = [];
try {
    $categories = $db->query("SELECT DISTINCT category FROM system_audit_logs ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // Ignore if empty
}

// Define query base and filters
// FIX: Selected 'l.category' and 'l.details' and 'l.created_at'
$sql_select = "
    SELECT 
        l.id, l.category, l.action, l.details, l.severity, l.created_at, l.ip_address,
        u.name AS user_name, u.role
    FROM 
        system_audit_logs l
    LEFT JOIN
        users u ON l.user_id = u.id
";

$sql_count = "SELECT COUNT(l.id) FROM system_audit_logs l";
$params = [];
$conditions = [];

// Apply filtering based on the selected tab (current_tab)
if ($current_tab === 'security') {
    $conditions[] = "l.severity IN ('critical', 'warning')"; // Lowercase enum values
} elseif ($current_tab === 'user_comm') {
    $conditions[] = "l.category IN ('Communication', 'OTHER')"; 
} elseif ($current_tab === 'announcements') {
    $conditions[] = "l.category IN ('Communication', 'OTHER')";
} elseif ($current_tab === 'system') {
    $conditions[] = "l.category = 'System'"; 
}

$sql_base = "";
if (!empty($conditions)) {
    $sql_base = " WHERE " . implode(' AND ', $conditions);
}

// 1. Get total filtered count
try {
    $count_stmt = $db->prepare($sql_count . $sql_base);
    $count_stmt->execute($params);
    $total_filtered_logs = $count_stmt->fetchColumn();
} catch (PDOException $e) {
    $total_filtered_logs = 0;
}

// --- Pagination Logic ---
$entries_per_page = 5; 
$total_pages = ceil($total_filtered_logs / $entries_per_page);
$current_page = 1; 
$offset = 0;

// 2. Fetch paginated logs
// FIX: Ordering by 'created_at'
$sql_logs_paginated = $sql_select . $sql_base . " ORDER BY l.created_at DESC LIMIT ? OFFSET ?";
$params_paginated = array_merge($params, [$entries_per_page, $offset]);

try {
    $stmt_paginated = $db->prepare($sql_logs_paginated);
    
    $param_index = 1;
    foreach ($params as $param) {
        $stmt_paginated->bindValue($param_index++, $param, PDO::PARAM_STR);
    }
    $stmt_paginated->bindValue($param_index++, (int)$entries_per_page, PDO::PARAM_INT);
    $stmt_paginated->bindValue($param_index++, (int)$offset, PDO::PARAM_INT);

    $stmt_paginated->execute();
    $logs = $stmt_paginated->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error_message = " Error fetching logs: " . $e->getMessage();
    $logs = [];
}

// Helper functions
function getSeverityClass($severity) {
    switch (strtoupper($severity)) {
        case 'CRITICAL': return 'status-critical';
        case 'WARNING': return 'status-warn';
        case 'INFO': default: return 'status-info';
    }
}

function getCampaignDetails($details) {
    // Helper to parse details string if it contains structured info
    return $details;
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* In-file CSS for specific layout needs */
        .notification-header-actions { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 30px; }
        .btn-primary-action { background-color: #6200ea; color: white; padding: 10px 20px; border-radius: 8px; border: none; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
        .btn-secondary-action { background-color: #f0f4ff; color: #6200ea; border: 1px solid #6200ea; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
        .btn-primary-action:hover { background-color: #4c00b0; }
        .btn-secondary-action:hover { background-color: #e6e9ff; }

        .notification-summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px; }
        .summary-card { background-color: #fff; border-radius: 10px; padding: 25px; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); display: flex; justify-content: space-between; align-items: flex-start; }
        .summary-card-icon { font-size: 35px; color: #6200ea; opacity: 0.7; margin-right: 15px; }
        .summary-card-icon.red { color: #dc3545; }
        .summary-card-icon.green { color: #28a745; }
        .summary-card-icon.blue { color: #007bff; }
        .summary-card-details { text-align: right; }
        .summary-card-details h3 { font-size: 16px; color: #777; margin-bottom: 5px; }
        .summary-card-details p { font-size: 28px; font-weight: 700; color: #333; margin: 0; }
        .summary-card-details small { font-size: 13px; color: #555; }

        .notification-tabs-container { background-color: #fff; border-radius: 10px; padding: 10px 20px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05); display: flex; margin-bottom: 30px; gap: 10px; }
        .notification-tab-button { padding: 8px 15px; border-radius: 6px; font-size: 14px; font-weight: 600; color: #777; background: none; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; }
        .notification-tab-button.active { background-color: #f0f4ff; color: #6200ea; }

        /* Audit/Log Table Styles */
        .audit-table-wrapper { background-color: #fff; border-radius: 10px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); padding: 20px; }
        .log-list-table { width: 100%; border-collapse: separate; background-color: #fff; border-radius: 10px; overflow: hidden; }
        .log-list-table th, .log-list-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #f0f0f0; font-size: 14px; }
        .log-badge { padding: 3px 8px; border-radius: 4px; font-weight: 600; font-size: 11px; text-transform: uppercase; }
        .log-message-col { font-family: monospace; font-size: 13px; color: #333; }
        .action-type-col { font-weight: bold; color: #6200ea; }
        
        /* Modal CSS (Ensuring it renders correctly) */
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; }
        .modal-content { background-color: #fefefe; margin: auto; padding: 30px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.3); width: 90%; max-width: 800px; position: relative; }
        .close-button { color: #aaa; position: absolute; top: 15px; right: 25px; font-size: 28px; font-weight: bold; cursor: pointer; }
        .form-row-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 20px; }
        .form-group-full { margin-bottom: 20px; }
        .form-group-full label { display: block; font-weight: 600; color: #555; margin-bottom: 8px; }
        .form-group-full input, .form-group-full textarea, .form-row-grid select { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 15px; }
        .form-group-full textarea { min-height: 120px; resize: vertical; }
        .delivery-channels-group, .schedule-options-group { margin-bottom: 20px; }
        .checkbox-item, .radio-item { display: inline-flex; align-items: center; margin-right: 20px; margin-bottom: 10px; }
        .modal-footer-buttons { display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #eee; padding-top: 20px; margin-top: 30px; }
        .modal-footer-buttons .btn { padding: 10px 25px; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .modal-footer-buttons .btn-send { background-color: #dc3545; color: white; border: none; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="user-management-container">
                <h1 style="font-size: 32px; color: #333; margin-bottom: 5px;">Notifications</h1>
                <p style="color: #777; margin-bottom: 30px; font-size: 16px;">Manage system notifications, announcements, and communications</p>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="notification-header-actions">
                    <button type="button" class="btn-secondary-action"><i class="fas fa-check-double"></i> Mark All Read</button>
                    <button type="button" class="btn-primary-action" onclick="openNotificationModal()"><i class="fas fa-bullhorn"></i> Send New Notification</button>
                    <form method="POST" style="margin:0;">
                         <input type="hidden" name="clear_old_logs" value="1">
                         <button type="submit" class="btn-secondary-action" onclick="return confirm('Are you sure you want to clear old logs?');"><i class="fas fa-trash-alt"></i> Clear Old Logs</button>
                    </form>
                </div>

                <div class="notification-summary-grid">
                    <div class="summary-card">
                        <div class="summary-card-icon red"><i class="fas fa-bell"></i></div>
                        <div class="summary-card-details" style="text-align: right;">
                            <h3>Unread Notifications</h3>
                            <p><?php echo $notifications_summary['unread_notifications']; ?></p>
                            <small>8 high priority</small>
                        </div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-card-icon blue"><i class="fas fa-paper-plane"></i></div>
                        <div class="summary-card-details" style="text-align: right;">
                            <h3>Sent Today</h3>
                            <p><?php echo $notifications_summary['sent_today']; ?></p>
                            <small>Communications sent</small>
                        </div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-card-icon green"><i class="fas fa-tasks"></i></div>
                        <div class="summary-card-details" style="text-align: right;">
                            <h3>Active Campaigns</h3>
                            <p><?php echo $notifications_summary['active_campaigns']; ?></p>
                            <small>2 ending today</small>
                        </div>
                    </div>
                    <div class="summary-card">
                        <div class="summary-card-icon"><i class="fas fa-chart-bar"></i></div>
                        <div class="summary-card-details" style="text-align: right;">
                            <h3>Open Rate</h3>
                            <p><?php echo $notifications_summary['open_rate']; ?></p>
                            <small>+3.2% vs last week</small>
                        </div>
                    </div>
                </div>

                <div class="notification-tabs-container">
                    <a href="?tab=system" class="notification-tab-button <?php echo ($current_tab === 'system') ? 'active' : ''; ?>">
                        <i class="fas fa-server"></i> System Events
                    </a>
                    <a href="?tab=security" class="notification-tab-button <?php echo ($current_tab === 'security') ? 'active' : ''; ?>">
                        <i class="fas fa-shield-alt"></i> Security Alerts
                    </a>
                    <a href="?tab=user_comm" class="notification-tab-button <?php echo ($current_tab === 'user_comm') ? 'active' : ''; ?>">
                        <i class="fas fa-comments"></i> User Communications
                    </a>
                    <a href="?tab=scheduled" class="notification-tab-button <?php echo ($current_tab === 'scheduled') ? 'active' : ''; ?>">
                        <i class="fas fa-clock"></i> Scheduled
                    </a>
                </div>

                <div class="audit-table-wrapper">
                    <h3 style="font-size: 20px; color: #333; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 1px solid #eee;">Recent Actions / Campaign History</h3>
                    <table class="log-list-table log-table">
                        <thead>
                            <tr>
                                <th style="width: 15%;">Timestamp</th>
                                <th style="width: 10%;">Severity</th>
                                <th style="width: 15%;">Category</th>
                                <th style="width: 15%;">Action</th>
                                <th style="width: 15%;">User</th>
                                <th style="width: 30%;">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 30px; color: #777;">
                                        No logs found in this category.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></td>
                                        <td>
                                            <span class="log-badge <?php echo getSeverityClass($log['severity']); ?>">
                                                <?php echo htmlspecialchars($log['severity']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($log['category']); ?></td>
                                        <td class="action-type-col"><?php echo htmlspecialchars($log['action']); ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($log['user_name'] ?? 'System'); ?></strong>
                                            <small>(<?php echo htmlspecialchars(ucfirst($log['role'] ?? 'SYSTEM')); ?>)</small>
                                        </td>
                                        <td class="log-message-col"><?php echo htmlspecialchars($log['details']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>

    <div id="notificationModal" class="modal">
        <div class="modal-content">
            <span class="close-button" onclick="closeNotificationModal()">&times;</span>
            <h2>Send New Notification</h2>
            
            <form id="notificationForm">
                <input type="hidden" name="send_notification" value="1">
                <input type="hidden" name="action" value="send_email">

                <div class="form-row-grid">
                    <div class="form-group-full">
                        <label for="notification_type">Type of Communication</label>
                        <select id="notification_type" name="notification_type">
                            <option value="announcement">Announcement / Update</option>
                            <option value="reminder">Registration Reminder</option>
                            <option value="security">Security Alert</option>
                            <option value="info">General Information</option>
                        </select>
                    </div>
                    <div class="form-group-full">
                        <label for="priority">Priority</label>
                        <select id="priority" name="priority">
                            <option value="low">Low (Default)</option>
                            <option value="medium">Medium</option>
                            <option value="high">High (Critical)</option>
                        </select>
                    </div>
                    <div class="form-group-full">
                        <label for="target_audience">Target Audience</label>
                        <select id="target_audience" name="target_audience">
                            <option value="all">All Active Users</option>
                            <option value="students">All Students</option>
                            <option value="organizers">All Organizers</option>
                            <option value="participants">Specific Event Participants (Requires Event ID)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group-full">
                    <label for="title">Title (Subject Line)</label>
                    <input type="text" id="title" name="title" required placeholder="E.g., Event Postponement Notice">
                </div>
                
                <div class="form-group-full">
                    <label for="message">Message Body</label>
                    <textarea id="message" name="message" required placeholder="Type the full body of the message here..."></textarea>
                </div>

                <div class="delivery-channels-group">
                    <label>Delivery Channels (Select at least one)</label>
                    <div class="checkbox-item"><input type="checkbox" name="delivery_channels[]" value="push"> Push Notification (In-App)</div>
                    <div class="checkbox-item"><input type="checkbox" name="delivery_channels[]" value="email"> Email</div>
                    <div class="checkbox-item"><input type="checkbox" name="delivery_channels[]" value="sms"> SMS (Requires Integration)</div>
                </div>

                <div class="schedule-options-group">
                    <label>Delivery Options</label>
                    <div class="radio-item"><input type="radio" name="schedule_type" value="now" onclick="toggleScheduleInput(false)" checked> Send Now</div>
                    <div class="radio-item"><input type="radio" name="schedule_type" value="later" onclick="toggleScheduleInput(true)"> Schedule for Later</div>
                    
                    <input type="datetime-local" id="scheduled_datetime" name="scheduled_datetime" class="schedule-datetime-input">
                </div>

                <div class="modal-footer-buttons">
                    <button type="button" class="btn btn-draft">Save as Draft</button>
                    <button type="button" class="btn btn-preview">Preview</button>
                    <button type="button" class="btn btn-send" onclick="submitNotification()">Send Notification</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openNotificationModal() {
            document.getElementById('notificationModal').style.display = 'flex';
        }
        function closeNotificationModal() {
            document.getElementById('notificationModal').style.display = 'none';
        }
        function toggleScheduleInput(show) {
            const input = document.getElementById('scheduled_datetime');
            if (show) {
                input.style.display = 'block';
                input.setAttribute('required', true);
            } else {
                input.style.display = 'none';
                input.removeAttribute('required');
            }
        }
        window.onclick = function(event) {
            const modal = document.getElementById('notificationModal');
            if (event.target == modal) closeNotificationModal();
        }

        function submitNotification() {
            const form = document.getElementById('notificationForm');
            const formData = new FormData(form);
            
            if (!formData.getAll('delivery_channels[]').length) {
                alert('Please select at least one delivery channel.');
                return;
            }
            document.querySelector('.btn-send').disabled = true;
            document.querySelector('.btn-send').innerText = 'Sending...';

            fetch('../../backend/communication/send_email_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                closeNotificationModal();
                if (data.success) {
                    alert('Success: ' + data.message);
                } else {
                    alert('Error: ' + data.message);
                }
                window.location.reload(); 
            })
            .catch(error => {
                closeNotificationModal();
                alert('Critical network error during submission.');
                window.location.reload();
            });
        }
    </script>
</body>
</html>