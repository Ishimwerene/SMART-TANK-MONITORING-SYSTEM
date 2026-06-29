<?php
header('Content-Type: application/json');
include 'db_config.php';

mysqli_report(MYSQLI_REPORT_OFF);

$alerts = [];

// 1. Latest water level alert
$r = $conn->query("SELECT water_level_percent FROM sensor_readings ORDER BY created_at DESC LIMIT 1");
if (!$r || $r->num_rows === 0) {
    // fallback to tankdata
    $r = $conn->query("SELECT percentage AS water_level_percent FROM tankdata ORDER BY created_at DESC LIMIT 1");
}
if ($r && $r->num_rows > 0) {
    $level = (float)$r->fetch_assoc()['water_level_percent'];
    if ($level >= 90) {
        $alerts[] = ['type' => 'full',  'level' => 'warning',
                     'message' => "Tank is FULL ({$level}%). Pump should be OFF."];
    } elseif ($level <= 20) {
        $alerts[] = ['type' => 'low',   'level' => 'danger',
                     'message' => "Tank is LOW ({$level}%). Turn on the pump immediately."];
    }
}

// 2. Leakage detection from latest sensor reading
// Logic: outlet - (sensor1 + sensor2) > 2 L/min = suspected leakage
$r2 = $conn->query(
    "SELECT outlet_flow_lpm, sensor_1_flow_lpm, sensor_2_flow_lpm
     FROM sensor_readings ORDER BY created_at DESC LIMIT 1"
);
if ($r2 && $r2->num_rows > 0) {
    $row  = $r2->fetch_assoc();
    $diff = (float)$row['outlet_flow_lpm'] - ((float)$row['sensor_1_flow_lpm'] + (float)$row['sensor_2_flow_lpm']);
    if ($diff > 2.0) {
        $alerts[] = ['type' => 'leakage', 'level' => 'danger',
                     'message' => "Leakage suspected! Flow difference: " . round($diff, 2) . " L/min (Outlet vs Sensor1+Sensor2)."];
    }
}

echo json_encode(['success' => true, 'alerts' => $alerts]);
$conn->close();
?>
