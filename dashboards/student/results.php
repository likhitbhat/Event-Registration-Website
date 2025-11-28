<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'student') {
    header("Location: ../../login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$error_message = '';
$results_by_category = [];

// --- DATABASE LOGIC ---
// Fetch all approved events and their results
$sql = "
    SELECT 
        e.category, 
        e.title AS event_title, 
        er.place, 
        er.participant_name 
    FROM 
        event_results er
    JOIN 
        events e ON er.event_id = e.id
    WHERE
        e.status = 'approved'
    ORDER BY 
        e.category ASC, e.event_date DESC, er.place ASC;
";

try {
    $stmt = $db->query($sql);
    $all_results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group results by category
    foreach ($all_results as $result) {
        $category = htmlspecialchars(ucfirst($result['category']));
        if (!isset($results_by_category[$category])) {
            $results_by_category[$category] = [];
        }
        $results_by_category[$category][] = $result;
    }
} catch (PDOException $e) {
    $error_message = "Error fetching results: " . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hall of Fame - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="hall-of-fame-header">
                <h1>Hall of Fame</h1>
                <p>Celebrating the champions of FESdmIT. Congratulations to all the winners!</p>
            </div>

            <?php if ($error_message): ?>
                <div class="alert alert-error" style="margin-bottom: 20px; max-width: 900px; margin-left: auto; margin-right: auto;"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <?php if (empty($results_by_category)): ?>
                <p style="text-align: center; padding: 50px; background: white; border-radius: 10px; color: #777; max-width: 900px; margin: 50px auto;">
                    No event results have been published yet. Check back soon!
                </p>
            <?php else: ?>
                <?php foreach ($results_by_category as $category_name => $results): ?>
                    <div class="results-category-section">
                        <h2><?php echo htmlspecialchars($category_name); ?> Events</h2>
                        <div class="winner-grid">
                            <?php foreach ($results as $result): ?>
                                <div class="winner-card place-<?php echo $result['place']; ?>">
                                    <span class="place-badge">
                                        <?php 
                                        if ($result['place'] == 1) {
                                            echo '<i class="fas fa-trophy"></i> 1<sup>st</sup> Place';
                                        } elseif ($result['place'] == 2) {
                                            echo '<i class="fas fa-medal"></i> 2<sup>nd</sup> Place';
                                        } elseif ($result['place'] == 3) {
                                            echo '<i class="fas fa-ribbon"></i> 3<sup>rd</sup> Place';
                                        } else {
                                            echo htmlspecialchars($result['place']) . '<sup>th</sup> Place';
                                        }
                                        ?>
                                    </span>
                                    <h3><?php echo htmlspecialchars($result['participant_name']); ?></h3>
                                    <p><?php echo htmlspecialchars($result['event_title']); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>