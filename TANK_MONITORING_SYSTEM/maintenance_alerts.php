<?php
include 'auth.php';
requireMaintenance();
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['resolve_id'])) {
        $id = (int)$_POST['resolve_id'];
        $conn->query("UPDATE leakage_alerts SET resolved = 1 WHERE id = $id");
    }
    if (!empty($_POST['unresolve_id'])) {
        $id = (int)$_POST['unresolve_id'];
        $conn->query("UPDATE leakage_alerts SET resolved = 0 WHERE id = $id");
    }
    if (!empty($_POST['delete_id'])) {
        $id = (int)$_POST['delete_id'];
        $conn->query("DELETE FROM leakage_alerts WHERE id = $id");
    }
    if (!empty($_POST['delete_all_resolved'])) {
        $conn->query("DELETE FROM leakage_alerts WHERE resolved = 1");
    }
    if (!empty($_POST['delete_all'])) {
        $conn->query("DELETE FROM leakage_alerts");
    }
    header('Location: maintenance_alerts.php');
    exit();
}

$filter   = $_GET['filter'] ?? 'all';
$where    = $filter === 'active' ? 'WHERE resolved = 0' : ($filter === 'resolved' ? 'WHERE resolved = 1' : '');
$alerts   = [];
$ra = $conn->query("SELECT * FROM leakage_alerts $where ORDER BY detected_at DESC");
if ($ra) while ($row = $ra->fetch_assoc()) $alerts[] = $row;

$total_active   = 0; $total_resolved = 0;
$counts = $conn->query("SELECT resolved, COUNT(*) as cnt FROM leakage_alerts GROUP BY resolved");
if ($counts) while ($c = $counts->fetch_assoc()) {
    if ($c['resolved']) $total_resolved = $c['cnt'];
    else $total_active = $c['cnt'];
}
$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>Leakage Alerts — RP Musanze</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', sans-serif; background: #eef2f7; color: #333; display: flex; min-height: 100vh; }
    .sidebar { width: 210px; min-width: 210px; background: #05aaf1; display: flex; flex-direction: column; position: fixed; left: 0; top: 0; bottom: 0; box-shadow: 3px 0 12px rgba(0,0,0,0.12); z-index: 100; }
    .sidebar .brand { padding: 22px 18px 16px; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .sidebar .brand h3 { color: #fff; font-size: 14px; font-weight: 700; }
    .sidebar .brand p  { color: rgba(255,255,255,0.65); font-size: 11px; margin-top: 3px; }
    .sidebar .user-info { padding: 14px 18px; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .sidebar .user-info .uname { color: #fff; font-size: 13px; font-weight: 600; }
    .sidebar .user-info .urole { display: inline-block; margin-top: 4px; background: rgba(255,255,255,0.2); color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 2px 8px; border-radius: 10px; }
    .sidebar nav { flex: 1; padding: 14px 0; }
    .sidebar nav a { display: flex; align-items: center; gap: 10px; color: rgba(255,255,255,0.85); padding: 12px 20px; text-decoration: none; font-size: 13px; font-weight: 500; transition: background .2s; }
    .sidebar nav a:hover, .sidebar nav a.active { background: rgba(255,255,255,0.18); color: #fff; }
    .sidebar .logout-section { padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.2); }
    .sidebar .logout-section a { display: flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.75); text-decoration: none; font-size: 13px; }
    .page-wrap { margin-left: 210px; flex: 1; }
    .page-header { background: linear-gradient(135deg,#05aaf1 0%,#0270a8 100%); padding: 22px 32px; box-shadow: 0 3px 10px rgba(5,170,241,0.25); }
    .page-header h2 { color: #fff; font-size: 1.2rem; font-weight: 700; }
    .page-header p  { color: rgba(255,255,255,0.75); font-size: 12px; margin-top: 4px; }
    .main { padding: 24px 30px; }
    .filter-bar { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; align-items: center; }
    .filter-bar a { padding: 7px 18px; border-radius: 20px; text-decoration: none; font-size: 13px; font-weight: 600; border: 2px solid #ddd; color: #555; transition: all .2s; }
    .filter-bar a.active, .filter-bar a:hover { background: #05aaf1; border-color: #05aaf1; color: #fff; }
    .panel { background: #fff; border-radius: 12px; padding: 22px; box-shadow: 0 3px 14px rgba(0,0,0,0.06); }
    .alert-item { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 14px 16px; border-radius: 8px; margin-bottom: 10px; border-left: 4px solid #e53935; background: #fdecea; }
    .alert-item.resolved { border-left-color: #28a745; background: #f1f8f1; }
    .alert-msg  { font-size: 13px; color: #333; font-weight: 500; }
    .alert-time { font-size: 11px; color: #888; margin-top: 4px; }
    .alert-actions { display: flex; gap: 6px; flex-shrink: 0; }
    .btn { padding: 5px 12px; border: none; border-radius: 5px; font-size: 11px; font-weight: 600; cursor: pointer; }
    .btn-success { background: #28a745; color: #fff; } .btn-success:hover { background: #218838; }
    .btn-warning { background: #ffa000; color: #fff; } .btn-warning:hover { background: #e65100; }
    .btn-danger  { background: #e53935; color: #fff; } .btn-danger:hover  { background: #b71c1c; }
    .summary-cards { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 22px; }
    .sum-card { border-radius: 10px; padding: 18px 20px; text-align: center; }
    .sum-card.red   { background: #fdecea; border-left: 4px solid #e53935; }
    .sum-card.green { background: #e8f5e9; border-left: 4px solid #28a745; }
    .sum-card .sv { font-size: 36px; font-weight: 700; }
    .sum-card.red   .sv { color: #e53935; }
    .sum-card.green .sv { color: #28a745; }
    .sum-card .sl { font-size: 12px; color: #777; margin-top: 4px; text-transform: uppercase; letter-spacing: .5px; }
    .empty { text-align: center; padding: 40px; color: #aaa; font-size: 14px; }
  </style>
</head>
<body>

<aside class="sidebar">
  <div class="brand"><h3>IoT Water Tank</h3><p>RP Musanze College</p></div>
  <div class="user-info">
    <div class="uname"><?= htmlspecialchars($_SESSION['full_name'] ?? '') ?></div>
    <span class="urole">Maintenance</span>
  </div>
  <nav>
    <a href="maintenance.php"><span>🔧</span> Dashboard</a>
    <a href="maintenance_alerts.php" class="active"><span>🚨</span> All Alerts</a>
  </nav>
  <div class="logout-section">
    <a href="logout.php"><span>🚪</span> Logout</a>
  </div>
</aside>

<div class="page-wrap">
  <div class="page-header">
    <h2>🚨 Leakage Alerts History</h2>
    <p>All detected leakage events — mark them resolved once the issue is fixed.</p>
  </div>

  <div class="main">

    <div class="summary-cards">
      <div class="sum-card red">
        <div class="sv"><?= $total_active ?></div>
        <div class="sl">Active Alerts</div>
      </div>
      <div class="sum-card green">
        <div class="sv"><?= $total_resolved ?></div>
        <div class="sl">Resolved Alerts</div>
      </div>
    </div>

    <div class="filter-bar">
      <span style="font-size:13px;color:#777;font-weight:600;">Filter:</span>
      <a href="?filter=all"      class="<?= $filter === 'all'      ? 'active' : '' ?>">All (<?= $total_active + $total_resolved ?>)</a>
      <a href="?filter=active"   class="<?= $filter === 'active'   ? 'active' : '' ?>">Active (<?= $total_active ?>)</a>
      <a href="?filter=resolved" class="<?= $filter === 'resolved' ? 'active' : '' ?>">Resolved (<?= $total_resolved ?>)</a>

      <!-- Bulk actions -->
      <?php if ($total_resolved > 0): ?>
      <form method="POST" style="margin-left:auto;" onsubmit="return confirm('Delete all resolved alerts?')">
        <input type="hidden" name="delete_all_resolved" value="1">
        <button type="submit" class="btn btn-danger">🗑 Delete All Resolved</button>
      </form>
      <?php endif; ?>
      <?php if (($total_active + $total_resolved) > 0): ?>
      <form method="POST" onsubmit="return confirm('Delete ALL alerts? This cannot be undone.')">
        <input type="hidden" name="delete_all" value="1">
        <button type="submit" class="btn btn-danger" style="background:#b71c1c;">🗑 Delete All</button>
      </form>
      <?php endif; ?>
    </div>

    <div class="panel">
      <?php if (empty($alerts)): ?>
        <div class="empty">✅ No alerts found for this filter.</div>
      <?php else: ?>
        <?php foreach ($alerts as $a): ?>
        <div class="alert-item <?= $a['resolved'] ? 'resolved' : '' ?>">
          <div style="flex:1;">
            <div class="alert-msg">💧 <?= htmlspecialchars($a['message']) ?></div>
            <div class="alert-time">
              📍 Kitchen Line &nbsp;·&nbsp; Detected: <?= date('d M Y H:i:s', strtotime($a['detected_at'])) ?>
              <?php if ($a['resolved']): ?>
                &nbsp;·&nbsp; <span style="color:#28a745;font-weight:700;">✓ RESOLVED</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="alert-actions">
            <?php if (!$a['resolved']): ?>
            <form method="POST">
              <input type="hidden" name="resolve_id" value="<?= $a['id'] ?>">
              <button type="submit" class="btn btn-success">✓ Resolve</button>
            </form>
            <?php else: ?>
            <form method="POST">
              <input type="hidden" name="unresolve_id" value="<?= $a['id'] ?>">
              <button type="submit" class="btn btn-warning">↩ Reopen</button>
            </form>
            <?php endif; ?>
            <form method="POST" onsubmit="return confirm('Delete this alert?')">
              <input type="hidden" name="delete_id" value="<?= $a['id'] ?>">
              <button type="submit" class="btn btn-danger">🗑 Delete</button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

  </div>
</div>
</body>
</html>
