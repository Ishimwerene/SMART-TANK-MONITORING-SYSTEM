<?php
header('Content-Type: application/json');
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$latest = null;
$r = $conn->query("SELECT * FROM sensor_readings ORDER BY created_at DESC LIMIT 1");
if ($r && $r->num_rows > 0) $latest = $r->fetch_assoc();

// History arrays
$waterLevels = []; $timestamps = [];
$inletArr = $outletArr = $s1Arr = $s2Arr = $flowLabels = [];

$hist = $conn->query("SELECT water_level_percent, created_at FROM sensor_readings ORDER BY created_at DESC LIMIT 20");
if ($hist && $hist->num_rows > 0) {
    while ($row = $hist->fetch_assoc()) { $waterLevels[] = (float)$row['water_level_percent']; $timestamps[] = $row['created_at']; }
    $waterLevels = array_reverse($waterLevels); $timestamps = array_reverse($timestamps);
}

$fh = $conn->query("SELECT inlet_flow_lpm, outlet_flow_lpm, sensor_1_flow_lpm, sensor_2_flow_lpm, created_at FROM sensor_readings ORDER BY created_at DESC LIMIT 20");
if ($fh && $fh->num_rows > 0) {
    while ($fr = $fh->fetch_assoc()) {
        $inletArr[]   = round((float)$fr['inlet_flow_lpm'], 2);
        $outletArr[]  = round((float)$fr['outlet_flow_lpm'], 2);
        $s1Arr[]      = round((float)$fr['sensor_1_flow_lpm'], 2);
        $s2Arr[]      = round((float)$fr['sensor_2_flow_lpm'], 2);
        $flowLabels[] = $fr['created_at'];
    }
    $inletArr  = array_reverse($inletArr);  $outletArr  = array_reverse($outletArr);
    $s1Arr     = array_reverse($s1Arr);     $s2Arr      = array_reverse($s2Arr);
    $flowLabels = array_reverse($flowLabels);
}

$hasRealData = !empty($waterLevels);

echo json_encode([
    'has_real_data'   => $hasRealData,
    'water_levels'    => $waterLevels,
    'timestamps'      => $timestamps,
    'inlet'           => $inletArr,
    'outlet'          => $outletArr,
    's1'              => $s1Arr,
    's2'              => $s2Arr,
    'flow_labels'     => $flowLabels,
    'latest_level'    => $latest ? (float)$latest['water_level_percent'] : null,
    'latest_cm'       => $latest ? (float)$latest['water_level_cm']      : null,
    'latest_inlet'    => $latest ? (float)$latest['inlet_flow_lpm']      : null,
    'latest_outlet'   => $latest ? (float)$latest['outlet_flow_lpm']     : null,
    'latest_s1'       => $latest ? (float)$latest['sensor_1_flow_lpm']   : null,
    'latest_s2'       => $latest ? (float)$latest['sensor_2_flow_lpm']   : null,
    'pump_status'     => $latest ? $latest['pump_status']                 : 'OFF',
    'updated_at'      => date('H:i:s'),
]);

$conn->close();
?>
