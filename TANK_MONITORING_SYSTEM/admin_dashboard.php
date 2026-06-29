<?php
include 'auth.php';
requireAdmin();
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Summary counts
$summary = [
    'total'       => 0,
    'staff'       => 0,
    'maintenance' => 0,
    'active'      => 0,
    'inactive'    => 0,
];

$result = $conn->query(
    "SELECT role, COALESCE(is_active,1) AS is_active, COUNT(*) AS count
     FROM users GROUP BY role, is_active"
);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $role  = $row['role'];
        $count = (int)$row['count'];
        $summary['total'] += $count;
        if ($role === 'staff')       $summary['staff']       += $count;
        if ($role === 'maintenance') $summary['maintenance'] += $count;
        if ($row['is_active'])       $summary['active']      += $count;
        else                         $summary['inactive']    += $count;
    }
}

// Recent users
$recentUsers = [];
$r = $conn->query(
    "SELECT id, full_name, username, email, role,
            COALESCE(is_active,1) AS is_active, created_at
     FROM users WHERE role != 'admin'
     ORDER BY created_at DESC LIMIT 7"
);
if ($r) while ($row = $r->fetch_assoc()) $recentUsers[] = $row;

$conn->close();

$adminName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
$today     = date('l, d F Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="shortcut icon" href="image.ico">
  <title>Admin Dashboard — RP Musanze</title>
  <style>
    <?php include 'sidebar_css.php'; ?>

    /* ── Page layout ── */
    .page-wrap {
      margin-left: 210px;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      background: #f0f4f8;
    }

    /* ── Top header bar ── */
    .topbar {
      background: #fff;
      border-bottom: 1px solid #e8edf2;
      padding: 0 32px;
      height: 64px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      position: sticky;
      top: 0;
      z-index: 50;
      box-shadow: 0 1px 8px rgba(0,0,0,0.06);
    }
    .topbar-left h2 {
      font-size: 17px;
      font-weight: 700;
      color: #1a2332;
      margin: 0;
    }
    .topbar-left p {
      font-size: 12px;
      color: #94a3b8;
      margin: 2px 0 0;
    }
    .topbar-right {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .topbar-date {
      font-size: 12px;
      color: #94a3b8;
      font-weight: 500;
    }
    .topbar-avatar {
      width: 36px;
      height: 36px;
      background: #05aaf1;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      font-size: 14px;
      font-weight: 700;
    }

    /* ── Main content ── */
    .main {
      padding: 28px 32px;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 28px;
    }

    /* ── Welcome banner ── */
    .welcome-banner {
      background: linear-gradient(135deg, #05aaf1 0%, #0489c7 60%, #0270a8 100%);
      border-radius: 16px;
      padding: 28px 32px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 20px;
      overflow: hidden;
      position: relative;
    }
    .welcome-banner::before {
      content: '';
      position: absolute;
      top: -40px; right: -40px;
      width: 200px; height: 200px;
      background: rgba(255,255,255,0.1);
      border-radius: 50%;
    }
    .welcome-banner::after {
      content: '';
      position: absolute;
      bottom: -60px; right: 80px;
      width: 160px; height: 160px;
      background: rgba(255,255,255,0.07);
      border-radius: 50%;
    }
    .welcome-text { position: relative; z-index: 1; }
    .welcome-text h1 {
      font-size: 22px;
      font-weight: 800;
      color: #fff;
      margin: 0 0 6px;
    }
    .welcome-text p {
      font-size: 13px;
      color: rgba(255,255,255,0.7);
      margin: 0;
      max-width: 520px;
      line-height: 1.6;
    }
    .welcome-actions {
      display: flex;
      gap: 10px;
      flex-shrink: 0;
      position: relative;
      z-index: 1;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 10px 18px;
      border: none;
      border-radius: 10px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      transition: all .2s;
      white-space: nowrap;
    }
    .btn-white {
      background: #fff;
      color: #0270a8;
    }
    .btn-white:hover { background: #f0f9ff; transform: translateY(-1px); }
    .btn-outline-white {
      background: rgba(255,255,255,0.12);
      color: #fff;
      border: 1px solid rgba(255,255,255,0.25);
    }
    .btn-outline-white:hover { background: rgba(255,255,255,0.2); }

    /* ── Stats grid ── */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 16px;
    }
    .stat-card {
      background: #fff;
      border-radius: 14px;
      padding: 20px 22px;
      box-shadow: 0 1px 6px rgba(0,0,0,0.06);
      border-top: 3px solid transparent;
      transition: transform .2s, box-shadow .2s;
    }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.1); }
    .stat-card.blue   { border-top-color: #05aaf1; }
    .stat-card.green  { border-top-color: #10b981; }
    .stat-card.orange { border-top-color: #f59e0b; }
    .stat-card.teal   { border-top-color: #05aaf1; }
    .stat-card.red    { border-top-color: #ef4444; }
    .stat-icon {
      width: 40px; height: 40px;
      border-radius: 10px;
      display: flex; align-items: center; justify-content: center;
      font-size: 18px;
      margin-bottom: 14px;
    }
    .stat-card.blue   .stat-icon { background: rgba(5,170,241,0.12); }
    .stat-card.green  .stat-icon { background: #d1fae5; }
    .stat-card.orange .stat-icon { background: #fef3c7; }
    .stat-card.teal   .stat-icon { background: rgba(5,170,241,0.08); }
    .stat-card.red    .stat-icon { background: #fee2e2; }
    .stat-value {
      font-size: 32px;
      font-weight: 800;
      color: #1a2332;
      line-height: 1;
      margin-bottom: 4px;
    }
    .stat-label {
      font-size: 12px;
      font-weight: 600;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: .5px;
    }
    .stat-note {
      font-size: 11px;
      color: #94a3b8;
      margin-top: 6px;
      line-height: 1.4;
    }

    /* ── Panel ── */
    .panel {
      background: #fff;
      border-radius: 16px;
      box-shadow: 0 1px 6px rgba(0,0,0,0.06);
      overflow: hidden;
    }
    .panel-header {
      padding: 20px 24px;
      border-bottom: 1px solid #f1f5f9;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
    }
    .panel-header-left h3 {
      font-size: 15px;
      font-weight: 700;
      color: #1a2332;
      margin: 0 0 2px;
    }
    .panel-header-left p {
      font-size: 12px;
      color: #94a3b8;
      margin: 0;
    }
    .panel-header-right { display: flex; gap: 8px; }
    .btn-primary {
      background: #05aaf1;
      color: #fff;
    }
    .btn-primary:hover { background: #0489c7; }
    .btn-secondary {
      background: #f1f5f9;
      color: #475569;
    }
    .btn-secondary:hover { background: #e2e8f0; }

    /* ── Table ── */
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    thead tr { background: #f8fafc; }
    th {
      padding: 11px 16px;
      text-align: left;
      font-size: 11px;
      font-weight: 700;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: .6px;
      border-bottom: 1px solid #f1f5f9;
      white-space: nowrap;
    }
    td {
      padding: 13px 16px;
      font-size: 13px;
      color: #374151;
      border-bottom: 1px solid #f8fafc;
      vertical-align: middle;
    }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover { background: #fafbfc; }

    /* User avatar in table */
    .user-cell { display: flex; align-items: center; gap: 10px; }
    .user-avatar {
      width: 34px; height: 34px;
      border-radius: 50%;
      background: #05aaf1;
      display: flex; align-items: center; justify-content: center;
      color: #fff; font-size: 13px; font-weight: 700;
      flex-shrink: 0;
    }
    .user-name  { font-weight: 600; color: #1a2332; font-size: 13px; }
    .user-uname { font-size: 11px; color: #94a3b8; margin-top: 1px; }

    /* Badges */
    .badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      white-space: nowrap;
    }
    .badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; }
    .badge-staff       { background: #dbeafe; color: #1d4ed8; }
    .badge-staff::before { background: #3b82f6; }
    .badge-maintenance { background: #fef3c7; color: #92400e; }
    .badge-maintenance::before { background: #f59e0b; }
    .badge-active      { background: #d1fae5; color: #065f46; }
    .badge-active::before { background: #10b981; }
    .badge-inactive    { background: #fee2e2; color: #991b1b; }
    .badge-inactive::before { background: #ef4444; }

    /* ── Info cards row ── */
    .info-row {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 0;
      border-top: 1px solid #f1f5f9;
    }
    .info-card {
      padding: 18px 24px;
      border-right: 1px solid #f1f5f9;
      display: flex;
      align-items: flex-start;
      gap: 12px;
    }
    .info-card:last-child { border-right: none; }
    .info-card-icon {
      width: 36px; height: 36px;
      border-radius: 8px;
      background: rgba(5,170,241,0.1);
      display: flex; align-items: center; justify-content: center;
      font-size: 16px;
      flex-shrink: 0;
    }
    .info-card-title { font-size: 13px; font-weight: 600; color: #1a2332; margin-bottom: 2px; }
    .info-card-desc  { font-size: 12px; color: #94a3b8; line-height: 1.5; }

    /* ── Empty state ── */
    .empty-state {
      text-align: center;
      padding: 48px 24px;
      color: #94a3b8;
    }
    .empty-state .empty-icon { font-size: 40px; margin-bottom: 12px; }
    .empty-state p { font-size: 14px; }

    /* ── Responsive ── */
    @media (max-width: 1100px) {
      .stats-grid { grid-template-columns: repeat(3, 1fr); }
    }
    @media (max-width: 860px) {
      .page-wrap { margin-left: 0; }
      .main { padding: 20px 16px; }
      .stats-grid { grid-template-columns: repeat(2, 1fr); }
      .welcome-actions { display: none; }
      .info-row { grid-template-columns: 1fr; }
      .info-card { border-right: none; border-bottom: 1px solid #f1f5f9; }
    }
  </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="page-wrap">

  <!-- Top bar -->
  <div class="topbar">
    <div class="topbar-left">
      <h2>Admin Dashboard</h2>
      <p>IoT Water Tank Monitoring System — RP Musanze College</p>
    </div>
    <div class="topbar-right">
      <span class="topbar-date"><?= $today ?></span>
      <div class="topbar-avatar"><?= strtoupper(substr($adminName, 0, 1)) ?></div>
    </div>
  </div>

  <div class="main">

    <!-- Welcome banner -->
    <div class="welcome-banner">
      <div class="welcome-text">
        <h1>Welcome back, <?= htmlspecialchars(explode(' ', $adminName)[0]) ?>.</h1>
        <p>You have full control over user accounts in this system. Register new staff or maintenance users, manage existing accounts, and keep the system secure.</p>
      </div>
      <!--
      <div class="welcome-actions">
        <a href="register_user.php" class="btn btn-white">➕ Register User</a>
        <a href="users.php" class="btn btn-outline-white">👥 Manage Users</a>
      </div>
  -->
    </div>

    <!-- Stats grid -->
    <div class="stats-grid">
      <div class="stat-card blue">
        <div class="stat-icon">👤</div>
        <div class="stat-value"><?= $summary['total'] ?></div>
        <div class="stat-label">Total Users</div>
        <div class="stat-note">All registered accounts</div>
      </div>
      <div class="stat-card teal">
        <div class="stat-icon">🧑‍💼</div>
        <div class="stat-value"><?= $summary['staff'] ?></div>
        <div class="stat-label">Staff</div>
        <div class="stat-note">Access monitoring dashboard</div>
      </div>
      <div class="stat-card orange">
        <div class="stat-icon">🔧</div>
        <div class="stat-value"><?= $summary['maintenance'] ?></div>
        <div class="stat-label">Maintenance</div>
        <div class="stat-note">Receive leakage alerts</div>
      </div>
      <div class="stat-card green">
        <div class="stat-icon">✅</div>
        <div class="stat-value"><?= $summary['active'] ?></div>
        <div class="stat-label">Active</div>
        <div class="stat-note">Can currently sign in</div>
      </div>
      <div class="stat-card red">
        <div class="stat-icon">🚫</div>
        <div class="stat-value"><?= $summary['inactive'] ?></div>
        <div class="stat-label">Inactive</div>
        <div class="stat-note">Disabled accounts</div>
      </div>
    </div>

    <!-- Recent users panel -->
    <div class="panel">
      <div class="panel-header">
        <div class="panel-header-left">
          <h3>Recent User Accounts</h3>
          <p>Latest staff and maintenance accounts registered in the system</p>
        </div>
        <div class="panel-header-right">
          <a href="register_user.php" class="btn btn-primary">➕ Register New User</a>
          <a href="users.php" class="btn btn-secondary">View All</a>
        </div>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>User</th>
              <th>Email</th>
              <th>Role</th>
              <th>Status</th>
              <th>Registered</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($recentUsers)): ?>
              <tr>
                <td colspan="5">
                  <div class="empty-state">
                    <div class="empty-icon">👥</div>
                    <p>No user accounts found yet. Register your first user to get started.</p>
                  </div>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($recentUsers as $user): ?>
                <tr>
                  <td>
                    <div class="user-cell">
                      <div class="user-avatar"><?= strtoupper(substr($user['full_name'], 0, 1)) ?></div>
                      <div>
                        <div class="user-name"><?= htmlspecialchars($user['full_name']) ?></div>
                        <div class="user-uname">@<?= htmlspecialchars($user['username']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td style="color:#64748b;"><?= htmlspecialchars($user['email'] ?: '—') ?></td>
                  <td>
                    <span class="badge badge-<?= $user['role'] ?>">
                      <?= ucfirst($user['role']) ?>
                    </span>
                  </td>
                  <td>
                    <span class="badge <?= $user['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                      <?= $user['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                  </td>
                  <td style="color:#64748b;white-space:nowrap;"><?= date('d M Y', strtotime($user['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Info cards -->
      <div class="info-row">
        <div class="info-card">
          <div class="info-card-icon">🔒</div>
          <div>
            <div class="info-card-title">Admin access only</div>
            <div class="info-card-desc">Only you can register, edit or remove user accounts.</div>
          </div>
        </div>
        <div class="info-card">
          <div class="info-card-icon">🛡️</div>
          <div>
            <div class="info-card-title">System safety</div>
            <div class="info-card-desc">Tank and leakage monitoring are managed by staff and maintenance roles.</div>
          </div>
        </div>
        <div class="info-card">
          <div class="info-card-icon">📋</div>
          <div>
            <div class="info-card-title">User audit</div>
            <div class="info-card-desc">Review active accounts regularly and disable any unused ones.</div>
          </div>
        </div>
      </div>

    </div>

  </div>
</div>

</body>
</html>
