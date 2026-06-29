<?php
// Shared sidebar — include after session/auth
$current_page = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? 'staff';
?>
<aside class="sidebar">
  <div class="brand"><h3>IoT Water Tank</h3><p>RP Musanze College</p></div>

  <div class="user-info">
    <div class="uname"><?= htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']) ?></div>
    <span class="urole"><?= ucfirst($role) ?></span>
  </div>

  <nav>
    <?php if ($role !== 'admin'): ?>
    <a href="view_temp.php" <?= $current_page === 'view_temp.php' ? 'class="active"' : '' ?>>
      <span>📊</span> Dashboard
    </a>
    <?php if ($role === 'staff'): ?>
    <a href="staff_report.php" <?= $current_page === 'staff_report.php' ? 'class="active"' : '' ?>>
      <span>📄</span> Maintenance Report
    </a>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($role === 'admin'): ?>
    <a href="admin_dashboard.php" <?= $current_page === 'admin_dashboard.php' ? 'class="active"' : '' ?>>
      <span>📌</span> Admin Dashboard
    </a>
    <a href="register_user.php" <?= $current_page === 'register_user.php' ? 'class="active"' : '' ?>>
      <span>➕</span> Register User
    </a>
    <a href="users.php" <?= $current_page === 'users.php' ? 'class="active"' : '' ?>>
      <span>👥</span> Manage Users
    </a>
    <?php endif; ?>
  </nav>

  <div class="logout-section">
    <a href="logout.php"><span>🚪</span> Logout</a>
  </div>
</aside>
