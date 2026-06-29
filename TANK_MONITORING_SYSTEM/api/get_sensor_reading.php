<?php
/**
 * Returns the latest sensor reading from the ESP32.
 * Used by dashboard and maintenance pages for real-time display.
 *
 * Response fields match exactly what ESP32 sends to save_reading.php:
 *   water_level_cm, water_level_percent,
 *   inlet_flow_lpm, outlet_flow_lpm,
 *   sensor_1_flow_lpm, sensor_2_flow_lpm,
 *   pump_status, created_at
 */
header('Content-Type: application/json');
include '../db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$response = ['success' => false];

$r = $conn->query("SELECT * FROM sensor_readings ORDER BY created_at DESC LIMIT 1");
if ($r && $r->num_rows > 0) {
    $row = $r->fetch_assoc();
    $diff = round((float)$row['outlet_flow_lpm'] - ((float)$row['sensor_1_flow_lpm'] + (float)$row['sensor_2_flow_lpm']), 2);
    $response = [
        'success'             => true,
        'water_level_cm'      => (float)$row['water_level_cm'],
        'water_level_percent' => (float)$row['water_level_percent'],
        'inlet_flow_lpm'      => (float)$row['inlet_flow_lpm'],
        'outlet_flow_lpm'     => (float)$row['outlet_flow_lpm'],
        'sensor_1_flow_lpm'   => (float)$row['sensor_1_flow_lpm'],
        'sensor_2_flow_lpm'   => (float)$row['sensor_2_flow_lpm'],
        'pump_status'         => $row['pump_status'],
        'flow_diff'           => $diff,
        'leakage_suspected'   => $diff > 2.0,
        'created_at'          => $row['created_at'],
    ];
} else {
    $response['message'] = 'No sensor data available yet.';
}

echo json_encode($response);
$conn->close();
?>
