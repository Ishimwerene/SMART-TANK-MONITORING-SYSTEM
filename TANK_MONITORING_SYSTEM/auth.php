<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

function requireAdmin() {
    if ($_SESSION['role'] !== 'admin') {
        // Send each role to their own dashboard
        $dest = $_SESSION['role'] === 'maintenance' ? 'maintenance.php' : 'view_temp.php';
        header("Location: $dest");
        exit();
    }
}

function requireMaintenance() {
    if ($_SESSION['role'] !== 'maintenance') {
        header('Location: index.php');
        exit();
    }
}
?>
