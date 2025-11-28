<?php
session_start();
// Relative path fix: Go up two levels to root folder
require_once '../../backend/db_connection.php'; 
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
$is_logged_in = isLoggedIn();

// --- PLACEHOLDER DATA ---
$team_members = [
    // Project Builders
    ['name' => 'Likhit Bhat', 'role' => 'Project Developer / UI Lead', 'initial' => 'LB', 'type' => 'builder'],
    ['name' => 'Santosh U', 'role' => 'Project Developer / Backend', 'initial' => 'SU', 'type' => 'builder'],
    ['name' => 'Sharanabasava', 'role' => 'Project Developer / Integrator', 'initial' => 'S', 'type' => 'builder'],
    ['name' => 'Tejaswi Bhat', 'role' => 'Project Developer / Data Analyst', 'initial' => 'TB', 'type' => 'builder'],
    
    // Core Team (Organizational)
    ['name' => 'Mrs. Shobha VS', 'role' => 'Faculty Advisor', 'initial' => 'SS', 'type' => 'organizer'],
    ['name' => 'Monica ', 'role' => 'Lead Organizer', 'initial' => 'M', 'type' => 'organizer'],
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* ADDED CSS FOR BUILDERS CARD - Ensure this is also in dashboard.css for global use */
        .team-member-card.builder-card {
            border: 2px solid #6200ea; /* Purple border to highlight developers */
            box-shadow: 0 4px 15px rgba(98, 0, 234, 0.2);
            background-color: #f0f4ff; /* Very light purple background */
        }
        .builder-card .avatar {
            background-color: #4c00b0 !important; /* Darker purple */
        }
        .builder-section-title {
            color: #4c00b0;
            margin-top: 50px;
            margin-bottom: 20px;
            font-size: 28px;
            font-weight: 700;
            text-align: center;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="about-page-container">
                <div class="about-hero">
                    <h1>About FESdmIT</h1>
                    <p>Fostering Excellence, Skill Development, and Innovation through Technology and Culture.</p>
                </div>
                
                <div class="mission-vision-grid">
                    <div class="content-card">
                        <h2>Our Mission</h2>
                        <p>To provide a dynamic platform for students across colleges to showcase their talents, collaborate on innovative projects, and build lifelong connections. We strive to host events that are both competitive and enriching, pushing the boundaries of creativity and technical skill.</p>
                    </div>
                    <div class="content-card">
                        <h2>Our Vision</h2>
                        <p>To be the premier inter-college event management system, setting the standard for organizational excellence, technological integration, and participant satisfaction. We aim to grow our fest into a nationally recognized event.</p>
                    </div>
                </div>

                <div class="feature-section">
                    <div class="stats-grid">
                        <div class="stat-item-about">
                            <div class="stat-value">5+</div>
                            <div class="stat-label">Years Experience</div>
                        </div>
                        <div class="stat-item-about">
                            <div class="stat-value">10k+</div>
                            <div class="stat-label">Total Participants</div>
                        </div>
                        <div class="stat-item-about">
                            <div class="stat-value">80+</div>
                            <div class="stat-label">Total Events Held</div>
                        </div>
                        <div class="stat-item-about">
                            <div class="stat-value">30+</div>
                            <div class="stat-label">Partner Colleges</div>
                        </div>
                    </div>
                </div>
                
                <hr>

                <div class="team-section">
                    <h2>Core Organizing Team</h2>
                    <div class="team-grid">
                        <?php 
                        $organizers = array_filter($team_members, fn($m) => $m['type'] === 'organizer');
                        foreach ($organizers as $member): 
                        ?>
                            <div class="team-member-card">
                                <div class="avatar"><?php echo htmlspecialchars($member['initial']); ?></div>
                                <h3><?php echo htmlspecialchars($member['name']); ?></h3>
                                <p><?php echo htmlspecialchars($member['role']); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="team-section">
                    <h2 class="builder-section-title">Project Builders</h2>
                    <div class="team-grid">
                        <?php 
                        $builders = array_filter($team_members, fn($m) => $m['type'] === 'builder');
                        foreach ($builders as $member): 
                        ?>
                            <div class="team-member-card builder-card">
                                <div class="avatar"><?php echo htmlspecialchars($member['initial']); ?></div>
                                <h3><?php echo htmlspecialchars($member['name']); ?></h3>
                                <p><?php echo htmlspecialchars($member['role']); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>