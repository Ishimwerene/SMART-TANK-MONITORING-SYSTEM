<?php
header('Content-Type: application/json');
include '../db_config.php';

$pump    = 'OFF';
$kitchen = 'CLOSED';
$toilet  = 'CLOSED';

$r1 = $conn->query("SELECT state FROM pump_status WHERE id = 1");
if ($r1 && $r1->num_rows > 0) $pump = $r1->fetch_assoc()['state'];

$r2 = $conn->query("SELECT state FROM valve_kitchen_status WHERE id = 1");
if ($r2 && $r2->num_rows > 0) $kitchen = $r2->fetch_assoc()['state'];

$r3 = $conn->query("SELECT state FROM valve_toilet_status WHERE id = 1");
if ($r3 && $r3->num_rows > 0) $toilet = $r3->fetch_assoc()['state'];

echo json_encode([
    'pump'          => $pump,
    'valve_kitchen' => $kitchen,
    'valve_toilet'  => $toilet
]);

$conn->close();
?>
