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
$logs = [];

// --- FILTERING SETUP ---
$filter_date_range = sanitizeInput($_GET['date_range'] ?? 'today');
$filter_category = sanitizeInput($_GET['category'] ?? 'all');
$filter_severity = sanitizeInput($_GET['severity'] ?? 'all');
$filter_user = sanitizeInput($_GET['user'] ?? 'all');
$current_tab = sanitizeInput($_GET['tab'] ?? 'all');
$entries_per_page = (int)sanitizeInput($_GET['show'] ?? 25);
$current_page = (int)sanitizeInput($_GET['page'] ?? 1);
$current_page = max(1, $current_page);

// --- INITIALIZE VARIABLES ---
$offset = 0;
$total_filtered_logs = 0;
$total_pages = 1;

// --- BASE DATA FETCHING ---
$params = [];
$conditions = [];

// 1. Date Range Filter (Using 'created_at')
if ($filter_date_range === 'today') {
    $conditions[] = "DATE(l.created_at) = CURDATE()";
} elseif ($filter_date_range === 'last_7_days') {
    $conditions[] = "l.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
}

// 2. Tab Logic (Using 'category')
if ($current_tab === 'security') {
    $conditions[] = "l.category = 'Security'";
} elseif ($current_tab === 'user_actions') {
    $conditions[] = "l.category IN ('User', 'Login')";
} elseif ($current_tab === 'system_changes') {
    $conditions[] = "l.category = 'System'";
}

// 3. Severity Dropdown Filter
if ($filter_severity !== 'all') {
    $conditions[] = "UPPER(l.severity) = ?";
    $params[] = strtoupper($filter_severity);
}

// 4. User Dropdown Filter
if ($filter_user !== 'all') {
    $conditions[] = "l.user_id = ?";
    $params[] = $filter_user;
}

// 5. Category Dropdown Filter
if ($filter_category !== 'all') {
    $conditions[] = "l.category = ?";
    $params[] = $filter_category;
}

$sql_base = "";
if (!empty($conditions)) {
    $sql_base = " WHERE " . implode(' AND ', $conditions);
}

// --- FETCH STATS CARDS (Using correct columns) ---
$stats = [
    'total_logs_today' => 0,
    'security_events' => 0,
    'user_actions' => 0,
    'system_changes' => 0
];

try {
    $stats['total_logs_today'] = $db->query("SELECT COUNT(id) FROM system_audit_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $stats['security_events'] = $db->query("SELECT COUNT(id) FROM system_audit_logs WHERE category = 'Security'")->fetchColumn();
    $stats['user_actions'] = $db->query("SELECT COUNT(id) FROM system_audit_logs WHERE category IN ('User', 'Login')")->fetchColumn();
    $stats['system_changes'] = $db->query("SELECT COUNT(id) FROM system_audit_logs WHERE category = 'System'")->fetchColumn();
} catch (PDOException $e) {
    // Stats stay 0 on error
}

// --- PAGINATION AND LOG FETCHING ---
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

try {
    // 1. Get total filtered count
    $count_stmt = $db->prepare($sql_count . $sql_base);
    $count_stmt->execute($params);
    $total_filtered_logs = $count_stmt->fetchColumn();

    // 2. Pagination
    $total_pages = ceil($total_filtered_logs / $entries_per_page);
    if ($total_pages < 1) $total_pages = 1;
    $current_page = max(1, min($current_page, $total_pages)); 
    $offset = ($current_page - 1) * $entries_per_page;
    $offset = max(0, $offset);

    // 3. Fetch logs (Using created_at, category, details)
    $sql_logs_paginated = $sql_select . $sql_base . " ORDER BY l.created_at DESC LIMIT ? OFFSET ?";
    $params_paginated = array_merge($params, [$entries_per_page, $offset]);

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
    $error_message = "Error fetching logs: " . $e->getMessage();
    $logs = [];
}

// Get dropdown data
$all_categories = [];
$all_users = [];
try {
    $all_categories = $db->query("SELECT DISTINCT category FROM system_audit_logs ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
    $all_users = $db->query("SELECT id, name FROM users ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Helper functions
function getSeverityClass($severity) {
    switch (strtoupper($severity)) {
        case 'CRITICAL': return 'status-critical';
        case 'WARN': 
        case 'WARNING': return 'status-warn';
        case 'INFO': default: return 'status-info';
    }
}

$current_url_params = $_GET;
unset($current_url_params['page']); 
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Logs - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* [Styles maintained from previous version] */
        .logs-stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px; }
        .log-summary-card { background-color: #fff; border-radius: 10px; padding: 25px; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); display: flex; justify-content: space-between; align-items: center; }
        .log-stat-value { font-size: 32px; font-weight: 800; color: #333; margin-bottom: 5px; }
        .log-stat-title { font-size: 15px; color: #777; }
        .log-stat-icon-lg { font-size: 50px; opacity: 0.2; }
        .log-icon-total { color: #6200ea; }
        .log-icon-security { color: #dc3545; }
        .log-icon-user { color: #28a745; }
        .log-icon-system { color: #ff9800; }
        .log-trend { font-size: 14px; font-weight: 500; color: #28a745; }
        
        .log-filter-bar-advanced { background-color: #fff; border-radius: 10px; padding: 15px 25px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05); display: flex; align-items: center; gap: 20px; margin-bottom: 30px; flex-wrap: wrap; }
        .log-filter-group-cols { display: flex; gap: 15px; flex-wrap: wrap; }
        .log-filter-group-cols select { padding: 8px 12px; border-radius: 6px; border: 1px solid #ddd; font-size: 15px; }
        .btn-apply-filter { padding: 10px 20px; border-radius: 8px; background-color: #6200ea; color: white; border: none; font-weight: 600; cursor: pointer; margin-left: auto; }
        .btn-reset-filter-lg { padding: 10px 20px; border-radius: 8px; background-color: #f7f7f7; color: #6200ea; border: 1px solid #ddd; font-weight: 600; cursor: pointer; margin-left: 10px; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; }

        .log-tabs { background-color: #fff; border-radius: 10px; padding: 10px 20px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05); display: flex; margin-bottom: 30px; gap: 10px; flex-wrap: wrap; }
        .log-tab-button { padding: 8px 15px; border-radius: 6px; font-size: 14px; font-weight: 600; color: #777; background: none; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; }
        .log-tab-button.active { background-color: #f0f4ff; color: #6200ea; }
        
        .audit-table-wrapper { background-color: #fff; border-radius: 10px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); padding: 20px; }
        .log-table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #eee; }
        .log-table-header h3 { font-size: 20px; color: #333; }
        .log-list-table { width: 100%; border-collapse: separate; background-color: #fff; }
        .log-list-table th, .log-list-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #f0f0f0; font-size: 14px; }
        .log-badge { padding: 3px 8px; border-radius: 4px; font-weight: 600; font-size: 11px; text-transform: uppercase; }
        .status-info { background-color: #e6f7ff; color: #106f9a; }
        .status-warn { background-color: #fff7e6; color: #fa8c16; }
        .status-critical { background-color: #f8d7da; color: #dc3545; }
        
        .pagination { display: flex; justify-content: flex-end; margin-top: 20px; gap: 5px; }
        .pagination a, .pagination span { padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px; background-color: #fff; color: #6200ea; text-decoration: none; cursor: pointer; font-size: 14px; }
        .pagination a:hover { background-color: #f0f4ff; }
        .pagination .active { background-color: #6200ea; color: white; border-color: #6200ea; }
        .pagination .disabled { opacity: 0.5; cursor: not-allowed; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="user-management-container">
                <h1 style="font-size: 32px; color: #333; margin-bottom: 5px;">Audit Logs</h1>
                <p style="color: #777; margin-bottom: 30px; font-size: 16px;">Monitor and review system activity and user actions</p>

                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="logs-stats-grid">
                    <div class="log-summary-card">
                        <div>
                            <div class="log-stat-value"><?php echo $stats['total_logs_today']; ?></div>
                            <div class="log-stat-title">Total Logs Today</div>
                            <p class="log-trend">+18% from yesterday</p>
                        </div>
                        <div class="log-stat-icon-lg log-icon-total"><i class="fas fa-file-alt"></i></div>
                    </div>
                    
                    <div class="log-summary-card">
                        <div>
                            <div class="log-stat-value"><?php echo $stats['security_events']; ?></div>
                            <div class="log-stat-title">Security Events</div>
                            <p class="log-trend" style="color: #dc3545;">Requires attention</p>
                        </div>
                        <div class="log-stat-icon-lg log-icon-security"><i class="fas fa-shield-alt"></i></div>
                    </div>
                    
                    <div class="log-summary-card">
                        <div>
                            <div class="log-stat-value"><?php echo $stats['user_actions']; ?></div>
                            <div class="log-stat-title">User Actions</div>
                            <p class="log-trend" style="color: #28a745;">Normal activity</p>
                        </div>
                        <div class="log-stat-icon-lg log-icon-user"><i class="fas fa-users"></i></div>
                    </div>
                    
                    <div class="log-summary-card">
                        <div>
                            <div class="log-stat-value"><?php echo $stats['system_changes']; ?></div>
                            <div class="log-stat-title">System Changes</div>
                            <p class="log-trend" style="color: #ff9800;">Configuration updates</p>
                        </div>
                        <div class="log-stat-icon-lg log-icon-system"><i class="fas fa-cogs"></i></div>
                    </div>
                </div>

                <form method="GET" class="log-filter-bar-advanced">
                    <div class="log-filter-group-cols">
                        <select name="date_range">
                            <option value="today" <?php echo ($filter_date_range === 'today') ? 'selected' : ''; ?>>Date Range</option>
                            <option value="last_7_days" <?php echo ($filter_date_range === 'last_7_days') ? 'selected' : ''; ?>>Last 7 Days</option>
                        </select>
                        <select name="category">
                            <option value="all" <?php echo ($filter_category === 'all') ? 'selected' : ''; ?>>Category</option>
                            <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($filter_category === $cat) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <select name="severity">
                            <option value="all" <?php echo ($filter_severity === 'all') ? 'selected' : ''; ?>>Severity</option>
                            <option value="INFO" <?php echo ($filter_severity === 'INFO') ? 'selected' : ''; ?>>INFO</option>
                            <option value="WARN" <?php echo ($filter_severity === 'WARN') ? 'selected' : ''; ?>>WARN</option>
                            <option value="CRITICAL" <?php echo ($filter_severity === 'CRITICAL') ? 'selected' : ''; ?>>CRITICAL</option>
                        </select>
                        <select name="user">
                            <option value="all" <?php echo ($filter_user === 'all') ? 'selected' : ''; ?>>User</option>
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo ((int)$filter_user === (int)$user['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-apply-filter">Apply Filters</button>
                    <a href="logs.php" class="btn-reset-filter-lg">Reset</a>
                </form>

                <div class="log-tabs">
                    <a href="?tab=all" class="log-tab-button <?php echo ($current_tab === 'all') ? 'active' : ''; ?>">
                        <i class="fas fa-list-ul"></i> All Logs
                    </a>
                    <a href="?tab=security" class="log-tab-button <?php echo ($current_tab === 'security') ? 'active' : ''; ?>">
                        <i class="fas fa-shield-alt"></i> Security Events
                    </a>
                    <a href="?tab=user_actions" class="log-tab-button <?php echo ($current_tab === 'user_actions') ? 'active' : ''; ?>">
                        <i class="fas fa-user-friends"></i> User Actions
                    </a>
                    <a href="?tab=system_changes" class="log-tab-button <?php echo ($current_tab === 'system_changes') ? 'active' : ''; ?>">
                        <i class="fas fa-cogs"></i> System Changes
                    </a>
                </div>

                <div class="audit-table-wrapper">
                    <div class="log-table-header">
                        <h3><i class="fas fa-clipboard-list" style="margin-right: 8px;"></i> Audit Trail</h3>
                    </div>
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
                                        No audit logs found matching your criteria.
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
                                        <td><strong><?php echo htmlspecialchars($log['action']); ?></strong></td>
                                        <td>
                                            <?php 
                                                echo htmlspecialchars($log['user_name'] ?? 'System'); 
                                                if(isset($log['role'])) echo " <small>(" . strtoupper($log['role']) . ")</small>";
                                            ?>
                                        </td>
                                        <td class="log-message-col"><?php echo htmlspecialchars($log['details']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="pagination">
                    <span>Showing <?php echo min($offset + 1, $total_filtered_logs); ?> to <?php echo min($offset + $entries_per_page, $total_filtered_logs); ?> of <?php echo $total_filtered_logs; ?> entries</span>
                    <?php 
                        if ($total_pages > 1) {
                            $prev_page = max(1, $current_page - 1);
                            $prev_class = ($current_page <= 1) ? 'disabled' : '';
                            $pagination_link = 'logs.php?' . http_build_query(array_merge($current_url_params, ['page' => $prev_page]));
                            echo '<a href="' . $pagination_link . '" class="' . $prev_class . '">&lt;</a>';

                            for ($i = 1; $i <= $total_pages; $i++) {
                                if ($i == 1 || $i == $total_pages || ($i >= $current_page - 1 && $i <= $current_page + 1)) {
                                    $link_class = ($i == $current_page) ? 'active' : '';
                                    $pagination_link = 'logs.php?' . http_build_query(array_merge($current_url_params, ['page' => $i]));
                                    echo '<a href="' . $pagination_link . '" class="' . $link_class . '">' . $i . '</a>';
                                } elseif ($i == $current_page - 2 || $i == $current_page + 2) {
                                    echo '<span>...</span>';
                                }
                            }

                            $next_page = min($total_pages, $current_page + 1);
                            $next_class = ($current_page >= $total_pages) ? 'disabled' : '';
                            $pagination_link = 'logs.php?' . http_build_query(array_merge($current_url_params, ['page' => $next_page]));
                            echo '<a href="' . $pagination_link . '" class="' . $next_class . '">&gt;</a>';
                        }
                    ?>
                </div>

            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>

</body>
</html>