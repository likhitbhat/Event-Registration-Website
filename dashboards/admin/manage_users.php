<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

$admin_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$current_tab = sanitizeInput($_GET['tab'] ?? 'all');
$users = [];

// --- ACTION HANDLING: APPROVE/REJECT/BLOCK/UNBLOCK USER (Kept the same) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $target_user_id = sanitizeInput($_POST['user_id']);
    $action = sanitizeInput($_POST['action']);
    $new_status = '';
    
    if ($action === 'approve') {
        $new_status = 'approved';
        $current_tab = 'pending'; 
    } elseif ($action === 'reject') {
        $new_status = 'rejected';
        $current_tab = 'pending';
    } elseif ($action === 'block') {
        $new_status = 'banned';
    } elseif ($action === 'unblock') {
        $new_status = 'approved'; 
    }
    
    if ($new_status && empty($error_message)) {
        try {
            $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ? AND role != 'admin'");
            $stmt->execute([$new_status, $target_user_id]);

            if (in_array($new_status, ['approved', 'rejected'])) {
                 $app_stmt = $db->prepare("UPDATE organizer_applications SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE user_id = ?");
                 $app_stmt->execute([$new_status, $admin_id, $target_user_id]);
            }

            $success_message = "User status successfully updated to " . strtoupper($new_status) . ".";
        } catch (PDOException $e) {
            $error_message = "Action failed: " . $e->getMessage();
        }
    }
}

// --- DATA FETCHING FOR STATS ---
$stats = [
    'total_users' => $db->query("SELECT COUNT(id) FROM users WHERE role != 'admin'")->fetchColumn(),
    'active_users' => $db->query("SELECT COUNT(id) FROM users WHERE status = 'approved' AND role != 'admin'")->fetchColumn(),
    'pending_approval' => $db->query("SELECT COUNT(id) FROM users WHERE role = 'organizer' AND status = 'pending'")->fetchColumn(),
    'suspended_users' => $db->query("SELECT COUNT(id) FROM users WHERE status = 'banned'")->fetchColumn(),
];
$stats['active_rate'] = $stats['total_users'] > 0 ? number_format(($stats['active_users'] / $stats['total_users']) * 100, 1) . '%' : '0%';


// --- DATA FETCHING FOR TABLE ---
$sql_users = "
    SELECT id, name, email, role, college, status, created_at, phone,
    (SELECT COUNT(e.id) FROM events e WHERE e.organizer_id = users.id) AS events_created
    FROM users
";

$params = [];
$conditions = [];

// Apply filtering based on the selected tab
if ($current_tab === 'pending') {
    $conditions[] = "role = 'organizer' AND status = 'pending'";
} elseif ($current_tab === 'organizers') {
    $conditions[] = "role = 'organizer' AND status != 'pending'";
} elseif ($current_tab === 'students') {
    $conditions[] = "role = 'student'";
} elseif ($current_tab === 'banned') {
    $conditions[] = "status = 'banned'";
}

$conditions[] = "id != ?"; // Always exclude the currently logged-in admin
$params[] = $admin_id;


if (!empty($conditions)) {
    $sql_users .= " WHERE " . implode(' AND ', $conditions);
}

$sql_users .= " ORDER BY created_at DESC";

try {
    $stmt = $db->prepare($sql_users);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message .= (empty($error_message) ? "" : " ") . "Error fetching user data: " . $e->getMessage();
}

// Helper functions (reused)
function getTimeAgo($timestamp) {
    // Placeholder function for '2 hours ago' or '1 day ago'
    $diff = time() - strtotime($timestamp);
    if ($diff < 60) return "Just now";
    if ($diff < 3600) return round($diff / 60) . " min ago";
    if ($diff < 86400) return round($diff / 3600) . " hours ago";
    return round($diff / 86400) . " days ago";
}

function getUserRoleLabel($role) {
    if ($role === 'organizer') return 'EVENT ORGANIZER';
    if ($role === 'student') return 'PARTICIPANT';
    if ($role === 'admin') return 'ADMIN';
    return strtoupper($role);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* --- HIGHLY SPECIFIC STYLES TO MATCH SCREENSHOT --- */

        .user-management-container {
            max-width: 1300px;
            margin: 0 auto;
        }

        .management-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .management-header h1 {
            font-size: 32px;
            color: #333;
            margin-bottom: 5px;
            font-weight: 700;
        }
        .management-header p {
            font-size: 16px;
            color: #777;
        }

        /* Top Action Buttons */
        .top-actions a, .top-actions button {
            padding: 10px 15px;
            border-radius: 8px;
            font-weight: 600;
            margin-left: 10px;
            transition: background 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-add-user {
            background-color: #f0f4ff; 
            color: #6200ea;
            border: 1px solid #6200ea;
        }
        .btn-add-user:hover { background-color: #e6e9ff; }

        .btn-export-bulk {
            background-color: #f7f7f7;
            color: #333;
            border: 1px solid #ddd;
        }
        .btn-export-bulk:hover { background-color: #eee; }

        /* Summary Cards */
        .user-summary-cards {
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
        }

        .summary-card-title {
            font-size: 15px;
            color: #777;
            margin-top: 5px;
        }
        .summary-card-value {
            font-size: 32px;
            font-weight: 800;
            color: #333;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Card Status Icons */
        .card-icon-total, .card-icon-pending { color: #6200ea; }
        .card-icon-active { color: #28a745; }
        .card-icon-suspended { color: #dc3545; }

        .card-percentage {
            font-size: 14px;
            font-weight: 500;
            margin-top: 5px;
            color: #28a745; /* Green for positive trend */
        }
        
        /* Filter Bar */
        .filter-bar {
            background-color: #fff;
            border-radius: 10px;
            padding: 15px 25px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .filter-group {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        
        .filter-group select {
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #ddd;
            font-size: 15px;
        }

        .btn-reset-filter {
            padding: 8px 15px;
            border-radius: 6px;
            background-color: #f7f7f7;
            color: #6200ea;
            border: 1px solid #ddd;
            font-weight: 600;
            cursor: pointer;
        }

        /* User Table Styles (Highly detailed) */
        .user-list-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 10px; /* Space between rows */
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }
        
        .user-list-table thead tr {
            background-color: #fcfcfc;
        }

        .user-list-table th {
            padding: 15px 10px;
            text-align: left;
            color: #777;
            font-size: 13px;
            text-transform: uppercase;
        }

        .user-list-table tbody td {
            padding: 15px 10px;
            background-color: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            border-radius: 5px;
            font-size: 15px;
            vertical-align: middle;
        }
        
        .user-col {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar-sm {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: #6200ea;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 18px;
        }
        .user-details strong {
            display: block;
            font-weight: 600;
            color: #333;
        }
        .user-details small {
            color: #777;
        }

        .role-badge, .status-tag {
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        /* Role Colors */
        .role-organizer { background-color: #e6f7d9; color: #389e0e; }
        .role-student { background-color: #e6f7ff; color: #106f9a; }
        .role-admin { background-color: #ffe7ba; color: #fa8c16; }

        /* Status Colors */
        .status-active { background-color: #d4edda; color: #155724; }
        .status-pending { background-color: #fff3cd; color: #856404; }
        .status-suspended, .status-banned { background-color: #f8d7da; color: #721c24; }
        .status-rejected { background-color: #f8d7da; color: #721c24; }
        
        .action-icon-btn {
            background: none;
            border: none;
            font-size: 18px;
            cursor: pointer;
            margin-right: 5px;
            color: #6200ea;
            transition: color 0.2s;
        }
        .action-icon-btn.reject-btn { color: #dc3545; }
        .action-icon-btn.approve-btn { color: #28a745; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="user-management-container">
                <div class="management-header">
                    <div>
                        <h1>User Management</h1>
                        <p>Manage user accounts, roles, and permissions</p>
                    </div>
                    <div class="top-actions">
                        <a href="add_user.php" class="btn-add-user"><i class="fas fa-plus-circle"></i> Add New User</a>
                        <a href="export_users.php" class="btn-export-bulk"><i class="fas fa-file-export"></i> Export Users</a>
                        <button class="btn-export-bulk"><i class="fas fa-tasks"></i> Bulk Actions</button>
                    </div>
                </div>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <!-- Summary Cards -->
                <div class="user-summary-cards">
                    <div class="summary-card">
                        <div class="summary-card-value card-icon-total">
                            <i class="fas fa-users"></i> <?php echo htmlspecialchars($stats['total_users']); ?>
                        </div>
                        <div class="summary-card-title">Total Users</div>
                        <p class="card-percentage" style="color: #28a745;">+12% this month</p>
                    </div>

                    <div class="summary-card">
                        <div class="summary-card-value card-icon-active" style="color: #28a745;">
                            <i class="fas fa-user-check"></i> <?php echo htmlspecialchars($stats['active_users']); ?>
                        </div>
                        <div class="summary-card-title">Active Users</div>
                        <p class="card-percentage"><?php echo $stats['active_rate']; ?> active rate</p>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-card-value card-icon-pending" style="color: #ff9800;">
                            <i class="fas fa-clock"></i> <?php echo htmlspecialchars($stats['pending_approval']); ?>
                        </div>
                        <div class="summary-card-title">Pending Approval</div>
                        <p class="card-percentage" style="color: #ff9800;">Needs review</p>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-card-value card-icon-suspended" style="color: #dc3545;">
                            <i class="fas fa-ban"></i> <?php echo htmlspecialchars($stats['suspended_users']); ?>
                        </div>
                        <div class="summary-card-title">Suspended Users</div>
                        <p class="card-percentage" style="color: #dc3545;">1.7% of total</p>
                    </div>
                </div>

                <!-- Filter Bar -->
                <form method="GET" class="filter-bar">
                    <div class="filter-group">
                        <!-- Role Filter -->
                        <select name="tab">
                            <option value="all" <?php echo ($current_tab === 'all') ? 'selected' : ''; ?>>All Roles</option>
                            <option value="pending" <?php echo ($current_tab === 'pending') ? 'selected' : ''; ?>>Pending Organizers</option>
                            <option value="organizers" <?php echo ($current_tab === 'organizers') ? 'selected' : ''; ?>>Approved Organizers</option>
                            <option value="students" <?php echo ($current_tab === 'students') ? 'selected' : ''; ?>>Students</option>
                            <option value="banned" <?php echo ($current_tab === 'banned') ? 'selected' : ''; ?>>Suspended</option>
                        </select>
                        
                        <!-- Status Filter (Placeholder) -->
                        <select disabled>
                            <option>All Status</option>
                        </select>
                        
                        <!-- Date Filter (Placeholder) -->
                        <input type="text" placeholder="dd-mm-yyyy" style="max-width: 120px;" disabled>

                        <button type="button" class="btn-reset-filter" onclick="window.location.href='manage_users.php'"><i class="fas fa-sync-alt"></i> Reset Filters</button>
                    </div>
                    
                    <div class="filter-group">
                         <!-- Entries Per Page (Placeholder) -->
                        <label for="entries">Show:</label>
                        <select id="entries" disabled>
                            <option>25 entries</option>
                        </select>
                    </div>
                </form>

                <!-- User List Table -->
                <table class="user-list-table">
                    <thead>
                        <tr>
                            <th style="width: 2%;"></th> <!-- Checkbox column -->
                            <th style="width: 25%;">User</th>
                            <th style="width: 15%;">Role</th>
                            <th style="width: 10%;">Status</th>
                            <th style="width: 10%;">Events Created</th>
                            <th style="width: 10%;">Last Login</th>
                            <th style="width: 15%;">Registration Date</th>
                            <th style="width: 13%;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 30px; color: #777;">
                                    No users found in this category.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user_item): 
                                $user_initial = strtoupper($user_item['name'][0] ?? 'U');
                                $user_status = strtolower($user_item['status']);
                                $user_role = strtolower($user_item['role']);
                            ?>
                                <tr>
                                    <td><input type="checkbox"></td>
                                    <td class="user-col">
                                        <div class="user-avatar-sm" style="background-color: <?php echo ($user_role === 'student' ? '#4a67ff' : ($user_role === 'organizer' ? '#28a745' : '#dc3545')); ?>;"><?php echo $user_initial; ?></div>
                                        <div class="user-details">
                                            <strong><?php echo htmlspecialchars($user_item['name']); ?></strong>
                                            <small><?php echo htmlspecialchars($user_item['email']); ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="role-badge role-<?php echo $user_role; ?>">
                                            <?php echo getUserRoleLabel($user_item['role']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status-tag status-<?php echo $user_status === 'approved' ? 'active' : ($user_status === 'banned' ? 'suspended' : $user_status); ?>">
                                            <?php echo htmlspecialchars(ucwords($user_status === 'approved' ? 'Active' : ($user_status === 'banned' ? 'Suspended' : $user_status))); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($user_item['events_created']); ?></td>
                                    <td><?php echo getTimeAgo($user_item['created_at']); ?></td>
                                    <td><?php echo date('M j, Y', strtotime($user_item['created_at'])); ?></td>
                                    <td>
                                        <?php if ($user_item['role'] === 'organizer' && $user_item['status'] === 'pending'): ?>
                                            <!-- Approve/Reject for PENDING Organizer -->
                                            <form method="POST" style="display: inline-block;">
                                                <input type="hidden" name="user_id" value="<?php echo $user_item['id']; ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <button type="submit" class="action-icon-btn approve-btn" title="Approve"><i class="fas fa-check-circle"></i></button>
                                            </form>
                                            <form method="POST" style="display: inline-block;" onsubmit="return confirm('Rejecting will block access. Are you sure?');">
                                                <input type="hidden" name="user_id" value="<?php echo $user_item['id']; ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <button type="submit" class="action-icon-btn reject-btn" title="Reject"><i class="fas fa-times-circle"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <!-- View Details Button -->
                                            <button class="action-icon-btn" title="View Details" onclick="showUserEvents(<?php echo $user_item['id']; ?>, '<?php echo htmlspecialchars($user_item['name']); ?>')">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            
                                            <!-- Block/Unblock -->
                                            <?php if ($user_item['status'] !== 'banned'): ?>
                                                <form method="POST" style="display: inline-block;" onsubmit="return confirm('Are you sure you want to suspend this user?');">
                                                    <input type="hidden" name="user_id" value="<?php echo $user_item['id']; ?>">
                                                    <input type="hidden" name="action" value="block">
                                                    <button type="submit" class="action-icon-btn reject-btn" title="Suspend"><i class="fas fa-ban"></i></button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display: inline-block;" onsubmit="return confirm('Restore access?');">
                                                    <input type="hidden" name="user_id" value="<?php echo $user_item['id']; ?>">
                                                    <input type="hidden" name="action" value="unblock">
                                                    <button type="submit" class="action-icon-btn approve-btn" title="Unsuspend"><i class="fas fa-undo"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
    
    <!-- User Details Modal (Retained for View Details functionality) -->
    <div id="userDetailsModal" style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4);">
        <div style="background-color: #fefefe; margin: 10% auto; padding: 30px; border: 1px solid #888; width: 80%; max-width: 900px; border-radius: 10px;">
            <span onclick="document.getElementById('userDetailsModal').style.display='none'" style="color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer;">&times;</span>
            <h2><span id="modalUserName"></span> Event History</h2>
            
            <div id="modalContent" style="margin-top: 20px;">
                <!-- Content will be loaded here by JavaScript -->
            </div>
        </div>
    </div>

    <!-- JavaScript function to call get_user_events.php -->
    <script>
    function showUserEvents(userId, userName) {
        document.getElementById('modalUserName').textContent = userName;
        document.getElementById('modalContent').innerHTML = '<p style="text-align:center;"><i class="fas fa-spinner fa-spin"></i> Loading data...</p>';
        document.getElementById('userDetailsModal').style.display = 'block';

        fetch('get_user_events.php?user_id=' + userId)
            .then(response => response.json())
            .then(data => {
                let contentHTML = '';

                // --- 1. Events Created/Organized ---
                if (data.events_created && data.events_created.length > 0) {
                    contentHTML += '<h3><i class="fas fa-calendar-plus" style="color:#6200ea;"></i> Events Organized (' + data.events_created.length + ')</h3>';
                    contentHTML += '<table class="user-list-table" style="margin-bottom: 20px;"><thead><tr><th>Title</th><th>Date</th><th>Status</th></tr></thead><tbody>';
                    data.events_created.forEach(event => {
                        const statusClass = event.status === 'approved' ? 'status-active' : 'status-pending';
                        contentHTML += `<tr>
                            <td>${event.title}</td>
                            <td>${new Date(event.event_date).toLocaleDateString()}</td>
                            <td><span class="status-tag ${statusClass}">${event.status.toUpperCase()}</span></td>
                        </tr>`;
                    });
                    contentHTML += '</tbody></table>';
                } else {
                    contentHTML += '<p style="margin-top: 15px; color: #777;">This user has not organized or created any events.</p>';
                }

                // --- 2. Events Registered ---
                if (data.events_registered && data.events_registered.length > 0) {
                    contentHTML += '<h3><i class="fas fa-list-alt" style="color:#6200ea;"></i> Events Registered (' + data.events_registered.length + ')</h3>';
                    contentHTML += '<table class="user-list-table"><thead><tr><th>Title</th><th>Date</th><th>Payment</th><th>Approval</th></tr></thead><tbody>';
                    data.events_registered.forEach(reg => {
                        const paymentStatus = reg.payment_status === 'paid' ? 'ACTIVE' : 'PENDING';
                        const paymentClass = reg.payment_status === 'paid' ? 'status-active' : 'status-pending';
                        const approvalStatus = reg.approval_status.toUpperCase();
                        const approvalClass = reg.approval_status === 'approved' ? 'status-active' : (reg.approval_status === 'rejected' ? 'status-suspended' : 'status-pending');
                        
                        contentHTML += `<tr>
                            <td>${reg.title}</td>
                            <td>${new Date(reg.event_date).toLocaleDateString()}</td>
                            <td><span class="status-tag ${paymentClass}">${paymentStatus}</span></td>
                            <td><span class="status-tag ${approvalClass}">${approvalStatus}</span></td>
                        </tr>`;
                    });
                    contentHTML += '</tbody></table>';
                } else {
                     contentHTML += '<p style="margin-top: 15px; color: #777;">This user has no event registrations.</p>';
                }

                document.getElementById('modalContent').innerHTML = contentHTML;
            })
            .catch(error => {
                document.getElementById('modalContent').innerHTML = '<p class="alert alert-error">Error loading event data. Please check the network connection and the get_user_events.php file.</p>';
                console.error('Fetch error:', error);
            });
    }
    </script>
</body>
</html>