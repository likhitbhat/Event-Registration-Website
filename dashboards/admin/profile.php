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
$current_tab = sanitizeInput($_GET['tab'] ?? 'details');

// --- FETCH CURRENT ADMIN DATA ---
$user = [];
try {
    $stmt = $db->prepare("SELECT name, email, phone, college, role, status FROM users WHERE id = ?");
    $stmt->execute([$admin_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Could not load profile data.";
}

if (!$user) {
    header("Location: ../../logout.php");
    exit();
}

// --- HANDLE FORM SUBMISSION: DETAILS UPDATE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_details'])) {
    $current_tab = 'details';
    $name = sanitizeInput($_POST['name']);
    $phone = sanitizeInput($_POST['phone']);
    $college = sanitizeInput($_POST['college']);

    if (empty($name)) {
        $error_message = "Name is required.";
    } else {
        try {
            $stmt = $db->prepare("UPDATE users SET name = ?, phone = ?, college = ? WHERE id = ?");
            $stmt->execute([$name, $phone, $college, $admin_id]);
            
            // Update session data immediately
            $_SESSION['user_name'] = $name;
            
            // Re-fetch user data to display the updated values
            $stmt = $db->prepare("SELECT name, email, phone, college, role, status FROM users WHERE id = ?");
            $stmt->execute([$admin_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $success_message = "Profile details updated successfully!";
        } catch (PDOException $e) {
            $error_message = "Update failed: " . $e->getMessage();
        }
    }
}

// --- HANDLE FORM SUBMISSION: PASSWORD UPDATE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_password'])) {
    $current_tab = 'security';
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    $pass_stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
    $pass_stmt->execute([$admin_id]);
    $password_hash = $pass_stmt->fetchColumn();

    if (!password_verify($current_password, $password_hash)) {
        $error_message = "Current password is incorrect.";
    } elseif (strlen($new_password) < 6) {
        $error_message = "New password must be at least 6 characters long.";
    } elseif ($new_password !== $confirm_password) {
        $error_message = "New passwords do not match.";
    } else {
        try {
            $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$new_password_hash, $admin_id]);
            $success_message = "Password updated successfully!";
        } catch (PDOException $e) {
            $error_message = "Password update failed: " . $e->getMessage();
        }
    }
}

// Initial/default values for forms
$form_name = htmlspecialchars($_POST['name'] ?? $user['name']);
$form_email = htmlspecialchars($user['email']);
$form_phone = htmlspecialchars($_POST['phone'] ?? $user['phone']);
$form_college = htmlspecialchars($_POST['college'] ?? $user['college']);
$initial = strtoupper(substr($user['name'], 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    </head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="profile-page-container">
                
                <div class="profile-header-card">
                    <div class="profile-avatar-lg"><?php echo $initial; ?></div>
                    <div class="profile-details">
                        <h1><?php echo htmlspecialchars($user['name']); ?></h1>
                        <p><?php echo htmlspecialchars(ucwords($user['role'])); ?> | Status: <?php echo htmlspecialchars(ucwords($user['status'])); ?></p>
                    </div>
                </div>
                
                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="profile-tabs">
                    <a href="?tab=details" class="profile-tab-button <?php echo ($current_tab === 'details') ? 'active' : ''; ?>">
                        Profile Details
                    </a>
                    <a href="?tab=security" class="profile-tab-button <?php echo ($current_tab === 'security') ? 'active' : ''; ?>">
                        Security & Password
                    </a>
                </div>

                <div class="profile-tab-content">
                    
                    <?php if ($current_tab === 'details'): ?>
                        <div class="profile-form-section">
                            <h2>Update Personal Information</h2>
                            <form method="POST">
                                <input type="hidden" name="update_details" value="1">
                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label for="name">Full Name *</label>
                                        <input type="text" id="name" name="name" value="<?php echo $form_name; ?>" required>
                                    </div>
                                    <div class="form-group-profile">
                                        <label for="email">Email (Immutable)</label>
                                        <input type="email" id="email" name="email" value="<?php echo $form_email; ?>" disabled>
                                    </div>
                                    <div class="form-group-profile">
                                        <label for="phone">Phone Number</label>
                                        <input type="tel" id="phone" name="phone" value="<?php echo $form_phone; ?>">
                                    </div>
                                    <div class="form-group-profile">
                                        <label for="college">College/Institution (Optional)</label>
                                        <input type="text" id="college" name="college" value="<?php echo $form_college; ?>">
                                    </div>
                                </div>
                                <button type="submit" class="btn-primary-submit">Save Details</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($current_tab === 'security'): ?>
                        <div class="profile-form-section">
                            <h2>Change Password</h2>
                            <form method="POST">
                                <input type="hidden" name="update_password" value="1">
                                <div class="form-group-profile">
                                    <label for="current_password">Current Password</label>
                                    <input type="password" id="current_password" name="current_password" required>
                                </div>
                                <div class="form-group-profile">
                                    <label for="new_password">New Password (Min 6 characters)</label>
                                    <input type="password" id="new_password" name="new_password" required>
                                </div>
                                <div class="form-group-profile">
                                    <label for="confirm_password">Confirm New Password</label>
                                    <input type="password" id="confirm_password" name="confirm_password" required>
                                </div>
                                <button type="submit" class="btn-primary-submit">Change Password</button>
                            </form>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>