<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'organizer' || ($_SESSION['status'] ?? '') !== 'approved') {
    header("Location: ../../login.php");
    exit();
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$error_message = '';

// --- Fetch Organizer's Events ---
$events = [];
try {
    // CORRECTED QUERY: Only selects columns that exist (id, title, event_date)
    $stmt = $db->prepare("
        SELECT id, title, event_date 
        FROM events 
        WHERE organizer_id = ? AND status = 'approved' 
        ORDER BY event_date DESC
    ");
    $stmt->execute([$organizer_id]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Error fetching events: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Generation - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        .certificate-container {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        .cert-header h1 { color: #6200ea; margin-bottom: 10px; }
        .form-control {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 15px;
            margin-top: 5px;
        }
        .btn-generate {
            background-color: #28a745;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
            width: 100%;
        }
        .btn-generate:disabled { background-color: #ccc; cursor: not-allowed; }
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .alert-info {
            background-color: #e3f2fd;
            color: #2196f3;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            text-align: center;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?>

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="certificate-container">
                <div class="cert-header">
                    <h1><i class="fas fa-certificate"></i> Certificate Generation</h1>
                    <p style="color:#666;">Generate participation certificates for your event attendees.</p>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-error">
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <form id="certificateForm" action="../../backend/generate_certificate_pdf.php" method="POST" target="_blank">
                    <div class="form-group" style="margin-top: 30px;">
                        <label style="font-weight:600;">Select Event *</label>
                        <select name="event_id" id="event_id" class="form-control" required onchange="loadParticipants(this.value)">
                            <option value="">-- Choose an Event --</option>
                            <?php foreach ($events as $event): ?>
                                <option value="<?php echo $event['id']; ?>">
                                    <?php echo htmlspecialchars($event['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-top: 20px;">
                        <label style="font-weight:600;">Select Participant *</label>
                        <select name="student_id" id="student_id" class="form-control" required disabled>
                            <option value="">-- Select Event First --</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-top: 20px;">
                        <label style="font-weight:600;">Certificate Text (Optional)</label>
                        <textarea name="certificate_text" class="form-control" rows="3" placeholder="This is to certify that [Participant Name] has participated..."></textarea>
                        <small style="color: #888;">Available tags: [Participant Name], [Event Title], [Date]</small>
                    </div>

                    <button type="submit" class="btn-generate" id="generateBtn" disabled>
                        <i class="fas fa-file-pdf"></i> Generate PDF Certificate
                    </button>
                </form>

                <?php if (empty($events) && empty($error_message)): ?>
                    <div class="alert-info">
                        You don't have any approved events yet. Please create events and wait for Admin approval.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script>
        function loadParticipants(eventId) {
            const studentSelect = $('#student_id');
            const generateBtn = $('#generateBtn');

            if (!eventId) {
                studentSelect.html('<option value="">-- Select Event First --</option>').prop('disabled', true);
                generateBtn.prop('disabled', true);
                return;
            }

            studentSelect.html('<option value="">Loading...</option>').prop('disabled', true);

            // Call the backend API to fetch participants
            $.ajax({
                url: '../../backend/get_event_participants.php', 
                type: 'GET',
                data: { event_id: eventId },
                dataType: 'json',
                success: function(data) {
                    if (data.error) {
                        studentSelect.html('<option value="">Error: ' + data.error + '</option>');
                    } else if (data.length > 0) {
                        let options = '<option value="">-- Select Participant --</option>';
                        $.each(data, function(index, p) {
                            options += `<option value="${p.student_id}">${p.student_name} (${p.student_email})</option>`;
                        });
                        studentSelect.html(options).prop('disabled', false);
                        generateBtn.prop('disabled', false);
                    } else {
                        studentSelect.html('<option value="">No approved participants found.</option>');
                    }
                },
                error: function(xhr, status, error) {
                    console.error("AJAX Error:", error);
                    studentSelect.html('<option value="">System Error. Check Console.</option>');
                }
            });
        }
    </script>
</body>
</html>