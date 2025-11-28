<?php
session_start();
require_once '../db_connection.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

// 1. Security Check
if (!isLoggedIn()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$database = new Database();
$db = $database->getConnection();

$response = [
    'count' => 0,
    'notifications' => []
];

try {
    // 2. Get Unread Count
    $count_stmt = $db->prepare("SELECT COUNT(id) FROM notifications WHERE user_id = ? AND is_read = 0");
    $count_stmt->execute([$user_id]);
    $response['count'] = $count_stmt->fetchColumn();

    // 3. Get Recent Notifications (Limit 5)
    $list_stmt = $db->prepare("
        SELECT id, title, message, type, created_at, is_read 
        FROM notifications 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $list_stmt->execute([$user_id]);
    $notifications = $list_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format time for display (e.g., "2 mins ago")
    foreach ($notifications as &$note) {
        $note['time_ago'] = time_elapsed_string($note['created_at']);
    }
    $response['notifications'] = $notifications;

} catch (PDOException $e) {
    // Return empty on error to prevent breaking UI
}

echo json_encode($response);

// Helper function for time ago
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$string) return 'just now';
    $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}
?>