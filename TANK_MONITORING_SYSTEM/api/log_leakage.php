<?php
/**
 * api/log_leakage.php
 * Called by the staff dashboard (view_temp.php) via JS fetch
 * when live polling detects a leakage condition.
 * Inserts one row into leakage_alerts table.
 */
header('Content-Type: application/json');
include '../db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$message = trim($_POST['message'] ?? '');
if ($message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'message is required']);
    exit;
}

// Sanitise — strip any HTML tags
$message = strip_tags($message);

// Insert into leakage_alerts
// Columns: id (auto), message, detected_at (auto timestamp), resolved (default 0)
$stmt = $conn->prepare(
    "INSERT INTO leakage_alerts (message) VALUES (?)"
);
$stmt->bind_param("s", $message);
$ok = $stmt->execute();
$insertedId = $stmt->insert_id;
$stmt->close();
$conn->close();

if ($ok) {
    echo json_encode([
        'success'     => true,
        'id'          => $insertedId,
        'message'     => $message,
        'detected_at' => date('Y-m-d H:i:s'),
        'resolved'    => 0
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'DB insert failed']);
}
?>
