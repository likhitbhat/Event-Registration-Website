<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK: Ensure user is logged in and is a Student ---
if (!isLoggedIn() || getUserRole() !== 'student') {
    header("Location: ../../login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$current_tab = sanitizeInput($_GET['tab'] ?? 'details');

// --- FETCH CURRENT STUDENT DATA ---
$user = [];
try {
    $stmt = $db->prepare("SELECT name, email, phone, college, role, status, bio, skills, linkedin_url, github_url, profile_image, created_at FROM users WHERE id = ?");
    $stmt->execute([$student_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Fetch stats for the student (e.g., events registered)
    $stats_stmt = $db->prepare("SELECT COUNT(*) FROM event_registrations WHERE student_id = ?");
    $stats_stmt->execute([$student_id]);
    $events_registered = $stats_stmt->fetchColumn();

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
    $bio = sanitizeInput($_POST['bio']);
    $skills = sanitizeInput($_POST['skills']);
    $linkedin = sanitizeInput($_POST['linkedin']);
    $github = sanitizeInput($_POST['github']);

    // Handle File Upload (Profile Picture)
    $profile_image_path = $user['profile_image']; // Default to existing
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
        $target_dir = "../../frontend/assets/uploads/profiles/";
        if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        
        $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array(strtolower($ext), $allowed)) {
            $new_name = "student_" . $student_id . "_" . time() . "." . $ext;
            if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $target_dir . $new_name)) {
                $profile_image_path = "uploads/profiles/" . $new_name;
            }
        } else {
            $error_message = "Invalid file type. Only JPG, PNG, GIF allowed.";
        }
    }

    if (empty($name) || empty($college)) {
        $error_message = "Name and College fields are required.";
    } else {
        try {
            $sql = "UPDATE users SET name=?, phone=?, college=?, bio=?, skills=?, linkedin_url=?, github_url=?, profile_image=? WHERE id=?";
            $stmt = $db->prepare($sql);
            $stmt->execute([$name, $phone, $college, $bio, $skills, $linkedin, $github, $profile_image_path, $student_id]);
            
            // Update session data
            $_SESSION['user_name'] = $name;
            
            // Refresh page to show changes
            header("Location: profile.php?success=1");
            exit();
            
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
    $pass_stmt->execute([$student_id]);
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
            $stmt->execute([$new_password_hash, $student_id]);
            $success_message = "Password updated successfully!";
        } catch (PDOException $e) {
            $error_message = "Password update failed: " . $e->getMessage();
        }
    }
}

// Check for success flag from redirect
if (isset($_GET['success'])) {
    $success_message = "Profile details updated successfully!";
}

// Prepare display variables
$form_name = htmlspecialchars($user['name']);
$form_email = htmlspecialchars($user['email']);
$form_phone = htmlspecialchars($user['phone']);
$form_college = htmlspecialchars($user['college']);
$initial = strtoupper(substr($user['name'], 0, 1));
$avatar_url = !empty($user['profile_image']) ? "../../frontend/assets/" . $user['profile_image'] : null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Profile - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* --- IN-BUILT CSS FOR PROFILE PAGE --- */
        
        .profile-page-container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 30px 0;
        }

        /* Layout Grid */
        .profile-grid {
            display: grid;
            grid-template-columns: 350px 1fr;
            gap: 30px;
            align-items: start;
        }

        /* Left Column: Profile Card */
        .profile-card-modern {
            background: #fff;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            text-align: center;
            position: sticky;
            top: 100px;
        }

        .profile-cover {
            height: 120px;
            background: linear-gradient(135deg, #6200ea 0%, #9c27b0 100%);
        }

        .profile-avatar-wrapper {
            margin-top: -60px;
            display: inline-block;
            position: relative;
        }

        .profile-avatar-large {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 5px solid #fff;
            background-color: #f0f2f5;
            object-fit: cover;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 50px;
            font-weight: 700;
            color: #6200ea;
        }

        .profile-name-section {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
        }
        .profile-name-section h2 { margin: 0; font-size: 22px; color: #333; }
        .profile-name-section p { margin: 5px 0 0; color: #666; font-size: 14px; }
        
        .role-badge {
            background-color: #e6e9ff; color: #4a67ff;
            padding: 4px 10px; border-radius: 4px; font-size: 12px; font-weight: 600; text-transform: uppercase;
            display: inline-block; margin-top: 5px;
        }

        .profile-stats-row {
            display: flex;
            justify-content: space-around;
            padding: 20px;
            border-bottom: 1px solid #eee;
        }
        .p-stat-item strong { display: block; font-size: 20px; color: #6200ea; }
        .p-stat-item span { font-size: 12px; color: #777; text-transform: uppercase; }

        .profile-info-list {
            padding: 20px;
            text-align: left;
        }
        .info-item { margin-bottom: 15px; font-size: 14px; color: #555; display: flex; gap: 10px; align-items: center; }
        .info-item i { color: #6200ea; width: 20px; text-align: center; }
        .info-item a { color: #6200ea; text-decoration: none; }
        .info-item a:hover { text-decoration: underline; }

        /* Right Column: Settings Card */
        .settings-card {
            background: #fff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }
        .settings-card h3 { margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 25px; font-size: 20px; color: #333; }

        /* Form Styling */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        .form-group-profile { margin-bottom: 15px; }
        .form-group-profile label { display: block; font-weight: 600; color: #555; margin-bottom: 8px; font-size: 14px; }
        .form-group-profile input, .form-group-profile textarea {
            width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 15px; box-sizing: border-box; transition: border-color 0.3s;
        }
        .form-group-profile input:focus, .form-group-profile textarea:focus { border-color: #6200ea; outline: none; }
        .form-group-profile input:disabled { background-color: #f9f9f9; cursor: not-allowed; }

        /* Buttons */
        .btn-primary-submit {
            padding: 12px 30px; background-color: #6200ea; color: white; border: none; border-radius: 6px; font-size: 16px; font-weight: 600; cursor: pointer; transition: background-color 0.3s; display: inline-block;
        }
        .btn-primary-submit:hover { background-color: #4c00b0; }

        /* Alerts */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 500; }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* Responsive */
        @media (max-width: 900px) {
            .profile-grid { grid-template-columns: 1fr; }
            .profile-card-modern { position: static; margin-bottom: 30px; }
        }
        @media (max-width: 600px) {
            .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="profile-page-container">
                
                <?php if ($success_message): ?>
                    <div class="alert alert-success"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="profile-grid">
                    <div class="profile-card-modern">
                        <div class="profile-cover"></div>
                        <div class="profile-avatar-wrapper">
                            <?php if ($avatar_url): ?>
                                <img src="<?php echo htmlspecialchars($avatar_url); ?>" alt="Profile" class="profile-avatar-large">
                            <?php else: ?>
                                <div class="profile-avatar-large"><?php echo $initial; ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="profile-name-section">
                            <h2><?php echo htmlspecialchars($user['name']); ?></h2>
                            <p class="role-badge"><?php echo ucfirst($user['role']); ?></p>
                            <?php if($user['bio']): ?>
                                <p style="margin-top:10px; font-style:italic; color:#777; font-size:13px;">"<?php echo htmlspecialchars($user['bio']); ?>"</p>
                            <?php endif; ?>
                        </div>

                        <div class="profile-stats-row">
                            <div class="p-stat-item">
                                <strong><?php echo $events_registered; ?></strong>
                                <span>Events</span>
                            </div>
                            <div class="p-stat-item">
                                <strong><?php echo date('M Y', strtotime($user['created_at'])); ?></strong>
                                <span>Joined</span>
                            </div>
                        </div>

                        <div class="profile-info-list">
                            <div class="info-item"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?></div>
                            <div class="info-item"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($user['phone'] ?? 'Not set'); ?></div>
                            <div class="info-item"><i class="fas fa-university"></i> <?php echo htmlspecialchars($user['college']); ?></div>
                            
                            <?php if($user['linkedin_url']): ?>
                                <div class="info-item"><i class="fab fa-linkedin"></i> <a href="<?php echo htmlspecialchars($user['linkedin_url']); ?>" target="_blank">LinkedIn Profile</a></div>
                            <?php endif; ?>
                            
                            <?php if($user['github_url']): ?>
                                <div class="info-item"><i class="fab fa-github"></i> <a href="<?php echo htmlspecialchars($user['github_url']); ?>" target="_blank">GitHub Profile</a></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="profile-edit-section">
                        
                        <div class="settings-card">
                            <h3><i class="fas fa-user-edit"></i> Edit Profile</h3>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="update_details" value="1">
                                
                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label>Full Name</label>
                                        <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                                    </div>
                                    <div class="form-group-profile">
                                        <label>Phone</label>
                                        <input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>">
                                    </div>
                                    <div class="form-group-profile">
                                        <label>College / Institution</label>
                                        <input type="text" name="college" value="<?php echo htmlspecialchars($user['college']); ?>" required>
                                    </div>
                                    <div class="form-group-profile">
                                        <label>Update Profile Picture</label>
                                        <input type="file" name="profile_image" accept="image/*">
                                    </div>
                                </div>

                                <div class="form-group-profile">
                                    <label>Bio / About Me</label>
                                    <textarea name="bio" rows="3"><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                                </div>

                                <div class="form-group-profile">
                                    <label>Skills (Comma separated)</label>
                                    <input type="text" name="skills" value="<?php echo htmlspecialchars($user['skills'] ?? ''); ?>" placeholder="e.g. Coding, Photography, Debate">
                                </div>

                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label>LinkedIn URL</label>
                                        <input type="url" name="linkedin" value="<?php echo htmlspecialchars($user['linkedin_url'] ?? ''); ?>">
                                    </div>
                                    <div class="form-group-profile">
                                        <label>GitHub/Portfolio URL</label>
                                        <input type="url" name="github" value="<?php echo htmlspecialchars($user['github_url'] ?? ''); ?>">
                                    </div>
                                </div>

                                <button type="submit" class="btn-primary-submit">Save Changes</button>
                            </form>
                        </div>

                        <div class="settings-card">
                            <h3><i class="fas fa-lock"></i> Security & Password</h3>
                            <form method="POST">
                                <input type="hidden" name="update_password" value="1">
                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label>Current Password</label>
                                        <input type="password" name="current_password" required>
                                    </div>
                                </div>
                                <div class="form-grid">
                                    <div class="form-group-profile">
                                        <label>New Password (Min 6 chars)</label>
                                        <input type="password" name="new_password" required>
                                    </div>
                                    <div class="form-group-profile">
                                        <label>Confirm New Password</label>
                                        <input type="password" name="confirm_password" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn-primary-submit" style="background-color: #dc3545;">Update Password</button>
                            </form>
                        </div>

                    </div>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>