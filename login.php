<?php
session_start();
include 'backend/db_connection.php';
include 'includes/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirectToDashboard(getUserRole());
}

$error = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    
    if (!empty($email) && !empty($password)) {
        $database = new Database();
        $db = $database->getConnection();
        
        $query = "SELECT id, name, email, password, role, status FROM users WHERE email = ? AND status = 'approved'";
        $stmt = $db->prepare($query);
        $stmt->execute([$email]);
        
        if ($stmt->rowCount() == 1) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($password, $user['password'])) {
                // Login successful - set session
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['logged_in'] = true;
                
                // Redirect based on role
                redirectToDashboard($user['role']);
            } else {
                $error = "Invalid email or password!";
            }
        } else {
            $error = "Invalid email or password!";
        }
    } else {
        $error = "Please fill in all fields!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FESDMIT - Event Management</title>
    <link rel="stylesheet" href="frontend/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="login-container">
        <div class="login-left">
            <div class="calendar-icon">
                <i class="far fa-calendar-alt"></i>
            </div>
            <h1>Welcome to <span class="brand-name">FESDMIT</span></h1>
            <p class="tagline">Join thousands of events happening around you. From conferences to workshops, find your next adventure and connect with like-minded people.</p>
            
            <div class="stats">
                <div class="stat-item">
                    <i class="far fa-calendar"></i>
                    <span>500+ Events</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-users"></i>
                    <span>10k+ Participants</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-trophy"></i>
                    <span>Award Winning</span>
                </div>
            </div>
        </div>
        <div class="login-right">
            <div class="login-form">
                <h2>Sign In</h2>
                <p>Access your FESDMIT dashboard</p>
                
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo $error; ?></div>
                <?php endif; ?>

                <form method="POST" id="loginForm">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" placeholder="Enter your email" required 
                               value="<?php echo $_POST['email'] ?? ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-container">
                            <input type="password" id="password" name="password" placeholder="Enter your password" required>
                            <span class="toggle-password" onclick="togglePassword('password')">
                                <i class="far fa-eye"></i>
                            </span>
                        </div>
                    </div>
                    <button type="submit" class="btn-primary">Sign In</button>
                </form>
                
                <div class="login-options">
                    <p>Don't have an account? <a href="register.php" id="signupLink">Sign Up</a></p>
                    <div class="divider">OR</div>
                    <button id="guestLoginBtn" class="btn-secondary" onclick="continueAsGuest()">Continue as Guest</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling.querySelector('i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');

                // Add logging:
    $log_stmt = $db->prepare("INSERT INTO login_history (user_id, user_email, ip_address, user_agent, status) VALUES (?, ?, ?, ?, 'success')");
    $log_stmt->execute([$user_id, $email_from_form, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');

                $failed_user_id = isset($user['id']) ? $user['id'] : null; 
    $log_stmt = $db->prepare("INSERT INTO login_history (user_id, user_email, ip_address, user_agent, status) VALUES (?, ?, ?, ?, 'failed')");
    $log_stmt->execute([$failed_user_id, $email_from_form, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
            }
        }

        function continueAsGuest() {
            // Redirect to public events page
            window.location.href = 'public_pages/events_listing.php';
        }

        // Add form validation
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all fields');
            }
        });
    </script>
</body>
</html>