<?php
session_start();
// Relative path fix: Gallery is in public_pages, so go up two levels to root
require_once '../backend/db_connection.php';
require_once '../includes/functions.php';

// --- SECURITY CHECK (Optional for public page, but needed for sidebar/header) ---
// Note: Authentication is done at the root level, but we check if session exists
$is_logged_in = isset($_SESSION['user_id']);

// --- DATABASE CONNECTION ---
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$albums = [];

// --- DATABASE LOGIC ---
// Fetch all photo albums, joining with events to get the event title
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
    $stmt = $db->query($sql);
    $albums = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Error fetching gallery albums: " . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gallery - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <!-- Adjust path for CSS -->
    <link rel="stylesheet" href="../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Specific image fallback for gallery */
        .album-cover {
            background-image: url('../frontend/assets/images/gallery-placeholder.jpg'); /* Use a specific fallback image */
            background-size: cover;
            background-position: center;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <!-- Sidebar and Header paths are adjusted since this file is in a subdirectory -->
        <?php include '../frontend/components/sidebar.php'; ?> 

        <div class="main-content">
            <?php include '../frontend/components/header_dashboard.php'; ?>
            
            <div class="gallery-page-container">
                <div class="gallery-header">
                    <h1>Event Gallery</h1>
                    <p>Relive the excitement! Browse photo albums from our past and recent college events.</p>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="album-grid">
                    <?php if (empty($albums)): ?>
                        <p style="grid-column: 1 / -1; text-align: center; padding: 50px; color: #777;">
                            No photo albums have been uploaded yet. Check back after the next fest!
                        </p>
                    <?php else: ?>
                        <?php foreach ($albums as $album): ?>
                            <!-- NOTE: We link to a placeholder URL since we don't have a view_album.php -->
                            <a href="#" class="album-card">
                                <div class="album-cover">
                                    <!-- Using a default placeholder image URL -->
                                    <img src="<?php echo htmlspecialchars($album['cover_image_url'] ?? '../frontend/assets/images/gallery-placeholder.jpg'); ?>" 
                                         alt="<?php echo htmlspecialchars($album['album_title']); ?>" 
                                         onerror="this.onerror=null;this.src='../frontend/assets/images/gallery-placeholder.jpg';" />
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