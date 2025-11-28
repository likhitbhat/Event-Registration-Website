<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

if (!isLoggedIn() || getUserRole() !== 'organizer') {
    header("Location: ../../login.php");
    exit();
}

$organizer_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();
$success_message = '';
$error_message = '';

// --- FETCH ORGANIZER'S EVENTS ---
$events = $db->prepare("SELECT id, title FROM events WHERE organizer_id = ? AND status = 'approved'");
$events->execute([$organizer_id]);
$my_events = $events->fetchAll(PDO::FETCH_ASSOC);

// --- ACTION: ANNOUNCE WINNER ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['announce_winner'])) {
    $event_id = sanitizeInput($_POST['event_id']);
    $student_id = sanitizeInput($_POST['student_id']);
    $position = sanitizeInput($_POST['position']);
    $prize_details = sanitizeInput($_POST['prize_details']);

    if (empty($event_id) || empty($student_id) || empty($position)) {
        $error_message = "Please select an event, a student, and a position.";
    } else {
        try {
            // Check if this position is already taken for this event
            $check_stmt = $db->prepare("SELECT id FROM winners WHERE event_id = ? AND position = ?");
            $check_stmt->execute([$event_id, $position]);
            
            if ($check_stmt->rowCount() > 0) {
                $error_message = "A winner for " . strtoupper($position) . " place has already been announced for this event.";
            } else {
                $stmt = $db->prepare("INSERT INTO winners (event_id, student_id, position, prize_details, announced_by) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$event_id, $student_id, $position, $prize_details, $organizer_id]);
                $success_message = "Winner announced successfully!";
            }
        } catch (PDOException $e) {
            $error_message = "Database Error: " . $e->getMessage();
        }
    }
}

// --- FETCH RECENT WINNERS ---
$recent_winners = [];
try {
    $w_stmt = $db->prepare("
        SELECT w.position, w.prize_details, u.name as student_name, e.title as event_title 
        FROM winners w 
        JOIN users u ON w.student_id = u.id 
        JOIN events e ON w.event_id = e.id 
        WHERE e.organizer_id = ? 
        ORDER BY w.announced_at DESC
    ");
    $w_stmt->execute([$organizer_id]);
    $recent_winners = $w_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announce Winners - FESdmIT</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .form-container { background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); max-width: 800px; margin: 0 auto; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #555; }
        .form-group select, .form-group input { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; }
        .btn-submit { background: #6200ea; color: white; border: none; padding: 12px 25px; border-radius: 6px; cursor: pointer; font-weight: 600; width: 100%; }
        .btn-submit:hover { background: #4c00b0; }
        
        .winners-table { width: 100%; border-collapse: collapse; margin-top: 20px; background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .winners-table th, .winners-table td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        .winners-table th { background: #f7f9fc; color: #555; font-weight: 600; }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_organizer.php'; ?>
        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <h1 style="margin-bottom: 20px; color: #333;">Announce Winners</h1>
            
            <?php if ($success_message): ?><div class="alert alert-success" style="margin-bottom:20px;"><?php echo $success_message; ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="alert alert-error" style="margin-bottom:20px;"><?php echo $error_message; ?></div><?php endif; ?>

            <div class="form-container">
                <form method="POST">
                    <input type="hidden" name="announce_winner" value="1">
                    
                    <div class="form-group">
                        <label>Select Event</label>
                        <select name="event_id" id="eventSelect" required onchange="loadParticipants(this.value)">
                            <option value="">-- Choose Event --</option>
                            <?php foreach ($my_events as $event): ?>
                                <option value="<?php echo $event['id']; ?>"><?php echo htmlspecialchars($event['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Select Student</label>
                        <select name="student_id" id="studentSelect" required disabled>
                            <option value="">-- Select Event First --</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Position</label>
                        <select name="position" required>
                            <option value="first">1st Place (Winner)</option>
                            <option value="second">2nd Place (Runner Up)</option>
                            <option value="third">3rd Place</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Prize Details (Optional)</label>
                        <input type="text" name="prize_details" placeholder="e.g., Trophy + $500">
                    </div>

                    <button type="submit" class="btn-submit">Announce Winner</button>
                </form>
            </div>

            <h2 style="margin-top: 40px; color: #333;">Recently Announced</h2>
            <table class="winners-table">
                <thead>
                    <tr>
                        <th>Position</th>
                        <th>Student Name</th>
                        <th>Event</th>
                        <th>Prize</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_winners)): ?>
                        <tr><td colspan="4" style="text-align:center; color:#777;">No winners announced yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recent_winners as $w): ?>
                            <tr>
                                <td><span style="font-weight:700; color:#6200ea;"><?php echo ucfirst($w['position']); ?></span></td>
                                <td><?php echo htmlspecialchars($w['student_name']); ?></td>
                                <td><?php echo htmlspecialchars($w['event_title']); ?></td>
                                <td><?php echo htmlspecialchars($w['prize_details']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            
            <div style="height: 50px;"></div>
        </div>
    </div>

    <script>
    function loadParticipants(eventId) {
        const studentSelect = document.getElementById('studentSelect');
        if (!eventId) {
            studentSelect.innerHTML = '<option value="">-- Select Event First --</option>';
            studentSelect.disabled = true;
            return;
        }

        studentSelect.disabled = true;
        studentSelect.innerHTML = '<option>Loading...</option>';

        // Use the existing admin API but we need to make sure organizer can access a similar data source.
        // For simplicity in this architecture, we'll assume a quick fetch logic here or reuse the get_user_events logic logic adapted.
        // Ideally, create a backend/organizer/get_participants_api.php. I will inline a fetch to a file we'll create below.
        
        fetch('get_event_participants_api.php?event_id=' + eventId)
            .then(response => response.json())
            .then(data => {
                studentSelect.innerHTML = '<option value="">-- Select Student --</option>';
                if (data.length > 0) {
                    data.forEach(student => {
                        const option = document.createElement('option');
                        option.value = student.id;
                        option.textContent = student.name + ' (' + student.email + ')';
                        studentSelect.appendChild(option);
                    });
                    studentSelect.disabled = false;
                } else {
                    studentSelect.innerHTML = '<option value="">No participants found</option>';
                }
            })
            .catch(err => {
                studentSelect.innerHTML = '<option value="">Error loading participants</option>';
            });
    }
    </script>
</body>
</html>