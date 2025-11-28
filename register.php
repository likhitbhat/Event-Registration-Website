<?php
session_start();
// Includes the Database class definition
include 'backend/db_connection.php'; 
include 'includes/functions.php';

// --- FIX: ESTABLISH DATABASE CONNECTION ---
// Instantiate the Database class and get the connection object ($db)
$database = new Database();
$db = $database->getConnection(); 
// ------------------------------------------

// If user is already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    redirectToDashboard($_SESSION['role']);
}

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = sanitizeInput($_POST['name']);
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = sanitizeInput($_POST['role']);
    $phone = sanitizeInput($_POST['phone']);
    $college = sanitizeInput($_POST['college']);

    // Validation
    if (empty($name) || empty(
        $email) || empty($password) || empty($role) || empty($college)) {
        $error = "All fields are required!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long!";
    } else {
        try {
            // Check if email already exists
            // FIX: Use $db->prepare() instead of $pdo->prepare()
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            
            if ($stmt->rowCount() > 0) {
                $error = "Email already registered!";
            } else {
                // Check if trying to register as admin
                if ($role === 'admin') {
                    $error = "Admin registration is not allowed!";
                } else {
                    // Hash password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $status = ($role === 'student') ? 'approved' : 'pending';
                    
                    // Insert user
                    // FIX: Use $db->prepare() instead of $pdo->prepare()
                    $stmt = $db->prepare("INSERT INTO users (name, email, password, role, phone, college, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$name, $email, $hashed_password, $role, $phone, $college, $status]);
                    
                    // FIX: Use $db->lastInsertId() instead of $pdo->lastInsertId()
                    $user_id = $db->lastInsertId();
                    
                    if ($role === 'organizer') {
                        $success = "Registration successful! Your organizer account is pending admin approval. You'll be notified via email.";
                        
                        // Create organizer application
                        // FIX: Use $db->prepare() instead of $pdo->prepare()
                        $app_stmt = $db->prepare("INSERT INTO organizer_applications (user_id, application_text, status, created_at) VALUES (?, ?, 'pending', NOW())");
                        $app_stmt->execute([$user_id, "Automatic application submission during registration"]);
                        
                    } else {
                        $success = "Registration successful! You can now login.";
                    }
                    
                    // Clear form
                    $_POST = array();
                }
            }
        } catch (PDOException $e) {
            $error = "Registration failed: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - FESDMIT</title>
    <link rel="stylesheet" href="frontend/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="login-container">
        <div class="login-left">
            <div class="calendar-icon">
                <i class="far fa-calendar-alt"></i>
            </div>
            <h1>Join <span class="brand-name">FESDMIT</span></h1>
            <p class="tagline">Create your account and start exploring thousands of events. Connect with communities, learn new skills, and make unforgettable memories.</p>
            
            <div class="stats">
                <div class="stat-item">
                    <i class="fas fa-user-graduate"></i>
                    <span>Student Community</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-calendar-check"></i>
                    <span>Event Organizers</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-shield-alt"></i>
                    <span>Secure Platform</span>
                </div>
            </div>

            <div class="role-benefits">
                <div class="benefit-card">
                    <i class="fas fa-user-graduate"></i>
                    <div>
                        <h4>As Student</h4>
                        <p>Browse events, register instantly, and track your participations</p>
                    </div>
                </div>
                <div class="benefit-card">
                    <i class="fas fa-users"></i>
                    <div>
                        <h4>As Organizer</h4>
                        <p>Create and manage events (requires admin approval)</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="login-right">
            <div class="login-form">
                <h2>Create Account</h2>
                <p>Join our growing community</p>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo $error; ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>

                <form method="POST" id="registerForm">
                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input type="text" id="name" name="name" placeholder="Enter your full name" required 
                               value="<?php echo $_POST['name'] ?? ''; ?>">
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" placeholder="Enter your email" required 
                               value="<?php echo $_POST['email'] ?? ''; ?>">
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" placeholder="Enter your phone number" 
                               value="<?php echo $_POST['phone'] ?? ''; ?>">
                    </div>

                    <div class="form-group">
                        <label for="college">College/Institution *</label>
                        <input type="text" id="college" name="college" placeholder="Enter your college name" required 
                               value="<?php echo $_POST['college'] ?? ''; ?>">
                    </div>

                    <div class="form-group">
                        <label for="role">I want to join as *</label>
                        <select id="role" name="role" required onchange="showRoleInfo()">
                            <option value="">Select Role</option>
                            <option value="student" <?php echo ($_POST['role'] ?? '') === 'student' ? 'selected' : ''; ?>>Student Participant</option>
                            <option value="organizer" <?php echo ($_POST['role'] ?? '') === 'organizer' ? 'selected' : ''; ?>>Event Organizer</option>
                        </select>
                        
                        <div id="role-info" class="role-info">
                            <div id="student-info" class="role-desc" style="display: none;">
                                <i class="fas fa-check-circle"></i>
                                <span>Instant access to browse and register for events</span>
                            </div>
                            <div id="organizer-info" class="role-desc" style="display: none;">
                                <i class="fas fa-clock"></i>
                                <span>Requires admin approval before creating events</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password">Password *</label>
                        <div class="password-container">
                            <input type="password" id="password" name="password" placeholder="Create a password" required>
                            <span class="toggle-password" onclick="togglePassword('password')">
                                <i class="far fa-eye"></i>
                            </span>
                        </div>
                        <div class="password-strength">
                            <span>Password must be at least 6 characters</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password *</label>
                        <div class="password-container">
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your password" required>
                            <span class="toggle-password" onclick="togglePassword('confirm_password')">
                                <i class="far fa-eye"></i>
                            </span>
                        </div>
                    </div>

                    <button type="submit" class="btn-primary">Create Account</button>
                </form>
                
                <div class="login-options">
                    <p>Already have an account? <a href="login.php" id="loginLink">Sign In</a></p>
                    <div class="terms">
                        <p>By creating an account, you agree to our <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.parentElement.querySelector('.toggle-password i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        function showRoleInfo() {
            const role = document.getElementById('role').value;
            document.getElementById('student-info').style.display = role === 'student' ? 'flex' : 'none';
            document.getElementById('organizer-info').style.display = role === 'organizer' ? 'flex' : 'none';
        }

        // Password strength indicator
        document.getElementById('password').addEventListener('input', function(e) {
            const password = e.target.value;
            const strength = document.querySelector('.password-strength span');
            
            if (password.length === 0) {
                strength.textContent = 'Password must be at least 6 characters';
                strength.style.color = '#666';
            } else if (password.length < 6) {
                strength.textContent = 'Password too short';
                strength.style.color = '#e74c3c';
            } else {
                strength.textContent = 'Password strength: Good';
                strength.style.color = '#27ae60';
            }
        });

        // Form validation
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return;
            }
        });

        // Show role info on page load if role is selected
        document.addEventListener('DOMContentLoaded', function() {
            showRoleInfo();
        });
    </script>
</body>
</html>