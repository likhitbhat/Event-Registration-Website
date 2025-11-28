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

// --- 1. FETCH SYSTEM SECURITY STATS ---
$stats = [
    'failed_today' => 0,
    'total_logins_today' => 0,
    'users_no_2fa' => 0,
    'banned_users' => 0
];

try {
    // Failed logins today
    $stats['failed_today'] = $db->query("SELECT COUNT(id) FROM login_history WHERE status = 'failed' AND DATE(login_time) = CURDATE()")->fetchColumn();
    
    // Total logins today
    $stats['total_logins_today'] = $db->query("SELECT COUNT(id) FROM login_history WHERE DATE(login_time) = CURDATE()")->fetchColumn();
    
    // Users without 2FA enabled
    $stats['users_no_2fa'] = $db->query("SELECT COUNT(id) FROM users WHERE two_factor_enabled = 0")->fetchColumn();
    
    // Banned/Suspended Users
    $stats['banned_users'] = $db->query("SELECT COUNT(id) FROM users WHERE status = 'banned'")->fetchColumn();

} catch (PDOException $e) {
    // Handle errors silently
}

// --- 2. FETCH RECENT SYSTEM LOGIN HISTORY (ALL USERS) ---
$system_history = [];
try {
    // We use LEFT JOIN to get the user details. 
    // If user_id is NULL (e.g., login with non-existent email), we still get the log entry.
    $sql = "
        SELECT 
            lh.ip_address, 
            lh.user_agent, 
            lh.status, 
            lh.login_time, 
            lh.user_email,
            u.name AS user_name, 
            u.role AS user_role
        FROM 
            login_history lh
        LEFT JOIN 
            users u ON lh.user_id = u.id
        ORDER BY 
            lh.login_time DESC 
        LIMIT 50
    ";
    $system_history = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $system_history = [];
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security Center - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    
    <style>
        /* --- SECURITY DASHBOARD STYLES --- */
        :root {
            --sec-primary: #6200ea;
            --sec-danger: #dc3545;
            --sec-warning: #ffc107;
            --sec-success: #28a745;
            --sec-dark: #343a40;
        }

        .security-header { margin-bottom: 30px; }
        .security-header h1 { font-size: 32px; color: #333; margin-bottom: 5px; }
        .security-header p { color: #777; }

        /* Stats Cards */
        .sec-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .sec-card {
            background: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid var(--sec-primary);
        }
        .sec-card.danger { border-left-color: var(--sec-danger); }
        .sec-card.warning { border-left-color: var(--sec-warning); }

        .sec-card-info h3 { font-size: 28px; margin: 0; color: #333; font-weight: 800; }
        .sec-card-info p { margin: 5px 0 0; color: #777; font-size: 14px; font-weight: 500; }
        
        .sec-icon {
            width: 50px; height: 50px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px;
            background: #f4f6f9; color: #555;
        }
        .danger .sec-icon { background: #ffebee; color: var(--sec-danger); }

        /* History Table */
        .sec-table-container {
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            overflow: hidden;
            margin-bottom: 30px;
        }
        .sec-table-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .sec-table-header h2 { font-size: 18px; color: #333; margin: 0; font-weight: 700; }
        
        .sec-table { width: 100%; border-collapse: collapse; }
        .sec-table th { background: #f8f9fa; padding: 15px 20px; text-align: left; font-weight: 600; color: #555; font-size: 13px; text-transform: uppercase; }
        .sec-table td { padding: 15px 20px; border-bottom: 1px solid #f0f0f0; font-size: 14px; color: #333; }
        .sec-table tr:hover { background: #fcfcfc; }

        /* Status Badges */
        .login-badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-failed { background: #f8d7da; color: #721c24; }

        .user-meta { display: flex; flex-direction: column; }
        .user-meta strong { font-weight: 600; color: #333; }
        .user-meta span { font-size: 12px; color: #777; }
        .unknown-user { color: #999; font-style: italic; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="security-header">
                <h1>Security Center</h1>
                <p>Monitor system-wide access, failed logins, and account vulnerabilities.</p>
            </div>

            <div class="sec-stats-grid">
                <div class="sec-card danger">
                    <div class="sec-card-info">
                        <h3><?php echo $stats['failed_today']; ?></h3>
                        <p>Failed Logins Today</p>
                    </div>
                    <div class="sec-icon"><i class="fas fa-exclamation-triangle"></i></div>
                </div>
                <div class="sec-card">
                    <div class="sec-card-info">
                        <h3><?php echo $stats['total_logins_today']; ?></h3>
                        <p>Total Logins Today</p>
                    </div>
                    <div class="sec-icon"><i class="fas fa-sign-in-alt"></i></div>
                </div>
                <div class="sec-card warning">
                    <div class="sec-card-info">
                        <h3><?php echo $stats['users_no_2fa']; ?></h3>
                        <p>Users Without 2FA</p>
                    </div>
                    <div class="sec-icon"><i class="fas fa-user-shield"></i></div>
                </div>
                <div class="sec-card">
                    <div class="sec-card-info">
                        <h3><?php echo $stats['banned_users']; ?></h3>
                        <p>Banned Users</p>
                    </div>
                    <div class="sec-icon"><i class="fas fa-ban"></i></div>
                </div>
            </div>

            <div class="sec-table-container">
                <div class="sec-table-header">
                    <h2><i class="fas fa-history" style="margin-right: 10px; color: #6200ea;"></i> Recent System Login Activity</h2>
                    <button onclick="window.location.reload()" style="background:none; border:none; color:#6200ea; cursor:pointer;"><i class="fas fa-sync-alt"></i> Refresh</button>
                </div>
                <table class="sec-table">
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>IP Address</th>
                            <th>Time</th>
                            <th>Device Info</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($system_history)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 30px; color: #777;">No login history found. (Ensure login.php is logging data)</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($system_history as $log): ?>
                                <tr>
                                    <td>
                                        <span class="login-badge badge-<?php echo strtolower($log['status']); ?>">
                                            <?php echo strtoupper($log['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($log['user_name']): ?>
                                            <div class="user-meta">
                                                <strong><?php echo htmlspecialchars($log['user_name']); ?></strong>
                                                <span><?php echo htmlspecialchars($log['user_email']); ?></span>
                                            </div>
                                        <?php else: ?>
                                            <div class="user-meta">
                                                <strong class="unknown-user">Unknown / Failed</strong>
                                                <span><?php echo htmlspecialchars($log['user_email']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($log['user_role']): ?>
                                            <span style="font-weight: 600; color: #555; text-transform: capitalize;"><?php echo htmlspecialchars($log['user_role']); ?></span>
                                        <?php else: ?>
                                            <span style="color: #ccc;">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($log['ip_address']); ?></td>
                                    <td><?php echo date('M d, h:i A', strtotime($log['login_time'])); ?></td>
                                    <td title="<?php echo htmlspecialchars($log['user_agent']); ?>">
                                        <?php 
                                            // Simple browser detection for display
                                            $ua = $log['user_agent'];
                                            if (strpos($ua, 'Chrome') !== false) echo '<i class="fab fa-chrome"></i> Chrome';
                                            elseif (strpos($ua, 'Firefox') !== false) echo '<i class="fab fa-firefox"></i> Firefox';
                                            elseif (strpos($ua, 'Safari') !== false) echo '<i class="fab fa-safari"></i> Safari';
                                            elseif (strpos($ua, 'Edge') !== false) echo '<i class="fab fa-edge"></i> Edge';
                                            else echo 'Other';
                                        ?>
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
</body>
</html>