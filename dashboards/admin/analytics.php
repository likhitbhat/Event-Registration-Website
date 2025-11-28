<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$error_message = '';

// --- FETCH CORE DATA FOR ANALYTICS ---

// 1. User Demographics
$user_demographics = [
    'total_students' => 0,
    'total_organizers' => 0,
    'total_colleges' => 0,
];

// 2. Registration Trends (for chart data)
$registration_trend = [];

// 3. Financial Summary (Simplified)
$financial_summary = [
    'total_fees_collected' => 0,
    'paid_registrations' => 0,
    'free_registrations' => 0,
];

// 4. Top Performing Events
$top_events = [];

try {
    // 1. User Demographics
    $user_demographics['total_students'] = $db->query("SELECT COUNT(id) FROM users WHERE role = 'student'")->fetchColumn();
    $user_demographics['total_organizers'] = $db->query("SELECT COUNT(id) FROM users WHERE role = 'organizer' AND status = 'approved'")->fetchColumn();
    $user_demographics['total_colleges'] = $db->query("SELECT COUNT(DISTINCT college) FROM users WHERE college IS NOT NULL")->fetchColumn();
    
    // 3. Financial Summary
    $financial_summary['total_fees_collected'] = $db->query("SELECT SUM(payment_amount) FROM event_registrations WHERE payment_status = 'paid'")->fetchColumn() ?? 0;
    $financial_summary['paid_registrations'] = $db->query("SELECT COUNT(id) FROM event_registrations WHERE payment_status = 'paid'")->fetchColumn();
    $financial_summary['free_registrations'] = $db->query("SELECT COUNT(id) FROM event_registrations WHERE registration_fee = 0")->fetchColumn();

    // 4. Top Performing Events (by participant count)
    $top_events_sql = "
        SELECT 
            e.title, e.category, COUNT(r.id) AS participants
        FROM 
            events e
        JOIN 
            event_registrations r ON e.id = r.event_id
        WHERE 
            e.status = 'approved' AND r.payment_status IN ('paid', 'pending')
        GROUP BY 
            e.id
        ORDER BY 
            participants DESC
        LIMIT 5;
    ";
    $top_events_stmt = $db->query($top_events_sql);
    $top_events = $top_events_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Registration Trends (Placeholder data structure for weekly trends)
    // In a real app, this would be a complex query grouping by date.
    $registration_trend = [
        ['week' => '4 weeks ago', 'new_users' => 50, 'new_regs' => 120],
        ['week' => '3 weeks ago', 'new_users' => 45, 'new_regs' => 150],
        ['week' => '2 weeks ago', 'new_users' => 60, 'new_regs' => 200],
        ['week' => 'Last Week', 'new_users' => 75, 'new_regs' => 250],
        ['week' => 'This Week', 'new_users' => 80, 'new_regs' => 280],
    ];

} catch (PDOException $e) {
    $error_message = "Error retrieving analytics data: " . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Analytics - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Reusing and adapting existing admin/organizer styles */
        .analytics-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .analytics-header h1 {
            font-size: 32px;
            color: #333;
            margin-bottom: 5px;
        }

        .chart-panel {
            background-color: #fff;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .chart-panel h3 {
            font-size: 24px;
            color: #6200ea;
            margin-bottom: 20px;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
        }

        .data-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .stat-box {
            padding: 20px;
            border-radius: 8px;
            background-color: #f7f7f7;
            text-align: center;
        }

        .stat-box-value {
            font-size: 30px;
            font-weight: 800;
            color: #6200ea;
            margin-bottom: 5px;
        }

        .stat-box-title {
            font-size: 15px;
            color: #777;
            text-transform: uppercase;
        }
        
        /* Table styles for trends and top events */
        .analytics-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }
        
        .analytics-table {
            width: 100%;
            border-collapse: collapse;
        }

        .analytics-table th, .analytics-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f0f0f0;
            text-align: left;
            font-size: 15px;
        }

        .analytics-table th {
            background-color: #f7f7f7;
            color: #555;
            font-weight: 600;
        }

        .analytics-table tbody tr:last-child td {
            border-bottom: none;
        }
        
        .table-event-title {
            font-weight: 600;
            color: #333;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="analytics-container">
                <div class="analytics-header">
                    <h1>System Analytics & Reports</h1>
                    <p style="color: #777;">In-depth analysis of platform performance, user engagement, and financials.</p>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="chart-panel">
                    <h3><i class="fas fa-money-bill-wave" style="margin-right: 10px;"></i> Financial Overview</h3>
                    <div class="data-grid">
                        <div class="stat-box">
                            <div class="stat-box-value">₹<?php echo number_format($financial_summary['total_fees_collected'], 2); ?></div>
                            <div class="stat-box-title">Total Fees Collected</div>
                        </div>
                        <div class="stat-box">
                            <div class="stat-box-value"><?php echo $financial_summary['paid_registrations']; ?></div>
                            <div class="stat-box-title">Paid Registrations</div>
                        </div>
                        <div class="stat-box">
                            <div class="stat-box-value"><?php echo $financial_summary['free_registrations']; ?></div>
                            <div class="stat-box-title">Free Registrations</div>
                        </div>
                    </div>
                </div>

                <div class="chart-panel">
                    <h3><i class="fas fa-users" style="margin-right: 10px;"></i> User Demographics</h3>
                    <div class="data-grid">
                        <div class="stat-box">
                            <div class="stat-box-value"><?php echo $user_demographics['total_students']; ?></div>
                            <div class="stat-box-title">Registered Students</div>
                        </div>
                        <div class="stat-box">
                            <div class="stat-box-value"><?php echo $user_demographics['total_organizers']; ?></div>
                            <div class="stat-box-title">Approved Organizers</div>
                        </div>
                        <div class="stat-box">
                            <div class="stat-box-value"><?php echo $user_demographics['total_colleges']; ?></div>
                            <div class="stat-box-title">Colleges Represented</div>
                        </div>
                    </div>
                </div>

                <div class="chart-panel">
                    <h3><i class="fas fa-chart-line" style="margin-right: 10px;"></i> Weekly Registration Trends</h3>
                    <div class="analytics-table-wrapper">
                        <table class="analytics-table">
                            <thead>
                                <tr>
                                    <th>Week</th>
                                    <th>New Users</th>
                                    <th>New Registrations</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($registration_trend as $trend): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($trend['week']); ?></td>
                                        <td><?php echo htmlspecialchars($trend['new_users']); ?></td>
                                        <td><?php echo htmlspecialchars($trend['new_regs']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p style="margin-top: 15px; font-size: 14px; color: #777;">
                        (Note: In a live system, this data would power a graphical line chart using a library like Chart.js.)
                    </p>
                </div>
                
                <div class="chart-panel">
                    <h3><i class="fas fa-trophy" style="margin-right: 10px;"></i> Top 5 Most Popular Events</h3>
                    <div class="analytics-table-wrapper">
                        <table class="analytics-table">
                            <thead>
                                <tr>
                                    <th>Event Title</th>
                                    <th>Category</th>
                                    <th>Total Participants</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($top_events)): ?>
                                    <tr><td colspan="3" style="text-align: center; color: #777;">No registration data available.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($top_events as $event): ?>
                                        <tr>
                                            <td class="table-event-title"><?php echo htmlspecialchars($event['title']); ?></td>
                                            <td><?php echo htmlspecialchars(ucfirst($event['category'])); ?></td>
                                            <td><?php echo htmlspecialchars($event['participants']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>