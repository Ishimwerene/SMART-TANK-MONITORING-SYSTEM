<?php
include 'auth.php';
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'staff') {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'maintenance') {
        header('Location: maintenance.php');
    } elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: view_temp.php');
    }
    exit();
}

$report = ['total' => 0, 'active' => 0, 'resolved' => 0, 'latest' => null];
$res = $conn->query(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN resolved = 0 THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN resolved = 1 THEN 1 ELSE 0 END) AS resolved,
        MAX(detected_at) AS latest
     FROM leakage_alerts"
);
if ($res && $row = $res->fetch_assoc()) {
    $report['total']    = (int)$row['total'];
    $report['active']   = (int)$row['active'];
    $report['resolved'] = (int)$row['resolved'];
    $report['latest']   = $row['latest'];
}

$alerts = [];
$q = $conn->query(
    "SELECT id, message, resolved, detected_at
     FROM leakage_alerts
     ORDER BY detected_at DESC
     LIMIT 20"
);
if ($q) {
    while ($row = $q->fetch_assoc()) {
        $alerts[] = $row;
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>Maintenance Report — RP Musanze</title>
  <style>
    <?php include 'sidebar_css.php'; ?>
    .page-wrap { margin-left: 210px; flex: 1; padding-bottom: 30px; }
    .hero-banner { background: linear-gradient(135deg, #05aaf1 0%, #0270a8 100%); padding: 26px 34px; color: #fff; box-shadow: 0 5px 28px rgba(0,0,0,0.18); margin-bottom: 22px; border-radius: 20px 0 0 20px; }
    .hero-banner h1 { margin: 0 0 10px; font-size: clamp(28px, 3vw, 38px); font-weight: 800; }
    .hero-banner p { margin: 0; max-width: 760px; line-height: 1.7; color: rgba(255,255,255,0.92); }
    .summary-grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(220px,1fr)); gap: 18px; margin: 0 30px 22px; }
    .summary-card { background: #fff; border-radius: 18px; padding: 24px; box-shadow: 0 10px 32px rgba(0,0,0,0.06); }
    .summary-card h3 { margin: 0 0 14px; font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: #555; }
    .summary-card .value { font-size: 38px; font-weight: 800; color: #05aaf1; }
    .summary-card .label { margin-top: 8px; font-size: 12px; color: #777; line-height: 1.6; }
    .panel { background: #fff; border-radius: 18px; padding: 24px; box-shadow: 0 10px 32px rgba(0,0,0,0.04); margin: 0 30px; }
    .panel-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
    .panel-header h2 { margin: 0; font-size: 18px; color: #222; }
    .panel-header p { margin: 0; color: #666; font-size: 13px; max-width: 600px; }
    .btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: 12px; border: none; background: #05aaf1; color: #fff; font-weight: 700; cursor: pointer; text-decoration: none; transition: background .2s; }
    .btn:hover { background: #0489c7; }
    .status-pill { display: inline-flex; align-items: center; gap: 8px; padding: 5px 11px; border-radius: 999px; font-size: 11px; font-weight: 700; }
    .status-pill.active   { background: #e8f5e9; color: #2e7d32; }
    .status-pill.resolved { background: #f1f8f1; color: #388e3c; }
    .status-pill.unresolved { background: #fdecea; color: #c62828; }
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; min-width: 740px; }
    th, td { padding: 14px 16px; border-bottom: 1px solid #f0f4f8; font-size: 13px; text-align: left; }
    th { background: #f7fbff; color: #555; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
    tr:hover td { background: #f9fbff; }
    .note-box { background: #eef7ff; border-left: 4px solid #05aaf1; padding: 16px 18px; border-radius: 12px; margin-top: 18px; color: #184d72; font-size: 13px; line-height: 1.75; }
    .empty-state { text-align: center; color: #888; padding: 40px 0; font-size: 14px; }
    @media (max-width: 900px) { .summary-grid { margin: 0 20px 22px; } .panel { margin: 0 20px; } }
  </style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div class="page-wrap">
  <div class="hero-banner">
    <h1>Maintenance Report</h1>
    <p>Staff can now view a structured maintenance summary and recent leakage findings from the maintenance team. This page gives a clear, modern report without exposing control actions.</p>
  </div>

  <div class="summary-grid">
    <div class="summary-card">
      <h3>Total Maintenance Alerts</h3>
      <div class="value"><?= $report['total'] ?></div>
      <div class="label">All alerts captured in the system, including active and resolved events.</div>
    </div>
    <div class="summary-card">
      <h3>Active Alerts</h3>
      <div class="value"><?= $report['active'] ?></div>
      <div class="label">Current alerts that are still unresolved and need attention.</div>
    </div>
    <div class="summary-card">
      <h3>Resolved Alerts</h3>
      <div class="value"><?= $report['resolved'] ?></div>
      <div class="label">Alerts already handled by maintenance and marked resolved.</div>
    </div>
    <div class="summary-card">
      <h3>Latest Alert</h3>
      <div class="value"><?= $report['latest'] ? date('d M Y', strtotime($report['latest'])) : '—' ?></div>
      <div class="label"><?= $report['latest'] ? date('H:i', strtotime($report['latest'])) : 'No alerts yet' ?></div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-header">
      <div>
        <h2>Recent Maintenance Findings</h2>
        <p>Latest alert messages from the maintenance log. These entries help staff understand what maintenance is tracking without changing the system state.</p>
      </div>
      <a href="view_temp.php" class="btn">← Back to Dashboard</a>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Detected At</th>
            <th>Status</th>
            <th>Message</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($alerts)): ?>
            <tr><td colspan="4" class="empty-state">No maintenance alerts are available at this time.</td></tr>
          <?php else: ?>
            <?php foreach ($alerts as $index => $alert): ?>
              <tr>
                <td><?= $index + 1 ?></td>
                <td><?= date('d M Y H:i', strtotime($alert['detected_at'])) ?></td>
                <td><span class="status-pill <?= $alert['resolved'] ? 'resolved' : 'unresolved' ?>"><?= $alert['resolved'] ? 'Resolved' : 'Active' ?></span></td>
                <td><?= htmlspecialchars($alert['message']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="note-box">
      <strong>Note:</strong> This report is read-only for staff. If you need a maintenance follow-up, contact the maintenance team directly or check the alert message dates above.
    </div>
  </div>
</div>
</body>
</html>
