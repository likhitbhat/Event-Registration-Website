<?php
session_start();
// Relative path fix: Go up two levels to root folder
require_once '../../backend/db_connection.php'; 
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
// Allow access without login, but check if user is logged in to pre-fill form
$is_logged_in = isLoggedIn();
$student_name = $_SESSION['user_name'] ?? '';
$student_email = $_SESSION['user_email'] ?? '';

// --- DATABASE CONNECTION ---
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';

// --- HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sender_email'])) {
    $name = sanitizeInput($_POST['sender_name']);
    $email = sanitizeInput($_POST['sender_email']);
    $subject = sanitizeInput($_POST['subject']);
    $message = sanitizeInput($_POST['message']);

    if (empty($name) || empty($email) || empty($message)) {
        $error_message = "Please fill in your name, email, and message.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter a valid email address.";
    } else {
        try {
            $db->beginTransaction();

            // 1. Insert message into contact_messages table
            $sql = "INSERT INTO contact_messages (sender_name, sender_email, subject, message) VALUES (?, ?, ?, ?)";
            $stmt = $db->prepare($sql);
            $stmt->execute([$name, $email, $subject, $message]);
            
            // 2. NEW: Create Notification for Admin
            // First, find the Admin's User ID (assuming role='admin')
            $admin_stmt = $db->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
            $admin_stmt->execute();
            $admin_id = $admin_stmt->fetchColumn();

            if ($admin_id) {
                $notif_title = "New Contact Message from $name";
                $notif_msg = "Subject: $subject. Check Contact Messages for details.";
                // Insert into notifications table
                $notif_sql = "INSERT INTO notifications (user_id, title, message, type, is_read, created_at) VALUES (?, ?, ?, 'info', 0, NOW())";
                $notif_stmt = $db->prepare($notif_sql);
                $notif_stmt->execute([$admin_id, $notif_title, $notif_msg]);
            }

            $db->commit();
            $success_message = "Thank you for contacting us! We will get back to you shortly.";
            
            // Clear form data on success
            $_POST = array(); 
            $student_name = $is_logged_in ? $_SESSION['user_name'] : '';
            $student_email = $is_logged_in ? $_SESSION['user_email'] : '';

        } catch (PDOException $e) {
            $db->rollBack();
            $error_message = "Failed to send message due to a database error.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Specific image fallback for contact banner */
        .contact-hero {
            background-image: url('../../frontend/assets/images/contact-banner-bg.jpg'); /* Ensure this file exists */
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="contact-hero">
                <h1>Contact Us</h1>
                <p>Get in touch with our team for any inquiries or support</p>
            </div>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success" style="max-width: 1200px; margin: 0 auto 20px;"><?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-error" style="max-width: 1200px; margin: 0 auto 20px;"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <div class="contact-grid">
                
                <div class="contact-info-cards">
                    <div class="contact-card">
                        <span class="card-icon-lg"><i class="fas fa-map-marker-alt"></i></span>
                        <h2>Our Location</h2>
                        <p>123 University Campus, Main Building</p>
                        <p>Tech City, TC 12345</p>
                    </div>
                    
                    <div class="contact-card">
                        <span class="card-icon-lg"><i class="fas fa-envelope"></i></span>
                        <h2>Email Us</h2>
                        <p>General Inquiries: <a href="mailto:info@fesdmit.edu">info@fesdmit.edu</a></p>
                        <p>Technical Support: <a href="mailto:support@fesdmit.edu">support@fesdmit.edu</a></p>
                    </div>
                    
                    <div class="contact-card">
                        <span class="card-icon-lg"><i class="fas fa-phone-alt"></i></span>
                        <h2>Call Us</h2>
                        <p>Main Office: +1 (555) 000-1111</p>
                        <p>Event Hotline: +1 (555) 000-2222</p>
                    </div>
                </div>

                <div class="contact-form-container">
                    <h2>Send us a Message</h2>
                    <form method="POST">
                        <div class="contact-form-group">
                            <label for="sender_name">Your Name</label>
                            <input type="text" id="sender_name" name="sender_name" placeholder="Enter your name" required 
                                   value="<?php echo htmlspecialchars($_POST['sender_name'] ?? $student_name); ?>">
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="sender_email">Your Email</label>
                            <input type="email" id="sender_email" name="sender_email" placeholder="Enter your email" required 
                                   value="<?php echo htmlspecialchars($_POST['sender_email'] ?? $student_email); ?>">
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="subject">Subject</label>
                            <input type="text" id="subject" name="subject" placeholder="What is your query about?" 
                                   value="<?php echo htmlspecialchars($_POST['subject'] ?? ''); ?>">
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="message">Message</label>
                            <textarea id="message" name="message" placeholder="Write your message here..." required><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                        </div>
                        
                        <button type="submit" class="contact-submit-btn">Send Message</button>
                    </form>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>