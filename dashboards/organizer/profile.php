<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK: Ensure user is logged in and is an Organizer ---
if (!isLoggedIn() || getUserRole() !== 'organizer') {
    header("Location: ../../login.php");
    exit();
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$current_tab = sanitizeInput($_GET['tab'] ?? 'details');

// --- FETCH CURRENT ORGANIZER DATA ---
$user = [];
try {
    $stmt = $db->prepare("SELECT name, email, phone, college, role, status FROM users WHERE id = ?");
    $stmt->execute([$organizer_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Could not load profile data.";
}

// Ensure data is loaded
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

    if (empty($name) || empty($college)) {
        $error_message = "Name and College fields are required.";
    } else {
        try {
            $stmt = $db->prepare("UPDATE users SET name = ?, phone = ?, college = ? WHERE id = ?");
            $stmt->execute([$name, $phone, $college, $organizer_id]);
            
            // Update session data
            $_SESSION['user_name'] = $name;
            
            // Refresh user data
            $stmt = $db->prepare("SELECT name, email, phone, college, role, status FROM users WHERE id = ?");
            $stmt->execute([$organizer_id]);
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

    // Re-fetch password hash
    $pass_stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
    $pass_stmt->execute([$organizer_id]);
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
            $stmt->execute([$new_password_hash, $organizer_id]);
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
    <title>Organizer Profile - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* --- IN-BUILT CSS FOR PROFILE PAGE --- */
        
        .profile-page-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 30px 0;
        }

        /* Profile Header Card */
        .profile-header-card {
            background: #fff;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            margin-bottom: 30px;
        }

        .profile-avatar-lg {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background-color: #6200ea;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            font-weight: 700;
            flex-shrink: 0;
            margin-right: 25px;
        }

        .profile-details h1 {
            font-size: 32px;
            color: #333;
            margin: 0 0 5px 0;
        }

        .profile-details p {
            font-size: 16px;
            color: #555;
            margin: 0;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Status Badge */
        .status-badge {
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .status-approved { background-color: #d4edda; color: #155724; }
        .status-pending { background-color: #fff3cd; color: #856404; }

        /* Tab Navigation */
        .profile-tabs {
            display: flex;
            margin-bottom: 30px;
            border-bottom: 1px solid #eee;
            gap: 10px;
        }

        .profile-tab-button {
            padding: 12px 25px;
            font-size: 16px;
            font-weight: 600;
            color: #777;
            background: none;
            border: none;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.2s;
            text-decoration: none;
        }

        .profile-tab-button.active {
            color: #6200ea;
            border-bottom-color: #6200ea;
            background-color: #f9f9ff;
        }
        
        .profile-tab-button:hover {
            color: #6200ea;
        }

        /* Tab Content Area */
        .profile-tab-content {
            background-color: #fff;
            border-radius: 10px;
            padding: 35px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .profile-form-section h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        /* Form Grid Layout */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 25px;
        }

        .form-group-profile {
            margin-bottom: 10px;
        }

        .form-group-profile label {
            display: block;
            font-weight: 600;
            color: #555;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group-profile input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 15px;
            box-sizing: border-box;
            transition: border-color 0.3s;
        }

        .form-group-profile input:focus {
            border-color: #6200ea;
            outline: none;
        }

        .form-group-profile input:disabled {
            background-color: #f9f9f9;
            cursor: not-allowed;
            color: #888;
        }

        /* Submit Button */
        .btn-primary-submit {
            padding: 12px 30px;
            background-color: #6200ea;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s;
            margin-top: 10px;
            display: inline-block;
        }

        .btn-primary-submit:hover {
            background-color: #4c00b0;
        }
        
        /* Alerts */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Responsive */
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            .profile-header-card {
                flex-direction: column;
                text-align: center;
            }
            .profile-avatar-lg {
                margin-right: 0;
                margin-bottom: 15px;
            }
            .profile-details p {
                justify-content: center;
            }
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="profile-page-container">
                
                <div class="profile-header-card">
                    <div class="profile-avatar-lg"><?php echo $initial; ?></div>
                    <div class="profile-details">
                        <h1><?php echo htmlspecialchars($user['name']); ?></h1>
                        <p>
                            <?php echo htmlspecialchars(ucwords($user['role'])); ?> 
                            &nbsp;|&nbsp; Status: <span class="status-badge status-<?php echo strtolower($user['status']); ?>"><?php echo htmlspecialchars(ucfirst($user['status'])); ?></span>
                        </p>
                    </div>
                </div>
                
                <?php if ($success_message): ?>
                    <div class="alert alert-success"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="profile-tabs">
                    <a href="?tab=details" class="profile-tab-button <?php echo ($current_tab === 'details') ? 'active' : ''; ?>">
                        <i class="fas fa-user"></i> Profile Details
                    </a>
                    <a href="?tab=security" class="profile-tab-button <?php echo ($current_tab === 'security') ? 'active' : ''; ?>">
                        <i class="fas fa-lock"></i> Security & Password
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
                                        <label for="email">Email (Cannot be changed)</label>
                                        <input type="email" id="email" name="email" value="<?php echo $form_email; ?>" disabled>
                                    </div>
                                    <div class="form-group-profile">
                                        <label for="phone">Phone Number</label>
                                        <input type="tel" id="phone" name="phone" value="<?php echo $form_phone; ?>">
                                    </div>
                                    <div class="form-group-profile">
                                        <label for="college">College/Institution *</label>
                                        <input type="text" id="college" name="college" value="<?php echo $form_college; ?>" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn-primary-submit">Save Details</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($current_tab === 'security'): ?>
                        <div class="profile-form-section">
                            <h2>Change Password</h2>
                            <p style="color:#666; margin-bottom:20px;">Ensure your account is secure by using a strong password.</p>
                            <form method="POST">
                                <input type="hidden" name="update_password" value="1">
                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label for="current_password">Current Password</label>
                                        <input type="password" id="current_password" name="current_password" required>
                                    </div>
                                </div>
                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label for="new_password">New Password (Min 6 chars)</label>
                                        <input type="password" id="new_password" name="new_password" required>
                                    </div>
                                    <div class="form-group-profile">
                                        <label for="confirm_password">Confirm New Password</label>
                                        <input type="password" id="confirm_password" name="confirm_password" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn-primary-submit" style="background-color: #dc3545;">Update Password</button>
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