<?php
header('Content-Type: application/json');
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Ensure row exists
$conn->query("INSERT IGNORE INTO valve_kitchen_status (id, state, numeric_state) VALUES (1, 'CLOSED', 0)");

$response = ['success' => false];
$result = $conn->query("SELECT state, numeric_state, updated_at FROM valve_kitchen_status WHERE id = 1");
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $response = [
        'success'       => true,
        'state'         => $row['state'],
        'numeric_state' => (int)$row['numeric_state'],
        'is_open'       => $row['state'] === 'OPEN',
        'timestamp'     => $row['updated_at']
    ];
} else {
    $response['message'] = 'No kitchen valve record found';
}

echo json_encode($response);
$conn->close();
?>
