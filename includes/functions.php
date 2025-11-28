<?php
// Redirect to appropriate dashboard based on role
function redirectToDashboard($role) {
    switch($role) {
        case 'admin':
            header("Location: dashboards/admin/admin_dashboard.php");
            break;
        case 'organizer':
            header("Location: dashboards/organizer/organizer_dashboard.php");
            break;
        case 'student':
            header("Location: dashboards/student/student_dashboard.php");
            break;
        default:
            header("Location: login.php");
    }
    exit();
}

// Sanitize input data
function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Check user role
function getUserRole() {
    return $_SESSION['role'] ?? null;
}

// Logout function
function logout() {
    session_destroy();
    header("Location: login.php");
    exit();
}
?>