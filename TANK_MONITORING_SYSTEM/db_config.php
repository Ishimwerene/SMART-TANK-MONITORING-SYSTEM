<?php
mysqli_report(MYSQLI_REPORT_OFF); // prevent fatal errors on missing tables

$host = "localhost";
$user = "root";      // Use your DB username
$pass = "";       // Use your DB password
$db   = "sensor_data";  // The database name

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
