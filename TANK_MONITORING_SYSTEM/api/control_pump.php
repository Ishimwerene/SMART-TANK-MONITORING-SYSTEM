<?php
// Called by ESP32 or dashboard to directly set pump state
header('Content-Type: application/json');
include '../db_config.php';

$state = strtoupper(trim($_POST['state'] ?? $_GET['state'] ?? ''));
if (!in_array($state, ['ON', 'OFF'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid state. Use ON or OFF.']);
    exit;
}

$numeric = $state === 'ON' ? 1 : 0;
$conn->query("UPDATE pump_status SET state='$state', numeric_state=$numeric, updated_at=NOW() WHERE id=1");
$conn->query("INSERT INTO pump_log (state, numeric_state, updated_at) VALUES ('$state', $numeric, NOW())");

echo json_encode(['success' => true, 'state' => $state]);
$conn->close();
?>
