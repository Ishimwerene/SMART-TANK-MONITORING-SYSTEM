<?php
/**
 * Returns leakage sensor history from sensor_readings
 * Used by the Leakage Sensor table on the dashboard
 */
header('Content-Type: application/json');
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$rows = [];
$r = $conn->query(
    "SELECT created_at, water_level_percent, sensor_1_flow_lpm, sensor_2_flow_lpm
     FROM sensor_readings
     ORDER BY created_at DESC
     LIMIT 50"
);
if ($r && $r->num_rows > 0) {
    while ($row = $r->fetch_assoc()) {
        $s1  = (float)$row['sensor_1_flow_lpm'];
        $s2  = (float)$row['sensor_2_flow_lpm'];
        $pct = ($s1 > 0.3) ? min(round(($s2 / $s1) * 100, 1), 100) : null;

        if      ($s1 < 0.3)  $status = 'NO FLOW';
        elseif  ($pct < 85)  $status = 'LEAKAGE';
        elseif  ($pct < 95)  $status = 'SUSPECTED';
        else                 $status = 'NORMAL';

        $rows[] = [
            'time'   => date('H:i:s', strtotime($row['created_at'])),
            'level'  => round((float)$row['water_level_percent'], 1),
            's1'     => round($s1, 2),
            's2'     => round($s2, 2),
            'pct'    => $pct,
            'status' => $status
        ];
    }
}

echo json_encode(['success' => true, 'data' => $rows]);
$conn->close();
?>
