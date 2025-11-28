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

// --- HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = sanitizeInput($_POST['name']);
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    $role = sanitizeInput($_POST['role']);
    $college = sanitizeInput($_POST['college']);

    if (empty($name) || empty($email) || empty($password) || empty($role)) {
        $error_message = "Name, Email, Password, and Role are required.";
    } elseif (strlen($password) < 6) {
        $error_message = "Password must be at least 6 characters.";
    } else {
        try {
            // Check if email already exists
            $check_stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $check_stmt->execute([$email]);
            if ($check_stmt->rowCount() > 0) {
                $error_message = "Email already registered!";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                // Admin creates all users as approved, but Organizers must be tracked as 'organizer'
                $status = 'approved'; 
                
                $stmt = $db->prepare("INSERT INTO users (name, email, password, role, college, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$name, $email, $hashed_password, $role, $college, $status]);
                
                // If an organizer is created, add an approved application entry for audit trail consistency
                if ($role === 'organizer') {
                     $user_id = $db->lastInsertId();
                     $app_stmt = $db->prepare("INSERT INTO organizer_applications (user_id, application_text, status, reviewed_by, reviewed_at) VALUES (?, ?, 'approved', ?, NOW())");
                     $app_stmt->execute([$user_id, "Approved automatically by Admin Add User form.", $admin_id]);
                }
                
                $_SESSION['success_message'] = "New user (" . $name . ") created successfully and is active!";
                header("Location: manage_users.php");
                exit();
            }
        } catch (PDOException $e) {
            $error_message = "User creation failed: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New User - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        .add-user-container { max-width: 700px; margin: 0 auto; }
        .add-user-panel { background-color: #fff; border-radius: 10px; padding: 30px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); }
        .add-user-panel h2 { font-size: 28px; color: #6200ea; margin-bottom: 20px; border-bottom: 2px solid #eee; padding-bottom: 10px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-full { grid-column: 1 / -1; }
        .form-group-admin { margin-bottom: 20px; }
        .form-group-admin label { display: block; font-weight: 600; color: #555; margin-bottom: 5px; }
        .form-group-admin input, .form-group-admin select { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; }
        .btn-create-user { padding: 10px 20px; background-color: #28a745; color: white; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; margin-top: 15px; }
        .btn-create-user:hover { background-color: #1e7e34; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="add-user-container">
                <div class="add-user-panel">
                    <h2><i class="fas fa-user-plus"></i> Create New User Account</h2>
                    <p style="color: #777; margin-bottom: 20px;">Use this form to quickly register new Admins, Organizers, or Students.</p>

                    <?php if ($success_message): ?>
                        <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                    <?php endif; ?>
                    <?php if ($error_message): ?>
                        <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <div class="form-grid">
                            <div class="form-group-admin">
                                <label for="name">Full Name *</label>
                                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                            </div>
                            <div class="form-group-admin">
                                <label for="email">Email Address *</label>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                            </div>
                            
                            <div class="form-group-admin">
                                <label for="role">User Role *</label>
                                <select id="role" name="role" required>
                                    <option value="">-- Select Role --</option>
                                    <option value="student" <?php echo (($_POST['role'] ?? '') === 'student') ? 'selected' : ''; ?>>Student (Participant)</option>
                                    <option value="organizer" <?php echo (($_POST['role'] ?? '') === 'organizer') ? 'selected' : ''; ?>>Organizer</option>
                                    <option value="admin" <?php echo (($_POST['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                                </select>
                            </div>
                            
                            <div class="form-group-admin">
                                <label for="college">College/Institution (Optional)</label>
                                <input type="text" id="college" name="college" value="<?php echo htmlspecialchars($_POST['college'] ?? ''); ?>">
                            </div>
                            
                            <div class="form-group-admin form-full">
                                <label for="password">Initial Password *</label>
                                <input type="password" id="password" name="password" required>
                                <small style="color: #777;">Minimum 6 characters.</small>
                            </div>
                        </div>
                        <button type="submit" class="btn-create-user">Create Account</button>
                        <a href="manage_users.php" class="btn-export-bulk" style="margin-left: 10px; border: none; text-decoration: none;">Cancel</a>
                    </form>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>