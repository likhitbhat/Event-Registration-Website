<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

if (!isLoggedIn() || getUserRole() !== 'organizer' || ($_SESSION['status'] ?? '') !== 'approved') {
    exit("Access Denied: Your Organizer account status is " . strtoupper($_SESSION['status'] ?? 'pending') . ". You must be approved by the admin to access reports.");
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$success_message = '';
$error_message = '';

// --- Fetch Organizer's Events for Dropdowns ---
$events_stmt = $db->prepare("SELECT id, title FROM events WHERE organizer_id = ? AND status = 'approved' ORDER BY event_date DESC");
$events_stmt->execute([$organizer_id]);
$my_approved_events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Fetch Recent Downloads (Placeholder/Example) ---
// In a real application, you'd save generated report metadata (filename, path, etc.) to a 'reports' table.
// For now, we'll simulate this or display a static message.
// Let's create a simple session-based "recent downloads" for demonstration,
// or you could have a dedicated database table for generated reports.
$recent_downloads = $_SESSION['recent_reports'] ?? [];

// Dummy data for testing if no reports are generated yet
if (empty($recent_downloads)) {
    $recent_downloads = [
        [
            'report_name' => 'Participant List - Tech Summit',
            'event_title' => 'Tech Innovation Summit',
            'generated_date' => 'Dec 14, 2024 2:30 PM',
            'file_size' => '2.3 MB',
            'format' => 'CSV',
            'file_path' => 'dummy_tech_summit.csv' // Point to a dummy file or actual generated file
        ],
        [
            'report_name' => 'Financial Report - Q4 2024',
            'event_title' => 'All Events',
            'generated_date' => 'Dec 13, 2024 10:15 AM',
            'file_size' => '1.8 MB',
            'format' => 'EXCEL',
            'file_path' => 'dummy_financial_q4.xlsx'
        ]
    ];
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Download Reports - FESdmIT</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .page-header h1 {
            font-size: 32px;
            color: #333;
            margin: 0;
        }
        .page-header .search-bar {
            width: 300px;
            padding: 8px 15px;
            border: 1px solid #ddd;
            border-radius: 25px;
            font-size: 14px;
            background-color: #fff;
        }

        .report-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }
        .report-card {
            background-color: #fff;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            text-align: center;
            transition: transform 0.2s;
            border: 1px solid #f0f0f0;
        }
        .report-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }
        .report-card .icon {
            font-size: 48px;
            color: #6200ea;
            margin-bottom: 15px;
        }
        .report-card h3 {
            font-size: 20px;
            color: #333;
            margin-bottom: 10px;
        }
        .report-card p {
            font-size: 14px;
            color: #777;
            margin-bottom: 20px;
        }
        .report-card .btn-download {
            background-color: #6200ea;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background-color 0.3s ease;
        }
        .report-card .btn-download:hover {
            background-color: #4c00b0;
        }

        /* Custom Report Generator */
        .custom-report-generator {
            background-color: #fff;
            border-radius: 12px;
            padding: 35px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            margin-bottom: 40px;
            border: 1px solid #f0f0f0;
        }
        .custom-report-generator h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 25px;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .custom-report-generator h2 i {
            color: #6200ea;
        }
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
            font-size: 14px;
        }
        .form-group select, .form-group input[type="date"], .form-group input[type="text"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
        }
        .form-group.checkbox-group {
            grid-column: span 2; /* Occupy two columns */
        }
        .checkbox-group label {
            margin-bottom: 5px;
            font-weight: normal;
        }
        .checkbox-group div {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 10px;
        }
        .checkbox-group input[type="checkbox"] {
            margin-right: 5px;
        }
        .btn-preview, .btn-generate {
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 25px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: background-color 0.3s ease;
            border: none;
        }
        .btn-preview {
            background-color: #f0f4ff;
            color: #6200ea;
        }
        .btn-preview:hover {
            background-color: #e6e9ff;
        }
        .btn-generate {
            background-color: #6200ea;
            color: white;
            margin-left: 15px;
        }
        .btn-generate:hover {
            background-color: #4c00b0;
        }

        /* Recent Downloads Table */
        .recent-downloads-section h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 25px;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .recent-downloads-section h2 i {
            color: #6200ea;
        }
        .downloads-table-wrapper {
            background-color: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            border: 1px solid #f0f0f0;
        }
        .downloads-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .downloads-table th, .downloads-table td {
            padding: 18px 25px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
            font-size: 14px;
        }
        .downloads-table th {
            background-color: #f7f9fc;
            color: #555;
            font-weight: 600;
            text-transform: uppercase;
        }
        .downloads-table tbody tr:last-child td {
            border-bottom: none;
        }
        .downloads-table tbody tr:hover {
            background-color: #f9fbfd;
        }
        .report-name-cell strong {
            display: block;
            font-size: 15px;
            color: #333;
            margin-bottom: 3px;
        }
        .report-name-cell small {
            color: #777;
            font-size: 12px;
        }
        .format-badge {
            background-color: #e3f2fd;
            color: #2196f3;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
        }
        .actions-cell button, .actions-cell a {
            background: none;
            border: none;
            font-size: 18px;
            margin-right: 10px;
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s ease;
            color: #6200ea;
        }
        .actions-cell button:hover, .actions-cell a:hover {
            opacity: 1;
        }
        .actions-cell .btn-download-icon { color: #4CAF50; } /* Green for download */
        .actions-cell .btn-delete-icon { color: #F44336; } /* Red for delete */
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?>
        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="page-header">
                <h1>Download Reports</h1>
                <input type="text" placeholder="Search reports..." class="search-bar">
            </div>
            <p style="color: #777; margin-bottom: 30px; font-size: 16px;">Export participant lists, event analytics, and detailed reports.</p>

            <?php if ($success_message): ?><div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div><?php endif; ?>

            <div class="report-cards-grid">
                <div class="report-card">
                    <div class="icon"><i class="fas fa-users"></i></div>
                    <h3>Participant Lists</h3>
                    <p>Download complete list of registered participants with contact details.</p>
                    <a href="generate_report.php?type=participants&event_id=all&format=csv" class="btn-download"><i class="fas fa-file-csv"></i> Download CSV</a>
                </div>
                <div class="report-card">
                    <div class="icon"><i class="fas fa-chart-bar"></i></div>
                    <h3>Event Analytics</h3>
                    <p>Comprehensive analytics including registration trends and demographics.</p>
                    <a href="generate_report.php?type=analytics&event_id=all&format=pdf" class="btn-download"><i class="fas fa-file-pdf"></i> Download PDF</a>
                </div>
                <div class="report-card">
                    <div class="icon"><i class="fas fa-dollar-sign"></i></div>
                    <h3>Financial Reports</h3>
                    <p>Revenue reports, ticket sales, and financial breakdown by event.</p>
                    <a href="generate_report.php?type=financial&event_id=all&format=excel" class="btn-download"><i class="fas fa-file-excel"></i> Download Excel</a>
                </div>
                <div class="report-card">
                    <div class="icon"><i class="fas fa-award"></i></div>
                    <h3>Certificates</h3>
                    <p>Generate and download participation certificates for attendees.</p>
                    <a href="generate_certificate.php" class="btn-download"><i class="fas fa-certificate"></i> Generate Certificates</a>
                </div>
            </div>

            <div class="custom-report-generator">
                <h2><i class="fas fa-cogs"></i> Custom Report Generator</h2>
                <form action="generate_report.php" method="POST">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="selectEvent">Select Event</label>
                            <select id="selectEvent" name="event_id">
                                <option value="all">All Events</option>
                                <?php foreach ($my_approved_events as $event): ?>
                                    <option value="<?php echo $event['id']; ?>"><?php echo htmlspecialchars($event['title']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="reportType">Report Type</label>
                            <select id="reportType" name="report_type">
                                <option value="participants_list">Participants List</option>
                                <option value="registrations_overview">Registrations Overview</option>
                                <option value="attendance_report">Attendance Report</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="fromDate">From Date</label>
                            <input type="date" id="fromDate" name="from_date" value="2025-01-01">
                        </div>
                        <div class="form-group">
                            <label for="toDate">To Date</label>
                            <input type="date" id="toDate" name="to_date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="format">Format</label>
                            <select id="format" name="format">
                                <option value="csv">CSV</option>
                                <option value="excel">Excel (XLSX)</option>
                                <option value="pdf">PDF</option>
                            </select>
                        </div>
                        <div class="form-group checkbox-group">
                            <label>Include Fields</label>
                            <div>
                                <label><input type="checkbox" name="fields[]" value="name" checked> Name</label>
                                <label><input type="checkbox" name="fields[]" value="email" checked> Email</label>
                                <label><input type="checkbox" name="fields[]" value="phone"> Phone</label>
                                <label><input type="checkbox" name="fields[]" value="registration_date"> Registration Date</label>
                                <label><input type="checkbox" name="fields[]" value="payment_status"> Payment Status</label>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-preview"><i class="fas fa-eye"></i> Preview Report</button>
                    <button type="submit" class="btn-generate"><i class="fas fa-download"></i> Generate & Download</button>
                </form>
            </div>

            <div class="recent-downloads-section">
                <h2><i class="fas fa-history"></i> Recent Downloads</h2>
                <div class="downloads-table-wrapper">
                    <table class="downloads-table">
                        <thead>
                            <tr>
                                <th>Report Name</th>
                                <th>Event</th>
                                <th>Generated Date</th>
                                <th>File Size</th>
                                <th>Format</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recent_downloads)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 30px; color: #777;">No recent reports found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recent_downloads as $report): ?>
                                    <tr>
                                        <td class="report-name-cell">
                                            <strong><?php echo htmlspecialchars($report['report_name']); ?></strong>
                                            <small>Complete attendee information</small>
                                        </td>
                                        <td><?php echo htmlspecialchars($report['event_title']); ?></td>
                                        <td><?php echo htmlspecialchars($report['generated_date']); ?></td>
                                        <td><?php echo htmlspecialchars($report['file_size']); ?></td>
                                        <td><span class="format-badge"><?php echo htmlspecialchars($report['format']); ?></span></td>
                                        <td class="actions-cell">
                                            <a href="<?php echo htmlspecialchars($report['file_path']); ?>" download title="Download"><button type="button" class="btn-download-icon"><i class="fas fa-download"></i></button></a>
                                            <button type="button" title="Delete" class="btn-delete-icon" onclick="alert('Delete functionality to be implemented for: <?php echo htmlspecialchars($report['report_name']); ?>')"><i class="fas fa-trash-alt"></i></button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>