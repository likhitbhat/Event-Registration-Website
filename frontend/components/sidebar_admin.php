<?php
// frontend/components/sidebar_admin.php

$current_page = basename($_SERVER['PHP_SELF']);
$user_name = $_SESSION['user_name'] ?? 'System Admin';
$user_role = $_SESSION['role'] ?? 'Admin';
$initial = strtoupper(substr($user_name, 0, 1)); 

function isActive($link_page, $current_page) {
    if ($link_page === 'manage_users.php' && ($current_page === 'manage_users.php' || $current_page === 'approve_organizers.php')) {
        return 'active';
    }
    return ($link_page === $current_page) ? 'active' : '';
}
?>

<div class="sidebar">
    <div class="sidebar-header">
        <div class="brand-icon" style="width: 35px; height: 35px; background: #6200ea; border-radius: 8px; display: flex; align-items: center; justify-content: center; margin-right: 10px;">
            <i class="fas fa-calendar-check" style="color: white; font-size: 18px;"></i>
        </div>
        <div class="brand-text">
            <h2>FESdmIT</h2>
            <span style="font-size: 14px; color: #777;">System Admin Panel</span>
        </div>
    </div>

    <div class="sidebar-nav">
        <div class="nav-section-title" style="padding: 0 20px 10px; font-size: 12px; text-transform: uppercase; color: #aaa;">ADMIN PANEL</div>
        <ul>
            <li><a href="admin_dashboard.php" class="<?php echo isActive('admin_dashboard.php', $current_page); ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="manage_users.php" class="<?php echo isActive('manage_users.php', $current_page); ?>"><i class="fas fa-users"></i> User Management</a></li>
            <li><a href="manage_events.php" class="<?php echo isActive('manage_events.php', $current_page); ?>"><i class="fas fa-calendar-check"></i> Event Moderation</a></li>
            <li><a href="system_settings.php" class="<?php echo isActive('system_settings.php', $current_page); ?>"><i class="fas fa-cogs"></i> System Settings</a></li>
            <li><a href="analytics.php" class="<?php echo isActive('analytics.php', $current_page); ?>"><i class="fas fa-chart-line"></i> Analytics & Reports</a></li>
            <li><a href="security.php" class="<?php echo isActive('security.php', $current_page); ?>"><i class="fas fa-shield-alt"></i> Security Center</a></li>
            <li><a href="notifications.php" class="<?php echo isActive('notifications.php', $current_page); ?>"><i class="fas fa-bell"></i> Notifications</a></li> 
        </ul>
        
        <div class="nav-section-title" style="padding: 10px 20px; font-size: 12px; text-transform: uppercase; color: #aaa; border-top: 1px solid #eee; margin-top: 15px;">MAINTENANCE</div>
        <ul>
            <li><a href="backup_restore.php" class="<?php echo isActive('backup_restore.php', $current_page); ?>"><i class="fas fa-database"></i> Backup & Restore</a></li>
            <li><a href="logs.php" class="<?php echo isActive('logs.php', $current_page); ?>"><i class="fas fa-bug"></i> Audit Logs</a></li>
        </ul>

        <div class="nav-section-title" style="padding: 10px 20px; font-size: 12px; text-transform: uppercase; color: #aaa; border-top: 1px solid #eee; margin-top: 15px;">ACCOUNT</div>
        <ul>
            <li><a href="profile.php" class="<?php echo isActive('profile.php', $current_page); ?>"><i class="fas fa-user-circle"></i> Profile Settings</a></li>
        </ul>
    </div>

    <div class="sidebar-user-info">
        <div class="user-avatar"><?php echo htmlspecialchars($initial); ?></div>
        <div class="user-details">
            <span class="user-name"><?php echo htmlspecialchars($user_name); ?></span>
            <span class="user-role"><?php echo htmlspecialchars(ucwords($user_role)); ?></span>
        </div>
        <a href="../../logout.php" style="margin-left: auto; color: #ff4d4f; text-decoration: none; font-size: 18px;" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
    </div>
</div>