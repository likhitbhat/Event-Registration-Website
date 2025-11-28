<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// Define the path to the asset upload endpoint
$ASSET_UPLOAD_ENDPOINT = '../../backend/event_assets_upload.php'; 
// Define the image display path (relative to this file's location)
$IMAGE_BASE_PATH = '../../frontend/assets/'; 

// --- SECURITY CHECK: Ensure user is logged in and is an APPROVED organizer ---
if (!isLoggedIn() || getUserRole() !== 'organizer' || ($_SESSION['status'] ?? '') !== 'approved') {
    exit("Your Organizer account status is " . strtoupper($_SESSION['status'] ?? 'pending') . ". You must be approved by the admin to contribute to the gallery.");
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';

// --- ACTION HANDLING: UPLOAD IMAGE (via direct POST - simplified) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['gallery_image'])) {
    $event_id = sanitizeInput($_POST['event_id']);
    $caption = sanitizeInput($_POST['caption']);
    $file = $_FILES['gallery_image'];
    
    if (empty($event_id) || $file['error'] !== UPLOAD_ERR_OK) {
        $error_message = "Please select an event and a valid image file.";
    } else {
        // --- Simulated Upload Logic (Uses backend/event_assets_upload.php structure) ---
        $upload_dir = $IMAGE_BASE_PATH . 'uploads/gallery/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $new_filename = uniqid('gallery_', true) . '.' . $extension;
        $target_path = $upload_dir . $new_filename;

        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            // Database Insert (using photo_albums table structure)
            try {
                $db_image_url = "uploads/gallery/" . $new_filename; 
                $year = date('Y');
                
                $stmt = $db->prepare("INSERT INTO photo_albums (title, event_id, album_year, cover_image_url, description) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$caption, $event_id, $year, $db_image_url, $caption]);
                
                $success_message = "Image successfully added to the gallery!";
            } catch (PDOException $e) {
                $error_message = "Database Error: " . $e->getMessage();
            }
        } else {
             $error_message = "Failed to move uploaded file. Check directory permissions.";
        }
    }
}

// --- DATA FETCHING ---
// 1. Fetch Organizer's Events (Approved AND Completed) for the Upload Dropdown
// FIX: Added 'completed' status so organizers can add photos to past events
$events_stmt = $db->prepare("
    SELECT id, title 
    FROM events 
    WHERE organizer_id = ? 
    AND status IN ('approved', 'completed') 
    ORDER BY event_date DESC
");
$events_stmt->execute([$organizer_id]);
$my_approved_events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch all Gallery Albums/Images (Public View)
$sql = "
    SELECT 
        pa.title AS album_title, 
        pa.description, 
        pa.album_year, 
        pa.cover_image_url,
        e.title AS event_title
    FROM 
        photo_albums pa
    LEFT JOIN
        events e ON pa.event_id = e.id
    ORDER BY 
        pa.album_year DESC, pa.created_at DESC
";

try {
    $albums = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Error fetching gallery albums: " . $e->getMessage();
    $albums = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events Gallery - FESdmIT</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* Reusing and adapting Student Gallery Styles */
        .gallery-page-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 0;
        }

        .gallery-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .gallery-header h1 {
            font-size: 38px;
            color: #6200ea;
            margin-bottom: 10px;
            font-weight: 800;
        }
        
        /* Album Grid and Card Styles (Reused from Student Dashboard) */
        .album-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 30px;
        }
        .album-card {
            display: block;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease-in-out;
            background-color: #fff;
        }
        .album-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.15);
        }
        .album-cover {
            height: 200px;
            position: relative;
            overflow: hidden;
            background: #f0f0f0; 
        }
        .album-cover img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        .album-card:hover .album-cover img {
            transform: scale(1.05);
        }
        .album-info {
            padding: 20px 15px;
        }
        .album-info h3 {
            font-size: 22px;
            color: #333;
            margin: 0 0 5px 0;
        }
        .album-info p {
            font-size: 14px;
            color: #777;
            margin: 0 0 10px 0;
        }
        .album-info .album-meta {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            color: #999;
        }
        .album-info .album-meta i {
            color: #6200ea;
            margin-right: 5px;
        }

        /* Upload Form Panel */
        .upload-panel {
            background-color: #f7f9fc;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 50px;
            border: 1px solid #e0e0e0;
        }
        .upload-panel h2 {
            color: #6200ea;
            font-size: 24px;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
        }
        .upload-panel input[type="file"] {
            border: 1px solid #ddd;
            padding: 10px;
            border-radius: 6px;
        }
        .btn-upload {
            background-color: #28a745;
            color: white;
            padding: 10px 25px;
            border: none;
            border-radius: 6px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 15px;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?>
        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="gallery-page-container">
                <div class="gallery-header">
                    <h1>Event Gallery Management</h1>
                    <p>Contribute images and view the public gallery.</p>
                </div>

                <?php if ($success_message): ?><div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div><?php endif; ?>
                <?php if ($error_message): ?><div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div><?php endif; ?>

                <div class="upload-panel">
                    <h2><i class="fas fa-camera"></i> Add New Image</h2>
                    <form method="POST" enctype="multipart/form-data">
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label>Select Event *</label>
                                <select name="event_id" required class="form-control">
                                    <option value="">-- Choose Event --</option>
                                    <?php foreach ($my_approved_events as $event): ?>
                                        <option value="<?php echo $event['id']; ?>"><?php echo htmlspecialchars($event['title']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Image Title / Caption *</label>
                                <input type="text" name="caption" placeholder="e.g., The Winner" required class="form-control">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Upload Image (JPG/PNG)</label>
                            <input type="file" name="gallery_image" required accept="image/*" class="form-control">
                        </div>

                        <button type="submit" class="btn-upload"><i class="fas fa-cloud-upload-alt"></i> Upload Photo</button>
                    </form>
                </div>

                <h2 style="font-size: 24px; color: #333; margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 10px;">Public Gallery View</h2>

                <div class="album-grid">
                    <?php if (empty($albums)): ?>
                        <p style="grid-column: 1 / -1; text-align: center; padding: 50px; background: white; border-radius: 10px; color: #777;">
                            No photo albums found.
                        </p>
                    <?php else: ?>
                        <?php foreach ($albums as $album): ?>
                            <a href="#" class="album-card">
                                <div class="album-cover">
                                    <img src="<?php echo $IMAGE_BASE_PATH . htmlspecialchars($album['cover_image_url']); ?>" 
                                         alt="<?php echo htmlspecialchars($album['album_title']); ?>" 
                                         onerror="this.onerror=null;this.src='<?php echo $IMAGE_BASE_PATH . 'images/gallery-placeholder.png'; ?>';" />
                                </div>
                                <div class="album-info">
                                    <h3><?php echo htmlspecialchars($album['album_title']); ?></h3>
                                    <p><?php echo htmlspecialchars(substr($album['description'], 0, 50)); ?>...</p>
                                    <div class="album-meta">
                                        <span><i class="fas fa-calendar"></i> <?php echo htmlspecialchars($album['album_year']); ?></span>
                                        <span><i class="fas fa-camera"></i> <?php echo htmlspecialchars($album['event_title'] ?? 'General Event'); ?></span>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>