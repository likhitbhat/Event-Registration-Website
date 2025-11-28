<?php
// frontend/components/header_dashboard.php

// Ensure session is active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_initial = $_SESSION['user_name'][0] ?? 'U';
$user_role = $_SESSION['role'] ?? 'student'; // Default to student if not set

// --- 1. Dynamic Search Logic ---
// Determine where the search bar sends the user based on their role
$search_action = '#';
$search_placeholder = "Search...";

switch ($user_role) {
    case 'admin':
        // Admin searches the User List by default
        $search_action = 'manage_users.php'; 
        $search_placeholder = "Search users by name/email...";
        break;
    case 'organizer':
        // Organizer searches their own events
        $search_action = 'manage_my_events.php'; 
        $search_placeholder = "Search your events...";
        break;
    case 'student':
    default:
        // Students search for events to join
        $search_action = 'browse_events.php';
        $search_placeholder = "Search for events...";
        break;
}
?>

<style>
    /* Profile Link Styles */
    .user-profile-link {
        text-decoration: none;
        cursor: pointer;
        display: block;
    }
    
    .user-profile-link .user-profile-avatar {
        transition: transform 0.2s, box-shadow 0.2s;
    }

    .user-profile-link:hover .user-profile-avatar {
        transform: scale(1.05);
        box-shadow: 0 0 0 3px rgba(98, 0, 234, 0.2); /* Purple glow */
    }

    /* Notification Dropdown Styles (Preserved) */
    .notification-wrapper { position: relative; display: inline-block; }
    .notification-dropdown { display: none; position: absolute; right: 0; top: 50px; width: 320px; background: white; border-radius: 8px; box-shadow: 0 4px 20px rgba(0,0,0,0.15); z-index: 1100; border: 1px solid #eee; }
    .notification-dropdown.active { display: block; }
    .dropdown-header { padding: 15px; border-bottom: 1px solid #eee; font-weight: 700; color: #333; display: flex; justify-content: space-between; align-items: center; }
    .dropdown-content { max-height: 350px; overflow-y: auto; }
    .notification-item { padding: 12px 15px; border-bottom: 1px solid #f5f5f5; transition: background 0.2s; display: flex; gap: 10px; }
    .notification-item:hover { background-color: #f9f9fc; }
    .notification-item.unread { background-color: #f0f4ff; }
    .notif-icon { width: 8px; height: 8px; border-radius: 50%; background-color: #6200ea; margin-top: 6px; flex-shrink: 0; }
    .notif-details h4 { margin: 0 0 4px 0; font-size: 14px; color: #333; }
    .notif-details p { margin: 0 0 4px 0; font-size: 13px; color: #666; line-height: 1.4; }
    .notif-time { font-size: 11px; color: #999; }
    .dropdown-footer { padding: 10px; text-align: center; border-top: 1px solid #eee; font-size: 13px; }
    .dropdown-footer a { color: #6200ea; text-decoration: none; font-weight: 600; }
    .notification-badge { display: none; position: absolute; top: -5px; right: -5px; background-color: #ff4d4f; color: #fff; font-size: 10px; padding: 3px 6px; border-radius: 50%; line-height: 1; }
</style>

<div class="dashboard-header">
    
    <form method="GET" action="<?php echo htmlspecialchars($search_action); ?>" class="search-bar">
        <i class="fas fa-search"></i>
        <input type="text" name="search" placeholder="<?php echo $search_placeholder; ?>" value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
    </form>

    <div class="header-icons">
        <div class="notification-wrapper">
            <button class="icon-button" onclick="toggleNotifications()">
                <i class="fas fa-bell"></i>
                <span id="notif-badge" class="notification-badge">0</span>
            </button>
            
            <div id="notification-dropdown" class="notification-dropdown">
                <div class="dropdown-header">
                    Notifications
                    <span id="header-count" style="font-size:12px; background:#6200ea; padding:2px 6px; border-radius:10px; color: white;">0 New</span>
                </div>
                <div id="notification-list" class="dropdown-content">
                    <div style="padding:20px; text-align:center; color:#999;">Loading...</div>
                </div>
                <div class="dropdown-footer">
                    <a href="<?php echo ($user_role === 'admin') ? 'notifications.php' : '#'; ?>">View All Notifications</a>
                </div>
            </div>
        </div>

        <a href="profile.php" class="user-profile-link" title="Go to Profile">
            <div class="user-profile-avatar">
                <?php echo htmlspecialchars(strtoupper($user_initial)); ?>
            </div>
        </a>
    </div>
</div>

<script>
    // Notification Logic (Preserved)
    const POLL_INTERVAL = 30000; 

    function fetchNotifications() {
        // Use absolute path from root to ensure it works from any subfolder
        fetch('/fesdmit/backend/api/get_notifications.php')
            .then(response => response.json())
            .then(data => {
                updateNotificationUI(data);
            })
            .catch(err => console.error('Notification fetch error:', err));
    }

    function updateNotificationUI(data) {
        const badge = document.getElementById('notif-badge');
        const list = document.getElementById('notification-list');
        const headerCount = document.getElementById('header-count');

        if (data.count > 0) {
            badge.innerText = data.count;
            badge.style.display = 'block';
            headerCount.innerText = data.count + ' New';
            headerCount.style.display = 'inline-block';
        } else {
            badge.style.display = 'none';
            headerCount.style.display = 'none';
        }

        if (data.notifications.length === 0) {
            list.innerHTML = '<div style="padding:20px; text-align:center; color:#999;">No new notifications</div>';
        } else {
            let html = '';
            data.notifications.forEach(notif => {
                const unreadClass = notif.is_read == 0 ? 'unread' : '';
                const unreadDot = notif.is_read == 0 ? '<div class="notif-icon"></div>' : '';
                
                // Basic HTML escaping for security
                const safeTitle = notif.title.replace(/</g, "&lt;").replace(/>/g, "&gt;");
                const safeMsg = notif.message.replace(/</g, "&lt;").replace(/>/g, "&gt;");

                html += `
                <div class="notification-item ${unreadClass}">
                    ${unreadDot}
                    <div class="notif-details">
                        <h4>${safeTitle}</h4>
                        <p>${safeMsg}</p>
                        <span class="notif-time">${notif.time_ago}</span>
                    </div>
                </div>`;
            });
            list.innerHTML = html;
        }
    }

    function toggleNotifications() {
        const dropdown = document.getElementById('notification-dropdown');
        dropdown.classList.toggle('active');
    }

    window.addEventListener('click', function(e) {
        if (!e.target.closest('.notification-wrapper')) {
            document.getElementById('notification-dropdown').classList.remove('active');
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        fetchNotifications();
        setInterval(fetchNotifications, POLL_INTERVAL);
    });
</script>