<?php
session_start();
// Relative path fix: Sponsors is in public_pages, so go up two levels to root
require_once '../backend/db_connection.php';
require_once '../includes/functions.php';

// --- DATABASE CONNECTION ---
$database = new Database();
$db = $database->getConnection();
$error_message = '';
$sponsors_by_tier = [];

// --- DATABASE LOGIC ---
// Fetch all active sponsors, ordered by tier (Platinum first)
$sql = "
    SELECT 
        name, tier, description, logo_url, website, contact_email, contact_phone
    FROM 
        sponsors
    WHERE
        is_active = TRUE
    ORDER BY 
        FIELD(tier, 'Platinum', 'Gold', 'Silver', 'Bronze'), name ASC
";

try {
    $stmt = $db->query($sql);
    $all_sponsors = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group sponsors by tier
    foreach ($all_sponsors as $sponsor) {
        $tier = $sponsor['tier'];
        if (!isset($sponsors_by_tier[$tier])) {
            $sponsors_by_tier[$tier] = [];
        }
        $sponsors_by_tier[$tier][] = $sponsor;
    }
} catch (PDOException $e) {
    $error_message = "Error fetching sponsors: " . $e->getMessage();
}

// Function to get the CSS class for the tier heading
function getTierClass($tier) {
    return strtolower($tier);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Our Sponsors - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

    <div class="dashboard-container">
        <?php include '../frontend/components/sidebar.php'; ?> 

        <div class="main-content">
            <?php include '../frontend/components/header_dashboard.php'; ?>
            
            <div class="sponsors-page-container">
                <div class="sponsors-header">
                    <h1>Our Sponsors</h1>
                    <p>We are grateful to our sponsors for their support in making FESdmIT a success.</p>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>
                
                <?php if (empty($sponsors_by_tier)): ?>
                    <p style="text-align: center; padding: 50px; background: white; border-radius: 10px; color: #777;">
                        We are currently looking for sponsors!
                    </p>
                <?php else: ?>
                    <?php 
                    // Loop through tiers in order: Platinum, Gold, Silver, Bronze
                    $tiers_order = ['Platinum', 'Gold', 'Silver', 'Bronze'];
                    foreach ($tiers_order as $tier):
                        if (isset($sponsors_by_tier[$tier])):
                    ?>
                            <div class="sponsor-tier-section">
                                <h2 class="<?php echo getTierClass($tier); ?>"><?php echo htmlspecialchars($tier); ?> Sponsors</h2>
                                
                                <div class="sponsor-card-grid">
                                    <?php foreach ($sponsors_by_tier[$tier] as $sponsor): ?>
                                        <div class="sponsor-card">
                                            <div class="sponsor-logo-container">
                                                <img src="<?php echo '../frontend/assets/images/' . htmlspecialchars($sponsor['logo_url']); ?>" 
                                                     alt="<?php echo htmlspecialchars($sponsor['name']); ?> Logo" 
                                                     onerror="this.onerror=null;this.src='../frontend/assets/images/placeholder_logo.png';" />
                                            </div>
                                            
                                            <h3><?php echo htmlspecialchars($sponsor['name']); ?></h3>
                                            
                                            <p class="description">
                                                <?php echo htmlspecialchars($sponsor['description']); ?>
                                            </p>
                                            
                                            <div class="sponsor-contact-info">
                                                <?php if ($sponsor['contact_email']): ?>
                                                    <div class="contact-item">
                                                        <i class="fas fa-envelope"></i> 
                                                        <a href="mailto:<?php echo htmlspecialchars($sponsor['contact_email']); ?>" style="color: inherit; text-decoration: none;">
                                                            <?php echo htmlspecialchars($sponsor['contact_email']); ?>
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($sponsor['contact_phone']): ?>
                                                    <div class="contact-item">
                                                        <i class="fas fa-phone"></i> 
                                                        <a href="tel:<?php echo htmlspecialchars($sponsor['contact_phone']); ?>" style="color: inherit; text-decoration: none;">
                                                            <?php echo htmlspecialchars($sponsor['contact_phone']); ?>
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($sponsor['website']): ?>
                                                    <div class="contact-item">
                                                        <i class="fas fa-globe"></i> 
                                                        <a href="<?php echo htmlspecialchars($sponsor['website']); ?>" target="_blank" style="color: #6200ea;">
                                                            Visit Website
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                    <?php 
                        endif;
                    endforeach;
                    ?>
                <?php endif; ?>
            </div>
            
            <div style="height: 50px;"></div>

        </div>
    </div>
</body>
</html>