<?php
/**
 * Legacy endpoint — solenoid replaced by kitchen/toilet valves.
 * Returns kitchen valve state for backward compatibility.
 */
header('Content-Type: application/json');
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$response = ['success' => false];
$r = $conn->query("SELECT state, numeric_state, updated_at FROM valve_kitchen_status WHERE id = 1");
if ($r && $r->num_rows > 0) {
    $row = $r->fetch_assoc();
    $response = [
        'success'       => true,
        'state'         => $row['state'],
        'numeric_state' => (int)$row['numeric_state'],
        'is_open'       => $row['state'] === 'OPEN',
        'timestamp'     => $row['updated_at']
    ];
} else {
    $response['message'] = 'No valve record found';
}

echo json_encode($response);
$conn->close();
?>
