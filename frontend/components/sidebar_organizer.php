<?php
// frontend/components/sidebar_organizer.php

$current_page = basename($_SERVER['PHP_SELF']);
$user_name = $_SESSION['user_name'] ?? 'Organizer';
$user_role = $_SESSION['role'] ?? 'Organizer';
$initial = strtoupper(substr($user_name, 0, 1)); 

function isActive($link_page, $current_page) {
    if ($link_page === 'manage_my_events.php') {
        if ($current_page === 'participants.php' || $current_page === 'export_participants.php') {
            return 'active';
        }
    }
    if ($link_page === 'download_reports.php' && $current_page === 'download_reports.php') {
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
            <span style="font-size: 14px; color: #777;">Event Organizer</span>
        </div>
    </div>

    <div class="sidebar-nav">
        <div class="nav-section-title" style="padding: 0 20px 10px; font-size: 12px; text-transform: uppercase; color: #aaa;">EVENT MANAGEMENT</div>
        <ul>
            <li><a href="organizer_dashboard.php" class="<?php echo isActive('organizer_dashboard.php', $current_page); ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="create_event.php" class="<?php echo isActive('create_event.php', $current_page); ?>"><i class="fas fa-calendar-plus"></i> Create New Event</a></li>
            <li><a href="manage_my_events.php" class="<?php echo isActive('manage_my_events.php', $current_page); ?>"><i class="fas fa-list-alt"></i> Manage My Events</a></li>
            <li><a href="events_gallery.php" class="<?php echo isActive('events_gallery.php', $current_page); ?>"><i class="fas fa-images"></i> Events Gallery</a></li>
            <li><a href="winners.php" class="<?php echo isActive('winners.php', $current_page); ?>"><i class="fas fa-trophy"></i> Announce Winners</a></li>
        </ul>
        
        <div class="nav-section-title" style="padding: 10px 20px; font-size: 12px; text-transform: uppercase; color: #aaa; border-top: 1px solid #eee; margin-top: 15px;">REPORTS & TOOLS</div>
        <ul>
            <li><a href="download_reports.php" class="<?php echo isActive('download_reports.php', $current_page); ?>"><i class="fas fa-download"></i> Download Reports</a></li>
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