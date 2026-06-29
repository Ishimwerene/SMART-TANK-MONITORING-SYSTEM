<?php
/**
 * Returns inlet/outlet flow history from sensor_readings
 * Used by the Water Entry & Exit table on the dashboard
 */
header('Content-Type: application/json');
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$rows = [];
$r = $conn->query(
    "SELECT created_at, water_level_percent, inlet_flow_lpm, outlet_flow_lpm, pump_status
     FROM sensor_readings
     ORDER BY created_at DESC
     LIMIT 50"
);
if ($r && $r->num_rows > 0) {
    while ($row = $r->fetch_assoc()) {
        $inlet  = (float)$row['inlet_flow_lpm'];
        $outlet = (float)$row['outlet_flow_lpm'];
        $rows[] = [
            'time'    => date('H:i:s', strtotime($row['created_at'])),
            'level'   => round((float)$row['water_level_percent'], 1),
            'inlet'   => round($inlet,  2),
            'outlet'  => round($outlet, 2),
            'net'     => round($inlet - $outlet, 2),
            'pump'    => $row['pump_status']
        ];
    }
}

echo json_encode(['success' => true, 'data' => $rows]);
$conn->close();
?>
