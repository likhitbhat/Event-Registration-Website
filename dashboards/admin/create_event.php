<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';
$ASSET_UPLOAD_ENDPOINT = '../../backend/event_assets_upload.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

// Since Admin is using this, they are the organizer/creator, and status is auto-approved.
$admin_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$form_data = [];

// --- ACTION HANDLING: CREATE NEW EVENT ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Collect data
    $title = sanitizeInput($_POST['title']);
    $description = sanitizeInput($_POST['description']);
    $category = sanitizeInput($_POST['category']);
    $event_date = sanitizeInput($_POST['event_date']);
    $event_time = sanitizeInput($_POST['event_time']);
    $venue = sanitizeInput($_POST['venue']);
    $max_participants = (int)sanitizeInput($_POST['max_participants']);
    $registration_fee = (float)sanitizeInput($_POST['registration_fee']);
    $team_size = (int)sanitizeInput($_POST['team_size']);
    $poster_url = sanitizeInput($_POST['poster_url']);

    $form_data = $_POST;

    // Basic validation
    if (empty($title) || empty($description) || empty($category) || empty($event_date) || empty($venue) || $max_participants <= 0) {
        $error_message = "Please fill in all required fields.";
    } else {
        try {
            // Admin-created events are automatically 'approved'
            $sql = "INSERT INTO events (title, description, category, event_date, event_time, venue, max_participants, registration_fee, team_size, image_url, organizer_id, created_by, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved')";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                $title, $description, $category, $event_date, $event_time, $venue, $max_participants, $registration_fee, $team_size,
                $poster_url, $admin_id, $admin_id
            ]);
            
            $_SESSION['success_message'] = "New Event ('" . $title . "') created and automatically approved.";
            header("Location: manage_events.php");
            exit();

        } catch (PDOException $e) {
            $error_message = "Event creation failed: " . $e->getMessage();
        }
    }
}

// Fetch categories for the dropdown
$categories = $db->query("SELECT name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) ?: ['technical', 'cultural', 'workshop'];

// Check for and display messages from session 
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Event - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        .event-form-container { max-width: 900px; margin: 0 auto; background: #fff; border-radius: 10px; padding: 30px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05); }
        .event-form-container h1 { font-size: 32px; color: #6200ea; margin-bottom: 20px; }
        .form-section { margin-bottom: 40px; padding: 20px; border: 1px solid #eee; border-radius: 8px; background-color: #f9f9f9; }
        .form-section h3 { font-size: 20px; color: #333; border-bottom: 1px solid #ddd; padding-bottom: 10px; margin-bottom: 20px; }
        .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .form-group-event { margin-bottom: 20px; }
        .form-group-event label { display: block; font-weight: 600; color: #555; margin-bottom: 5px; font-size: 15px; }
        .form-group-event input, .form-group-event select, .form-group-event textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 16px; }
        .form-group-event textarea { min-height: 100px; }
        .btn-submit-event { padding: 12px 30px; background-color: #28a745; color: white; border: none; border-radius: 8px; font-size: 18px; font-weight: 600; cursor: pointer; transition: background-color 0.3s; width: 100%; }
        .btn-submit-event:hover { background-color: #1e7e34; }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="event-form-container">
                <h1><i class="fas fa-calendar-plus" style="color:#6200ea; margin-right: 10px;"></i> Create New Event (Admin)</h1>
                <p style="color: #777; margin-bottom: 30px;">Directly create a new event for the platform.</p>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" id="eventCreationForm">
                    <div class="form-section">
                        <h3>1. Event Details</h3>
                        <div class="form-group-event">
                            <label for="title">Event Title *</label>
                            <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($form_data['title'] ?? ''); ?>" required placeholder="E.g., Inter-College Coding Competition">
                        </div>
                        <div class="form-group-event">
                            <label for="description">Description (Max 500 chars) *</label>
                            <textarea id="description" name="description" required placeholder="Provide a detailed summary of the event..."><?php echo htmlspecialchars($form_data['description'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group-event">
                                <label for="category">Category *</label>
                                <select id="category" name="category" required>
                                    <option value="">-- Select Category --</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo $cat; ?>" <?php echo (($form_data['category'] ?? '') === $cat) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars(ucfirst($cat)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group-event">
                                <label for="venue">Venue / Location *</label>
                                <input type="text" id="venue" name="venue" value="<?php echo htmlspecialchars($form_data['venue'] ?? ''); ?>" required placeholder="E.g., Main Auditorium, Zoom Link">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3>2. Timing and Capacity</h3>
                        <div class="form-grid-3">
                            <div class="form-group-event">
                                <label for="event_date">Event Date *</label>
                                <input type="date" id="event_date" name="event_date" value="<?php echo htmlspecialchars($form_data['event_date'] ?? ''); ?>" required>
                            </div>
                            <div class="form-group-event">
                                <label for="event_time">Event Time *</label>
                                <input type="time" id="event_time" name="event_time" value="<?php echo htmlspecialchars($form_data['event_time'] ?? ''); ?>" required>
                            </div>
                            <div class="form-group-event">
                                <label for="max_participants">Max Participants *</label>
                                <input type="number" id="max_participants" name="max_participants" value="<?php echo htmlspecialchars($form_data['max_participants'] ?? 50); ?>" min="1" required>
                            </div>
                        </div>
                        <div class="form-grid-2">
                             <div class="form-group-event">
                                <label for="team_size">Team Size (Per Registration)</label>
                                <input type="number" id="team_size" name="team_size" value="<?php echo htmlspecialchars($form_data['team_size'] ?? 1); ?>" min="1">
                                <small style="color:#777;">Set to 1 for individual events.</small>
                            </div>
                            <div class="form-group-event">
                                <label for="registration_fee">Registration Fee (₹)</label>
                                <input type="number" id="registration_fee" name="registration_fee" value="<?php echo htmlspecialchars($form_data['registration_fee'] ?? 0.00); ?>" min="0" step="0.01">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h3>3. Event Assets</h3>
                        <div class="form-group-event">
                            <label for="poster_file">Upload Event Poster (JPEG/PNG/PDF up to 5MB)</label>
                            <input type="file" id="poster_file" name="poster_file" accept="image/jpeg,image/png,application/pdf" onchange="uploadPoster()">
                            
                            <input type="hidden" id="poster_url_hidden" name="poster_url" value="<?php echo htmlspecialchars($form_data['poster_url'] ?? ''); ?>">
                            
                            <div id="uploadStatus" style="margin-top: 10px; font-size: 14px;"></div>
                            
                            <?php if (!empty($form_data['poster_url'])): ?>
                                <p style="margin-top: 10px; font-size: 14px; color: #28a745;">Poster already uploaded. Ready to submit.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit-event">Create & Approve Event</button>
                </form>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>

    <script>
        function uploadPoster() {
            const fileInput = document.getElementById('poster_file');
            const statusDiv = document.getElementById('uploadStatus');
            const hiddenUrl = document.getElementById('poster_url_hidden');
            const file = fileInput.files[0];
            
            if (!file) return;

            statusDiv.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
            hiddenUrl.value = '';

            const formData = new FormData();
            formData.append('poster_file', file);

            // Fetch request to the dedicated backend upload endpoint
            fetch('<?php echo $ASSET_UPLOAD_ENDPOINT; ?>', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    statusDiv.innerHTML = '<i class="fas fa-check-circle" style="color: #28a745;"></i> Upload successful! File: ' + data.filename;
                    hiddenUrl.value = data.url; // Store the resulting file URL
                } else {
                    statusDiv.innerHTML = '<i class="fas fa-times-circle" style="color: #dc3545;"></i> Upload failed: ' + data.message;
                    fileInput.value = ''; // Clear file input
                }
            })
            .catch(error => {
                statusDiv.innerHTML = '<i class="fas fa-times-circle" style="color: #dc3545;"></i> Network error during upload.';
                console.error('Upload Error:', error);
            });
        }
    </script>
</body>
</html>