<?php
// frontend/components/sidebar.php

$current_page = basename($_SERVER['PHP_SELF']);
$user_name = $_SESSION['user_name'] ?? 'Student';
$user_role = $_SESSION['role'] ?? 'Student';
$initial = strtoupper(substr($user_name, 0, 1)); 

function isActive($link_page, $current_page) {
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
            <span style="font-size: 14px; color: #777;">Student Portal</span>
        </div>
    </div>

    <div class="sidebar-nav">
        <div class="nav-section-title" style="padding: 0 20px 10px; font-size: 12px; text-transform: uppercase; color: #aaa;">NAVIGATION</div>
        <ul>
            <li><a href="student_dashboard.php" class="<?php echo isActive('student_dashboard.php', $current_page); ?>"><i class="fas fa-home"></i> Home</a></li>
            <li><a href="browse_events.php" class="<?php echo isActive('browse_events.php', $current_page); ?>"><i class="fas fa-calendar-alt"></i> Events</a></li>
            <li><a href="register_event.php" class="<?php echo isActive('register_event.php', $current_page); ?>"><i class="fas fa-user-plus"></i> Register</a></li>
            <li><a href="my_registrations.php" class="<?php echo isActive('my_registrations.php', $current_page); ?>"><i class="fas fa-ticket-alt"></i> My Registrations</a></li>
            <li><a href="schedule.php" class="<?php echo isActive('schedule.php', $current_page); ?>"><i class="fas fa-clock"></i> Schedule</a></li>
            <li><a href="results.php" class="<?php echo isActive('results.php', $current_page); ?>"><i class="fas fa-trophy"></i> Results</a></li>
            <li><a href="gallery.php" class="<?php echo isActive('gallery.php', $current_page); ?>"><i class="fas fa-images"></i> Gallery</a></li>
            <li><a href="sponsors.php" class="<?php echo isActive('sponsors.php', $current_page); ?>"><i class="fas fa-handshake"></i> Sponsors</a></li>
            <li><a href="contact.php" class="<?php echo isActive('contact.php', $current_page); ?>"><i class="fas fa-envelope"></i> Contact</a></li>
            <li><a href="about.php" class="<?php echo isActive('about.php', $current_page); ?>"><i class="fas fa-info-circle"></i> About</a></li>
        </ul>

        <div class="nav-section-title" style="padding: 10px 20px; font-size: 12px; text-transform: uppercase; color: #aaa; border-top: 1px solid #eee; margin-top: 15px;">ACCOUNT</div>
        <ul>
            <li><a href="profile.php" class="<?php echo isActive('profile.php', $current_page); ?>"><i class="fas fa-user-circle"></i> Profile</a></li>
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