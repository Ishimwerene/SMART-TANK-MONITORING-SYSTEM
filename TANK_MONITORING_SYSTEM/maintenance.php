<?php
include 'auth.php';
requireMaintenance();
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Fetch latest sensor reading
$latest = null;
$r = $conn->query("SELECT * FROM sensor_readings ORDER BY created_at DESC LIMIT 1");
if ($r && $r->num_rows > 0) $latest = $r->fetch_assoc();

$outlet = $latest ? (float)$latest['outlet_flow_lpm']   : 0;
$s1     = $latest ? (float)$latest['sensor_1_flow_lpm'] : 0;
$s2     = $latest ? (float)$latest['sensor_2_flow_lpm'] : 0;
$wlpct  = $latest ? (float)$latest['water_level_percent'] : 0;
$diff   = round($outlet - ($s1 + $s2), 2);

// Fetch unresolved leakage alerts (latest 20)
$alerts = [];
$ra = $conn->query("SELECT * FROM leakage_alerts WHERE resolved = 0 ORDER BY detected_at DESC LIMIT 20");
if ($ra) while ($row = $ra->fetch_assoc()) $alerts[] = $row;

// Fetch resolved alerts (latest 10)
$resolved = [];
$rr = $conn->query("SELECT * FROM leakage_alerts WHERE resolved = 1 ORDER BY detected_at DESC LIMIT 10");
if ($rr) while ($row = $rr->fetch_assoc()) $resolved[] = $row;

// Handle mark as resolved
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resolve_id'])) {
    $rid = (int)$_POST['resolve_id'];
    $conn->query("UPDATE leakage_alerts SET resolved = 1 WHERE id = $rid");
    header('Location: maintenance.php');
    exit();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $did = (int)$_POST['delete_id'];
    $conn->query("DELETE FROM leakage_alerts WHERE id = $did");
    header('Location: maintenance.php');
    exit();
}

// Sensor history for charts (last 20)
$s1Arr = $s2Arr = $outletArr = $flowLabels = [];
$fh = $conn->query("SELECT outlet_flow_lpm, sensor_1_flow_lpm, sensor_2_flow_lpm, created_at FROM sensor_readings ORDER BY created_at DESC LIMIT 20");
if ($fh && $fh->num_rows > 0) {
    while ($fr = $fh->fetch_assoc()) {
        $outletArr[] = round((float)$fr['outlet_flow_lpm'], 2);
        $s1Arr[]     = round((float)$fr['sensor_1_flow_lpm'], 2);
        $s2Arr[]     = round((float)$fr['sensor_2_flow_lpm'], 2);
        $flowLabels[] = $fr['created_at'];
    }
    $outletArr  = array_reverse($outletArr);
    $s1Arr      = array_reverse($s1Arr);
    $s2Arr      = array_reverse($s2Arr);
    $flowLabels = array_reverse($flowLabels);
}

// Demo data if empty
if (empty($flowLabels)) {
    $now = time();
    for ($i = 19; $i >= 0; $i--) {
        $outletArr[]  = round(10 + cos($i * 0.3) * 2, 2);
        $s1Arr[]      = round(4.5 + sin($i * 0.5) * 1, 2);
        $s2Arr[]      = round(4.2 + cos($i * 0.5) * 1, 2);
        $flowLabels[] = date('Y-m-d H:i:s', $now - $i * 15);
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>Maintenance Dashboard — RP Musanze</title>
  <meta http-equiv="refresh" content="30">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', sans-serif; background: #eef2f7; color: #333; display: flex; min-height: 100vh; }

    /* Sidebar — same blue as admin */
    .sidebar { width: 210px; min-width: 210px; background: #05aaf1; display: flex; flex-direction: column; position: fixed; left: 0; top: 0; bottom: 0; box-shadow: 3px 0 12px rgba(0,0,0,0.12); z-index: 100; }
    .sidebar .brand { padding: 22px 18px 16px; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .sidebar .brand h3 { color: #fff; font-size: 14px; font-weight: 700; line-height: 1.4; }
    .sidebar .brand p  { color: rgba(255,255,255,0.65); font-size: 11px; margin-top: 3px; }
    .sidebar .user-info { padding: 14px 18px; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .sidebar .user-info .uname { color: #fff; font-size: 13px; font-weight: 600; }
    .sidebar .user-info .urole { display: inline-block; margin-top: 4px; background: rgba(255,255,255,0.2); color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; padding: 2px 8px; border-radius: 10px; }
    .sidebar nav { flex: 1; padding: 14px 0; }
    .sidebar nav a { display: flex; align-items: center; gap: 10px; color: rgba(255,255,255,0.85); padding: 12px 20px; text-decoration: none; font-size: 13px; font-weight: 500; transition: background .2s; }
    .sidebar nav a:hover, .sidebar nav a.active { background: rgba(255,255,255,0.18); color: #fff; }
    .sidebar .logout-section { padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.2); }
    .sidebar .logout-section a { display: flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.75); text-decoration: none; font-size: 13px; }
    .sidebar .logout-section a:hover { color: #fff; }

    .page-wrap { margin-left: 210px; flex: 1; display: flex; flex-direction: column; }

    /* Header — keep red for maintenance identity */
    .page-header { background: linear-gradient(135deg, #05aaf1 0%, #0270a8 100%); padding: 22px 32px; box-shadow: 0 3px 10px rgba(5,170,241,0.25); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
    .page-header h2 { color: #fff; font-size: 1.2rem; font-weight: 700; }
    .page-header p  { color: rgba(255,255,255,0.75); font-size: 12px; margin-top: 3px; }
    .header-stat { text-align: center; background: rgba(255,255,255,0.15); border-radius: 8px; padding: 8px 16px; min-width: 80px; }
    .header-stat .hs-val { color: #fff; font-size: 20px; font-weight: 700; }
    .header-stat .hs-lbl { color: rgba(255,255,255,0.7); font-size: 10px; text-transform: uppercase; letter-spacing: .5px; margin-top: 2px; }

    /* Alert banner */
    .alert-top-banner { display: flex; align-items: flex-start; gap: 16px; background: #fdecea; border-left: 6px solid #e53935; border-radius: 0; padding: 16px 32px; box-shadow: 0 2px 8px rgba(229,57,53,0.15); }
    .alert-top-banner .atb-icon { font-size: 28px; flex-shrink: 0; }
    .alert-top-banner .atb-title { font-size: 15px; font-weight: 700; color: #b71c1c; margin-bottom: 4px; }
    .alert-top-banner .atb-desc  { font-size: 13px; color: #c62828; line-height: 1.5; }
    .alert-top-banner .atb-meta  { font-size: 11px; color: #e57373; margin-top: 6px; }
    .alert-top-ok { display: flex; align-items: center; gap: 12px; background: #e8f5e9; border-left: 6px solid #28a745; padding: 14px 32px; }
    .alert-top-ok .atb-icon { font-size: 24px; }
    .alert-top-ok .atb-title { font-size: 14px; font-weight: 700; color: #1b5e20; }
    .alert-top-ok .atb-desc  { font-size: 12px; color: #2e7d32; }

    .main { padding: 22px; display: flex; flex-direction: column; gap: 22px; }
    .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }
    .panel { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 3px 14px rgba(0,0,0,0.06); }
    .section-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #e53935; margin-bottom: 14px; padding-bottom: 8px; border-bottom: 2px solid #fdecea; }

    /* Stat cards */
    .stat-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
    .stat-card { border-radius: 10px; padding: 16px; text-align: center; }
    .stat-card.red    { background: #fdecea; border-left: 4px solid #e53935; }
    .stat-card.orange { background: #fff3e0; border-left: 4px solid #ffa000; }
    .stat-card.purple { background: #f3e5f5; border-left: 4px solid #9c27b0; }
    .stat-card.blue   { background: #e3f2fd; border-left: 4px solid #1565c0; }
    .stat-card .sv { font-size: 28px; font-weight: 700; }
    .stat-card.red    .sv { color: #e53935; }
    .stat-card.orange .sv { color: #ffa000; }
    .stat-card.purple .sv { color: #9c27b0; }
    .stat-card.blue   .sv { color: #1565c0; }
    .stat-card .sl { font-size: 11px; color: #888; margin-top: 4px; text-transform: uppercase; letter-spacing: .5px; }

    /* Alert list */
    .alert-item { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 12px 14px; border-radius: 8px; margin-bottom: 8px; border-left: 4px solid #e53935; background: #fdecea; }
    .alert-item.resolved { border-left-color: #28a745; background: #f1f8f1; opacity: .7; }
    .alert-msg { font-size: 13px; color: #333; flex: 1; }
    .alert-time { font-size: 11px; color: #888; white-space: nowrap; margin-top: 3px; }
    .btn-resolve { padding: 5px 12px; background: #28a745; color: #fff; border: none; border-radius: 5px; font-size: 11px; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .btn-resolve:hover { background: #218838; }
    .no-alerts { text-align: center; padding: 30px; color: #aaa; font-size: 14px; }

    @media (max-width: 900px) {
      .row-2 { grid-template-columns: 1fr; }
      .stat-row { grid-template-columns: 1fr 1fr; }
    }
  </style>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar">
  <div class="brand"><h3>IoT Water Tank</h3><p>RP Musanze College</p></div>
  <div class="user-info">
    <div class="uname"><?= htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']) ?></div>
    <span class="urole">Maintenance</span>
  </div>
  <nav>
    <a href="maintenance.php" class="active"><span>🔧</span> Dashboard</a>
    <a href="maintenance_alerts.php"><span>🚨</span> All Alerts</a>
  </nav>
  <div class="logout-section">
    <a href="logout.php"><span>🚪</span> Logout</a>
  </div>
</aside>

<div class="page-wrap">

  <!-- Header -->
  <div class="page-header">
    <div>
      <h2>🔧 Maintenance Dashboard</h2>
      <p>RP Musanze College &nbsp;·&nbsp; Welcome, <?= htmlspecialchars($_SESSION['full_name'] ?? '') ?> &nbsp;·&nbsp; <?= date('l, d M Y') ?></p>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;">
      <div class="header-stat">
        <div class="hs-val"><?= count($alerts) ?></div>
        <div class="hs-lbl">Active Alerts</div>
      </div>
      <div class="header-stat" style="<?= $diff > 2 ? 'background:rgba(229,57,53,0.4)' : '' ?>">
        <div class="hs-val"><?= $diff ?></div>
        <div class="hs-lbl"><?= $diff > 2 ? '⚠️ Leak Diff' : '✓ Flow Diff' ?></div>
      </div>
      <div class="header-stat">
        <div class="hs-val"><?= number_format($wlpct, 0) ?>%</div>
        <div class="hs-lbl">Tank Level</div>
      </div>
    </div>
  </div>

  <!-- Live leakage status — updates every 5 seconds via JS -->
  <div id="liveLeakBanner" style="padding:14px 32px;display:flex;align-items:center;gap:14px;font-size:14px;font-weight:600;border-bottom:1px solid #e0e0e0;background:#f8fafc;">
    <span style="font-size:20px;">🔄</span>
    <span style="color:#888;">Loading live sensor status...</span>
  </div>

  <!-- Alert banner -->
  <?php if (count($alerts) > 0): ?>
  <div class="alert-top-banner">
    <div class="atb-icon">🚨</div>
    <div>
      <div class="atb-title">⚠️ Leakage Alert — Immediate Action Required</div>
      <div class="atb-desc">
        There <?= count($alerts) === 1 ? 'is' : 'are' ?> <strong><?= count($alerts) ?> active leakage alert<?= count($alerts) > 1 ? 's' : '' ?></strong> detected in the water distribution system.
        The flow difference between the outlet and leak sensors is <strong><?= $diff ?> L/min</strong>
        (threshold: 2.0 L/min). Please inspect the pipeline between Sensor 1 (GPIO 32) and Sensor 2 (GPIO 33) immediately.
      </div>
      <div class="atb-meta">
        Latest alert: <?= !empty($alerts[0]) ? date('d M Y H:i:s', strtotime($alerts[0]['detected_at'])) : '—' ?>
        &nbsp;·&nbsp; Sensor 1: <?= number_format($s1, 2) ?> L/min
        &nbsp;·&nbsp; Sensor 2: <?= number_format($s2, 2) ?> L/min
        &nbsp;·&nbsp; Outlet: <?= number_format($outlet, 2) ?> L/min
      </div>
    </div>
  </div>
  <?php else: ?>
  <div class="alert-top-ok">
    <div class="atb-icon">✅</div>
    <div>
      <div class="atb-title">System Normal — No Active Leakage Alerts</div>
      <div class="atb-desc">All flow sensors are within normal range. Flow difference: <?= $diff ?> L/min (threshold: 2.0 L/min).</div>
    </div>
  </div>
  <?php endif; ?>

  <div class="main">

    <!-- Stat cards -->
    <div class="stat-row">
      <div class="stat-card red">
        <div class="sv"><?= count($alerts) ?></div>
        <div class="sl">Active Leakage Alerts</div>
      </div>
      <div class="stat-card orange">
        <div class="sv"><?= number_format($s1, 2) ?></div>
        <div class="sl">Sensor 1 (L/min)</div>
      </div>
      <div class="stat-card purple">
        <div class="sv"><?= number_format($s2, 2) ?></div>
        <div class="sl">Sensor 2 (L/min)</div>
      </div>
      <div class="stat-card blue">
        <div class="sv" style="<?= $diff > 2 ? 'color:#e53935' : '' ?>"><?= $diff ?></div>
        <div class="sl">Flow Difference (L/min)</div>
      </div>
    </div>

    <!-- Charts row -->
    <div class="row-2">
      <div class="panel">
        <div class="section-title">Leakage Sensor 1 — Flow Trend</div>
        <div style="position:relative;height:220px;">
          <canvas id="s1Chart"></canvas>
        </div>
      </div>
      <div class="panel">
        <div class="section-title">Leakage Sensor 2 — Flow Trend</div>
        <div style="position:relative;height:220px;">
          <canvas id="s2Chart"></canvas>
        </div>
      </div>
    </div>

    <!-- Active alerts -->
    <div class="row-2">
      <div class="panel">
        <div class="section-title">🚨 Active Leakage Alerts (<?= count($alerts) ?>)</div>
        <?php if (empty($alerts)): ?>
          <div class="no-alerts">✅ No active leakage alerts — system is normal.</div>
        <?php else: ?>
          <?php foreach ($alerts as $a): ?>
          <div class="alert-item">
            <div>
              <div class="alert-msg">💧 <?= htmlspecialchars($a['message']) ?></div>
              <div class="alert-time">📍 Kitchen Line &nbsp;·&nbsp; <?= date('d M Y H:i', strtotime($a['detected_at'])) ?></div>
            </div>
            <div style="display:flex;gap:6px;flex-shrink:0;">
              <form method="POST">
                <input type="hidden" name="resolve_id" value="<?= $a['id'] ?>">
                <button type="submit" class="btn-resolve">✓ Resolve</button>
              </form>
              <form method="POST" onsubmit="return confirm('Delete this alert?')">
                <input type="hidden" name="delete_id" value="<?= $a['id'] ?>">
                <button type="submit" style="padding:5px 10px;background:#e53935;color:#fff;border:none;border-radius:5px;font-size:11px;font-weight:600;cursor:pointer;">🗑</button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <!-- Resolved alerts -->
      <div class="panel">
        <div class="section-title">✅ Recently Resolved (<?= count($resolved) ?>)</div>
        <?php if (empty($resolved)): ?>
          <div class="no-alerts">No resolved alerts yet.</div>
        <?php else: ?>
          <?php foreach ($resolved as $a): ?>
          <div class="alert-item resolved">
            <div>
              <div class="alert-msg"><?= htmlspecialchars($a['message']) ?></div>
              <div class="alert-time"><?= date('d M Y H:i', strtotime($a['detected_at'])) ?></div>
            </div>
            <span style="font-size:11px;color:#28a745;font-weight:700;">RESOLVED</span>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

  </div>
</div>

<script>
Chart.defaults.animation = false;
Chart.defaults.animations.colors = false;
Chart.defaults.animations.x = false;
Chart.defaults.animations.y = false;

const flowLabels = <?php echo json_encode($flowLabels); ?>.map(t => new Date(t).toLocaleTimeString());
const s1Data     = <?php echo json_encode($s1Arr); ?>;
const s2Data     = <?php echo json_encode($s2Arr); ?>;
const outletData = <?php echo json_encode($outletArr); ?>;

const baseOpts = (yLabel) => ({
  responsive: true, maintainAspectRatio: false,
  animation: false,
  plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } } },
  scales: {
    y: { beginAtZero: true, title: { display: true, text: yLabel } },
    x: { ticks: { maxRotation: 45, minRotation: 45, font: { size: 10 }, maxTicksLimit: 10 } }
  }
});

new Chart(document.getElementById('s1Chart'), {
  type: 'line',
  data: { labels: flowLabels, datasets: [{
    label: 'Sensor 1 (L/min)', data: s1Data,
    borderColor: '#ffa000', backgroundColor: 'rgba(255,160,0,0.1)',
    borderWidth: 2, tension: 0.4, fill: true, pointRadius: 2
  }]},
  options: baseOpts('L/min')
});

new Chart(document.getElementById('s2Chart'), {
  type: 'line',
  data: { labels: flowLabels, datasets: [{
    label: 'Sensor 2 (L/min)', data: s2Data,
    borderColor: '#9c27b0', backgroundColor: 'rgba(156,39,176,0.1)',
    borderWidth: 2, tension: 0.4, fill: true, pointRadius: 2
  }]},
  options: baseOpts('L/min')
});

// ── Live leakage status poll — every 5 seconds ─────────────
function pollLeakStatus() {
  fetch('api/get_sensor_reading.php')
    .then(r => r.json())
    .then(d => {
      const banner = document.getElementById('liveLeakBanner');
      if (!banner) return;

      if (!d.success) {
        banner.style.background = '#f8fafc';
        banner.innerHTML = '<span style="font-size:20px;">📡</span><span style="color:#aaa;">No sensor data available yet.</span>';
        return;
      }

      const outlet = parseFloat(d.outlet_flow_lpm) || 0;
      const s1     = parseFloat(d.sensor_1_flow_lpm) || 0;
      const s2     = parseFloat(d.sensor_2_flow_lpm) || 0;
      const diff   = (outlet - s1 - s2).toFixed(2);
      const level  = parseFloat(d.water_level_percent).toFixed(1);
      const pump   = d.pump_status || 'OFF';
      const ts     = d.created_at || '';

      // Update header stats live
      const hdrDiff = document.getElementById('hdrDiffVal');
      if (hdrDiff) hdrDiff.textContent = diff;

      if (diff > 2) {
        // LEAKAGE DETECTED
        banner.style.background = '#fdecea';
        banner.style.borderLeft = '6px solid #e53935';
        banner.style.borderBottom = 'none';
        banner.innerHTML = `
          <span style="font-size:26px;flex-shrink:0;">🚨</span>
          <div style="flex:1;">
            <div style="font-size:15px;font-weight:800;color:#b71c1c;margin-bottom:4px;">
              ⚠️ LEAKAGE DETECTED RIGHT NOW
            </div>
            <div style="font-size:13px;color:#c62828;line-height:1.6;">
              Flow difference is <strong>${diff} L/min</strong> — exceeds the 2.0 L/min threshold.
              &nbsp;·&nbsp; Outlet: <strong>${outlet.toFixed(2)} L/min</strong>
              &nbsp;·&nbsp; Sensor 1: <strong>${s1.toFixed(2)} L/min</strong>
              &nbsp;·&nbsp; Sensor 2: <strong>${s2.toFixed(2)} L/min</strong>
            </div>
            <div style="font-size:11px;color:#e57373;margin-top:5px;">
              Tank: ${level}% &nbsp;·&nbsp; Pump: ${pump} &nbsp;·&nbsp; Last reading: ${ts}
            </div>
          </div>
          <div style="background:#e53935;color:#fff;border-radius:8px;padding:8px 16px;font-size:12px;font-weight:700;white-space:nowrap;flex-shrink:0;">
            LIVE 🔴
          </div>`;
      } else {
        // NORMAL
        banner.style.background = '#e8f5e9';
        banner.style.borderLeft = '6px solid #28a745';
        banner.style.borderBottom = 'none';
        banner.innerHTML = `
          <span style="font-size:22px;flex-shrink:0;">✅</span>
          <div style="flex:1;">
            <div style="font-size:14px;font-weight:700;color:#1b5e20;margin-bottom:2px;">
              Live Status: NORMAL — No Leakage Detected
            </div>
            <div style="font-size:12px;color:#2e7d32;">
              Flow difference: <strong>${diff} L/min</strong> (safe, below 2.0 L/min)
              &nbsp;·&nbsp; Outlet: ${outlet.toFixed(2)} L/min
              &nbsp;·&nbsp; S1: ${s1.toFixed(2)} L/min
              &nbsp;·&nbsp; S2: ${s2.toFixed(2)} L/min
              &nbsp;·&nbsp; Tank: ${level}%
            </div>
          </div>
          <div style="background:#28a745;color:#fff;border-radius:8px;padding:8px 16px;font-size:12px;font-weight:700;white-space:nowrap;flex-shrink:0;">
            LIVE 🟢
          </div>`;
      }
    })
    .catch(() => {
      const banner = document.getElementById('liveLeakBanner');
      if (banner) {
        banner.style.background = '#fff8e1';
        banner.style.borderLeft = '6px solid #ffa000';
        banner.innerHTML = '<span style="font-size:20px;">⚠️</span><span style="color:#e65100;font-size:13px;">Could not reach sensor API — check server connection.</span>';
      }
    });
}

pollLeakStatus();
setInterval(pollLeakStatus, 5000);
</script>
</body>
</html>
