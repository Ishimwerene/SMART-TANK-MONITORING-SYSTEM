<?php
// Called by ESP32 or dashboard to directly set valve state
header('Content-Type: application/json');
include '../db_config.php';

$valve = strtolower(trim($_POST['valve'] ?? $_GET['valve'] ?? ''));
$state = strtoupper(trim($_POST['state'] ?? $_GET['state'] ?? ''));

if (!in_array($valve, ['kitchen', 'toilet'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid valve. Use kitchen or toilet.']);
    exit;
}
if (!in_array($state, ['OPEN', 'CLOSED'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid state. Use OPEN or CLOSED.']);
    exit;
}

$numeric = $state === 'OPEN' ? 1 : 0;
$table   = $valve === 'kitchen' ? 'valve_kitchen' : 'valve_toilet';

$conn->query("UPDATE {$table}_status SET state='$state', numeric_state=$numeric, updated_at=NOW() WHERE id=1");
$conn->query("INSERT INTO {$table}_log (state, numeric_state, updated_at) VALUES ('$state', $numeric, NOW())");

echo json_encode(['success' => true, 'valve' => $valve, 'state' => $state]);
$conn->close();
?>
