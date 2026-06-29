<?php
include 'auth.php';
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: admin_dashboard.php');
    exit();
}

// Latest sensor reading
$latest = null;
$r = $conn->query("SELECT * FROM sensor_readings ORDER BY created_at DESC LIMIT 1");
if ($r && $r->num_rows > 0) $latest = $r->fetch_assoc();

// Water level history (last 20)
$waterLevels = []; $timestamps = [];
$hist = $conn->query("SELECT water_level_percent, created_at FROM sensor_readings ORDER BY created_at DESC LIMIT 20");
if ($hist && $hist->num_rows > 0) {
    while ($row = $hist->fetch_assoc()) { $waterLevels[] = $row['water_level_percent']; $timestamps[] = $row['created_at']; }
    $waterLevels = array_reverse($waterLevels); $timestamps = array_reverse($timestamps);
} else {
    $hist2 = $conn->query("SELECT percentage, created_at FROM tankdata ORDER BY created_at DESC LIMIT 20");
    if ($hist2 && $hist2->num_rows > 0) {
        while ($row = $hist2->fetch_assoc()) { $waterLevels[] = $row['percentage']; $timestamps[] = $row['created_at']; }
        $waterLevels = array_reverse($waterLevels); $timestamps = array_reverse($timestamps);
    }
}

// Flow history (last 20)
$inletArr = $outletArr = $s1Arr = $s2Arr = $flowLabels = [];
$fh = $conn->query("SELECT inlet_flow_lpm, outlet_flow_lpm, sensor_1_flow_lpm, sensor_2_flow_lpm, created_at FROM sensor_readings ORDER BY created_at DESC LIMIT 20");
if ($fh && $fh->num_rows > 0) {
    while ($fr = $fh->fetch_assoc()) {
        $inletArr[]  = round($fr['inlet_flow_lpm'], 2);
        $outletArr[] = round($fr['outlet_flow_lpm'], 2);
        $s1Arr[]     = round($fr['sensor_1_flow_lpm'], 2);
        $s2Arr[]     = round($fr['sensor_2_flow_lpm'], 2);
        $flowLabels[] = $fr['created_at'];
    }
    $inletArr = array_reverse($inletArr); $outletArr = array_reverse($outletArr);
    $s1Arr    = array_reverse($s1Arr);    $s2Arr     = array_reverse($s2Arr);
    $flowLabels = array_reverse($flowLabels);
}

// ── Default/demo data when DB is empty ───────────────────
if (empty($waterLevels)) {
    $now = time();
    for ($i = 19; $i >= 0; $i--) {
        $waterLevels[] = round(55 + sin($i * 0.4) * 18, 1);
        $timestamps[]  = date('Y-m-d H:i:s', $now - $i * 15);
    }
}
if (empty($flowLabels)) {
    $now = time();
    for ($i = 19; $i >= 0; $i--) {
        $inletArr[]   = round(12 + sin($i * 0.3) * 3, 2);
        $outletArr[]  = round(10 + cos($i * 0.3) * 2, 2);
        $s1Arr[]      = round(4.5 + sin($i * 0.5) * 1, 2);
        $s2Arr[]      = round(4.2 + cos($i * 0.5) * 1, 2);
        $flowLabels[] = date('Y-m-d H:i:s', $now - $i * 15);
    }
}

$latestLevel = count($waterLevels) > 0 ? end($waterLevels) : 65;
$inlet  = $latest ? (float)$latest['inlet_flow_lpm']    : end($inletArr);
$outlet = $latest ? (float)$latest['outlet_flow_lpm']   : end($outletArr);
$s1     = $latest ? (float)$latest['sensor_1_flow_lpm'] : end($s1Arr);
$s2     = $latest ? (float)$latest['sensor_2_flow_lpm'] : end($s2Arr);
$wlcm   = $latest ? (float)$latest['water_level_cm']    : round(50 * $latestLevel / 100, 1);
$diff   = round($outlet - ($s1 + $s2), 2);

// Pump status — read directly from latest sensor reading (ESP32 reports it every POST)
$pumpState = $latest ? $latest['pump_status'] : 'UNKNOWN';

// Valve states — ESP32 opens a valve when its ultrasonic detects water demand (distance <= 15 cm)
// We don't have a direct sensor value for each line in sensor_readings,
// so we read from the status tables (updated by control_valve.php) and fall back to UNKNOWN.
$toiletState  = 'UNKNOWN';
$kitchenState = 'UNKNOWN';
$r2 = $conn->query("SELECT state FROM valve_toilet_status  WHERE id = 1");
if ($r2 && $r2->num_rows > 0) $toiletState  = $r2->fetch_assoc()['state'];
$r3 = $conn->query("SELECT state FROM valve_kitchen_status WHERE id = 1");
if ($r3 && $r3->num_rows > 0) $kitchenState = $r3->fetch_assoc()['state'];

?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>Smart Water Monitoring — RP Musanze</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', sans-serif; background: #eef2f7; color: #333; display: flex; min-height: 100vh; }

    /* ── Left Sidebar ── */
    .sidebar {
      width: 210px; min-width: 210px; background: #05aaf1;
      display: flex; flex-direction: column;
      position: fixed; left: 0; top: 0; bottom: 0;
      box-shadow: 3px 0 12px rgba(0,0,0,0.12); z-index: 100;
    }
    .sidebar .brand { padding: 22px 18px 16px; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .sidebar .brand h3 { color: #fff; font-size: 14px; font-weight: 700; line-height: 1.4; }
    .sidebar .brand p  { color: rgba(255,255,255,0.65); font-size: 11px; margin-top: 3px; }
    .sidebar .user-info { padding: 14px 18px; border-bottom: 1px solid rgba(255,255,255,0.2); }
    .sidebar .user-info .uname { color: #fff; font-size: 13px; font-weight: 600; }
    .sidebar .user-info .urole { display: inline-block; margin-top: 4px; background: rgba(255,255,255,0.2); color: #fff; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; padding: 2px 8px; border-radius: 10px; }
    .sidebar nav { flex: 1; padding: 14px 0; background: transparent; box-shadow: none; }
    .sidebar nav a { display: flex; align-items: center; gap: 10px; color: rgba(255,255,255,0.85); padding: 12px 20px; text-decoration: none; font-size: 13px; font-weight: 500; transition: background .2s; }
    .sidebar nav a:hover, .sidebar nav a.active { background: rgba(255,255,255,0.18); color: #fff; }
    .sidebar .logout-section { padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.2); }
    .sidebar .logout-section a { display: flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.75); text-decoration: none; font-size: 13px; transition: color .2s; }
    .sidebar .logout-section a:hover { color: #fff; }

    /* ── Page wrapper ── */
    .page-wrap { margin-left: 210px; flex: 1; display: flex; flex-direction: column; min-height: 100vh; }

    /* ── Page header ── */
    .page-header {
      background: linear-gradient(135deg, #05aaf1 0%, #0270a8 100%);
      padding: 22px 32px;
      display: flex; align-items: center; justify-content: space-between;
      box-shadow: 0 3px 10px rgba(5,170,241,0.25);
      flex-wrap: wrap; gap: 12px;
    }
    .page-header-left h2 {
      color: #fff; font-size: 1.25rem; font-weight: 700; margin: 0;
      letter-spacing: .3px;
    }
    .page-header-left p {
      color: rgba(255,255,255,0.75); font-size: 12px; margin-top: 3px;
    }
    .page-header-right {
      display: flex; align-items: center; gap: 20px; flex-wrap: wrap;
    }
    .header-stat {
      text-align: center; background: rgba(255,255,255,0.15);
      border-radius: 8px; padding: 8px 16px; min-width: 80px;
    }
    .header-stat .hs-val { color: #fff; font-size: 20px; font-weight: 700; }
    .header-stat .hs-lbl { color: rgba(255,255,255,0.7); font-size: 10px; text-transform: uppercase; letter-spacing: .5px; margin-top: 2px; }

    /* ── Controls bar ── */
    .controls-bar { background: #fff; border-bottom: 1px solid #eee; padding: 16px 24px; }
    .controls-bar-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .7px; color: #aaa; margin-bottom: 12px; }
    .controls-row { display: flex; gap: 14px; flex-wrap: wrap; }
    .control-card {
      flex: 1; min-width: 160px; max-width: 220px;
      background: #f8fafc; border: 1px solid #e8edf2;
      border-radius: 10px; padding: 14px 16px;
      display: flex; flex-direction: column; gap: 6px;
    }
    .control-card-title { font-size: 13px; font-weight: 700; color: #333; }
    .control-card-desc  { font-size: 11px; color: #888; line-height: 1.4; }
    .control-card-foot  { display: flex; align-items: center; justify-content: space-between; margin-top: 4px; }
    .control-status { font-size: 11px; font-weight: 600; }
    .control-label { font-size: 10px; color: #999; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; }

    /* ── Alerts ── */
    #alertsPanel { padding: 10px 22px 0; }
    .alert-banner { display: flex; align-items: center; gap: 10px; padding: 10px 16px; border-radius: 8px; margin-bottom: 7px; font-size: 14px; font-weight: 500; }
    .alert-banner.danger  { background: #fdecea; border-left: 4px solid #e53935; color: #b71c1c; }
    .alert-banner.warning { background: #fff8e1; border-left: 4px solid #ffa000; color: #e65100; }

    /* ── Buttons ── */
    .btn { padding: 7px 14px; background: #05aaf1; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: 600; transition: background .2s; }
    .btn:hover { background: #0489c7; }
    .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
    .btn-danger  { background: #dc3545; } .btn-danger:hover  { background: #c82333; }
    .btn:disabled { opacity: .5; cursor: not-allowed; }

    /* ── Main content ── */
    .main { padding: 22px; display: flex; flex-direction: column; gap: 22px; flex: 1; }
    .section-title { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #05aaf1; margin-bottom: 14px; padding-bottom: 8px; border-bottom: 2px solid #e8f4fd; }
    .panel { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 3px 14px rgba(0,0,0,0.06); }
    .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }

    /* ── Tank visual ── */
    .tank-wrap { display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap; }
    .water-tank { width: 90px; height: 160px; flex-shrink: 0; border: 3px solid #05aaf1; border-radius: 6px; position: relative; overflow: hidden; background: #e6f4fa; }
    .water-fill { position: absolute; bottom: 0; width: 100%; background: linear-gradient(to top, #05aaf1, #4fc3f7); transition: height 1s ease-out; }
    .water-pct  { position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%); font-size: 18px; font-weight: bold; color: #333; z-index: 2; }
    .tank-info  { flex: 1; display: flex; flex-direction: column; gap: 10px; }
    .info-row   { display: flex; justify-content: space-between; align-items: center; padding: 8px 12px; background: #f4f8fb; border-radius: 8px; font-size: 13px; }
    .info-row .lbl { color: #777; }
    .info-row .val { font-weight: 700; color: #05aaf1; font-size: 15px; }
    #waterStatus { font-size: 13px; font-weight: 600; margin-top: 6px; text-align: center; }

    /* ── Flow cards ── */
    .flow-cards { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
    .flow-card  { border-radius: 10px; padding: 14px 16px; text-align: center; }
    .flow-card.inlet  { background: #e8f5e9; border-left: 4px solid #28a745; }
    .flow-card.outlet { background: #fce4ec; border-left: 4px solid #e91e63; }
    .flow-card .fval  { font-size: 26px; font-weight: 700; }
    .flow-card.inlet  .fval { color: #28a745; }
    .flow-card.outlet .fval { color: #e91e63; }
    .flow-card .flbl  { font-size: 11px; color: #888; margin-top: 3px; text-transform: uppercase; letter-spacing: .5px; }

    /* ── Leak cards ── */
    .leak-cards { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
    .leak-card  { border-radius: 10px; padding: 14px 16px; text-align: center; }
    .leak-card.s1 { background: #fff3e0; border-left: 4px solid #ffa000; }
    .leak-card.s2 { background: #f3e5f5; border-left: 4px solid #9c27b0; }
    .leak-card .fval { font-size: 26px; font-weight: 700; }
    .leak-card.s1 .fval { color: #ffa000; }
    .leak-card.s2 .fval { color: #9c27b0; }
    .leak-card .flbl { font-size: 11px; color: #888; margin-top: 3px; text-transform: uppercase; letter-spacing: .5px; }
    .diff-card { border-radius: 10px; padding: 14px 16px; text-align: center; margin-bottom: 16px; }
    .diff-card.normal  { background: #e8f5e9; border-left: 4px solid #28a745; }
    .diff-card.leaking { background: #fdecea; border-left: 4px solid #e53935; }
    .diff-card .fval   { font-size: 26px; font-weight: 700; }
    .diff-card.normal  .fval { color: #28a745; }
    .diff-card.leaking .fval { color: #e53935; }
    .diff-card .flbl { font-size: 11px; color: #888; margin-top: 3px; }

    .alert-low    { color: #e53935; font-weight: 600; }
    .alert-medium { color: #fb8c00; }
    .alert-good   { color: #43a047; }

    @media (max-width: 900px) {
      .sidebar { width: 60px; min-width: 60px; }
      .sidebar .brand p, .sidebar .user-info .uname, .sidebar .user-info .urole,
      .sidebar nav a span:last-child, .sidebar .logout-section a span:last-child { display: none; }
      .page-wrap { margin-left: 60px; }
      .row-2 { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<!-- ── Left Sidebar ── -->
<?php include 'sidebar.php'; ?>

<!-- ── Page content ── -->
<div class="page-wrap">

  <div class="page-header">
    <div class="page-header-left">
      <h2>IoT-Based Water Tank Monitoring System</h2>
      <p>RP Musanze College &nbsp;·&nbsp; Welcome, <?= htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']) ?>
        <span style="background:rgba(255,255,255,0.2);border-radius:10px;padding:1px 8px;font-size:10px;margin-left:6px;text-transform:uppercase;letter-spacing:.5px;">
          <?= $_SESSION['role'] ?>
        </span>
        &nbsp;·&nbsp; <?= date('l, d M Y') ?>
      </p>
    </div>
    <div class="page-header-right">
      <div class="header-stat">
        <div class="hs-val" id="hdrLevel"><?= number_format($latestLevel, 0) ?>%</div>
        <div class="hs-lbl">Tank Level</div>
      </div>
      <div class="header-stat">
        <div class="hs-val" id="hdrInlet"><?= number_format($inlet, 1) ?></div>
        <div class="hs-lbl">Inlet L/min</div>
      </div>
      <div class="header-stat">
        <div class="hs-val" id="hdrOutlet"><?= number_format($outlet, 1) ?></div>
        <div class="hs-lbl">Outlet L/min</div>
      </div>
      <div class="header-stat" id="hdrLeakCard" style="<?= $diff > 2 ? 'background:rgba(229,57,53,0.35)' : '' ?>">
        <div class="hs-val" id="hdrDiff"><?= $diff ?></div>
        <div class="hs-lbl"><?= $diff > 2 ? '⚠️ Leak Diff' : '✓ Flow Diff' ?></div>
      </div>
    </div>
  </div>

  <div class="controls-bar">
    <div class="controls-row">

      <div class="control-card">
        <div class="control-card-title">Pump</div>
        <div class="control-card-desc">
          <div class="control-status" id="cardPumpState"
               style="color:<?= $pumpState === 'ON' ? '#28a745' : ($pumpState === 'OFF' ? '#e53935' : '#888') ?>; font-weight:700;">
            <?= htmlspecialchars($pumpState) ?>
          </div>
          <div class="control-label">From latest sensor reading</div>
        </div>
      </div>

      <div class="control-card">
        <div class="control-card-title">Toilet Valve</div>
        <div class="control-card-desc">
          <div class="control-status" id="cardToiletState"
               style="color:<?= $toiletState === 'OPEN' ? '#28a745' : ($toiletState === 'CLOSED' ? '#e53935' : '#888') ?>; font-weight:700;">
            <?= htmlspecialchars($toiletState) ?>
          </div>
          <div class="control-label">Relay-controlled line</div>
        </div>
      </div>

      <div class="control-card">
        <div class="control-card-title">Kitchen Valve</div>
        <div class="control-card-desc">
          <div class="control-status" id="cardKitchenState"
               style="color:<?= $kitchenState === 'OPEN' ? '#28a745' : ($kitchenState === 'CLOSED' ? '#e53935' : '#888') ?>; font-weight:700;">
            <?= htmlspecialchars($kitchenState) ?>
          </div>
          <div class="control-label">Relay-controlled line</div>
        </div>
      </div>

    </div>
  </div>

  <!-- Alerts -->
  <div id="alertsPanel"></div>

<div class="main">

  <!-- ══════════════════════════════════════════════════
       SECTION 1 — TANK STATUS (full width)
  ══════════════════════════════════════════════════ -->
  <div class="row-2">

    <!-- LEFT: Tank visual + info -->
    <div class="panel">
      <div class="section-title">Tank Status</div>
      <div class="tank-wrap">
        <div>
          <div class="water-tank">
            <div class="water-fill" id="waterFill"></div>
            <div class="water-pct"  id="waterPct">--%</div>
          </div>
          <div id="waterStatus" style="margin-top:8px;"></div>
        </div>
        <div class="tank-info">
          <!--
          <div class="info-row">
            <span class="lbl">Water Height</span>
            <span class="val" id="statCm"><?= number_format($wlcm, 1) ?> cm</span>
          </div>
  -->
          <div class="info-row">
            <span class="lbl">Tank Level</span>
            <span class="val" id="statPct"><?= number_format($latestLevel, 1) ?>%</span>
          </div>
          <div class="info-row">
            <span class="lbl">Last Update</span>
            <span class="val" id="statTime" style="font-size:12px;"><?php echo htmlspecialchars($latest['created_at'] ?? date('H:i:s')); ?></span>
          </div>
          <button class="btn" style="margin-top:4px;width:100%;" onclick="exportToCSV()">Export CSV</button>
        </div>
      </div>
    </div>

    <!-- RIGHT: Water level chart -->
    <div class="panel">
      <div class="section-title">Water Level History</div>
      <div style="position:relative;height:240px;"><canvas id="waterChart"></canvas></div>
    </div>

  </div>

  <!-- ══════════════════════════════════════════════════
       SECTION 2 — WATER ENTRY & EXIT (full width)
  ══════════════════════════════════════════════════ -->
  <div class="panel">
    <div class="section-title">Water Entry &amp; Exit Monitoring</div>
    <div class="row-2" style="gap:22px;">

      <!-- Left: metric cards on top, chart below -->
      <div style="display:flex;flex-direction:column;gap:14px;">
        <div class="flow-cards">
          <div class="flow-card inlet">
            <div class="fval" id="statInlet"><?= number_format($inlet, 2) ?></div>
            <div class="flbl">Inlet Flow (L/min)</div>
          </div>
          <div class="flow-card outlet">
            <div class="fval" id="statOutlet"><?= number_format($outlet, 2) ?></div>
            <div class="flbl">Outlet Flow (L/min)</div>
          </div>
        </div>
        <div class="info-row">
          <span class="lbl">Net Flow (Inlet − Outlet)</span>
          <?php $net = round($inlet - $outlet, 2); ?>
          <span class="val" id="statNet" style="color:<?= $net >= 0 ? '#28a745' : '#e53935' ?>">
            <?= ($net >= 0 ? '+' : '') . $net ?> L/min
          </span>
        </div>
        <!-- Chart below the cards -->
        <div style="position:relative;height:240px;"><canvas id="inoutChart"></canvas></div>
      </div>

      <!-- Right: scrollable table only -->
      <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#888;margin-bottom:6px;">
          Recent Readings (newest first)
        </div>
        <div style="max-height:420px;overflow-y:auto;border:1px solid #eee;border-radius:8px;">
          <table style="width:100%;border-collapse:collapse;font-size:12px;">
            <thead>
              <tr style="position:sticky;top:0;background:#05aaf1;color:#fff;">
                <th style="padding:7px 10px;text-align:left;">Time</th>
                <th style="padding:7px 10px;text-align:right;">Lever</th>
                <th style="padding:7px 10px;text-align:right;">Inlet</th>
                <th style="padding:7px 10px;text-align:right;">Outlet</th>
                <th style="padding:7px 10px;text-align:right;">Net</th>
              </tr>
            </thead>
            <tbody id="flowTableBody">
              <tr><td colspan="4" style="text-align:center;padding:12px;color:#aaa;">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

  <!-- ══════════════════════════════════════════════════
       SECTION 3 — LEAKAGE MONITORING
  ══════════════════════════════════════════════════ -->
  <div class="row-2">

    <!-- LEFT: Sensor 1 on top, Sensor 2 below -->
    <div style="display:flex;flex-direction:column;gap:22px;">

      <!-- Leak Sensor 1 -->
      <div class="panel">
        <div class="section-title">Leakage Sensor 1 (GPIO 32)</div>
        <div class="leak-cards">
          <div class="leak-card s1">
            <div class="fval" id="statS1"><?= number_format($s1, 2) ?></div>
            <div class="flbl">Sensor 1 Flow (L/min)</div>
          </div>
        </div>
        <div style="position:relative;height:180px;"><canvas id="s1Chart"></canvas></div>
      </div>

      <!-- Leak Sensor 2 -->
      <div class="panel">
        <div class="section-title">Leakage Sensor 2 (GPIO 33)</div>
        <div class="leak-cards">
          <div class="leak-card s2">
            <div class="fval" id="statS2"><?= number_format($s2, 2) ?></div>
            <div class="flbl">Sensor 2 Flow (L/min)</div>
          </div>
        </div>
        <div style="position:relative;height:180px;"><canvas id="s2Chart"></canvas></div>
      </div>

    </div>

    <!-- RIGHT: Leakage readings table -->
    <div class="panel">
      <div class="section-title">Leakage Readings &amp; Status</div>

      <!-- Current status card -->
      <?php
        $leakPct   = ($s1 > 0) ? round(($s2 / $s1) * 100, 1) : 100;
        $leakState = ($s1 < 0.3) ? 'NO FLOW' : (($leakPct < 85) ? 'LEAKAGE' : (($leakPct < 95) ? 'SUSPECTED' : 'NORMAL'));
        $leakColor = ($leakState === 'LEAKAGE') ? '#e53935' : (($leakState === 'SUSPECTED') ? '#ffa000' : (($leakState === 'NO FLOW') ? '#888' : '#28a745'));
      ?>
      <div style="background:<?= $leakState === 'LEAKAGE' ? '#fdecea' : ($leakState === 'SUSPECTED' ? '#fff3e0' : '#e8f5e9') ?>;border-left:4px solid <?= $leakColor ?>;border-radius:8px;padding:14px 16px;margin-bottom:16px;">
        <div style="font-size:18px;font-weight:800;color:<?= $leakColor ?>;"><?= $leakState ?></div>
        <div style="font-size:12px;color:#666;margin-top:4px;">
          S1: <?= number_format($s1, 2) ?> L/min &nbsp;·&nbsp;
          S2: <?= number_format($s2, 2) ?> L/min &nbsp;·&nbsp;
          S2 received: <strong><?= $leakPct ?>%</strong> of S1
        </div>
      </div>

      <!-- Scrollable leakage history table -->
      <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#888;margin-bottom:6px;">
        Sensor Readings History (newest first)
      </div>
      <div style="max-height:420px;overflow-y:auto;border:1px solid #eee;border-radius:8px;">
        <table style="width:100%;border-collapse:collapse;font-size:12px;">
          <thead>
            <tr style="position:sticky;top:0;background:#e53935;color:#fff;">
              <th style="padding:7px 10px;text-align:left;">Time</th>
              <th style="padding:7px 10px;text-align:right;">Level</th>
              <th style="padding:7px 10px;text-align:right;">S1 (L/min)</th>
              <th style="padding:7px 10px;text-align:right;">S2 (L/min)</th>
              <th style="padding:7px 10px;text-align:right;">S2 %</th>
              <th style="padding:7px 10px;text-align:center;">Status</th>
            </tr>
          </thead>
          <tbody id="leakTableBody">
            <tr><td colspan="6" style="text-align:center;padding:12px;color:#aaa;">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>

  </div>

</div><!-- end .main -->

</div><!-- end .page-wrap -->

<script>
// ── Kill ALL Chart.js animation/transition completely ──────
Chart.defaults.animation = false;
Chart.defaults.animations.colors = false;
Chart.defaults.animations.x = false;
Chart.defaults.animations.y = false;
Chart.defaults.transitions.active.animation.duration = 0;
Chart.defaults.transitions.resize.animation.duration = 0;

// ── PHP data baked in — no fetch needed on load ────────────
const initWaterLevels = <?php echo json_encode($waterLevels); ?>;
const initTimestamps  = <?php echo json_encode($timestamps); ?>;
const initInlet       = <?php echo json_encode($inletArr); ?>;
const initOutlet      = <?php echo json_encode($outletArr); ?>;
const initS1          = <?php echo json_encode($s1Arr); ?>;
const initS2          = <?php echo json_encode($s2Arr); ?>;
const initFlowLabels  = <?php echo json_encode($flowLabels); ?>;
const initLevel       = <?php echo (float)$latestLevel; ?>;

function toTime(arr) { return arr.map(t => new Date(t).toLocaleTimeString()); }

const baseOpts = (yLabel, maxY) => ({
  responsive: true,
  maintainAspectRatio: false,
  animation: false,
  transitions: { active: { animation: { duration: 0 } } },
  plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } } },
  scales: {
    y: { beginAtZero: true, title: { display: true, text: yLabel }, ...(maxY ? { max: maxY } : {}) },
    x: { ticks: { maxRotation: 45, minRotation: 45, font: { size: 10 }, maxTicksLimit: 10 } }
  }
});

// ── Build charts with real data already inside — no update() on init ──
const wLabels = toTime(initTimestamps);
const fLabels = toTime(initFlowLabels);

const waterChart = new Chart(document.getElementById('waterChart'), {
  type: 'line',
  data: {
    labels: wLabels,
    datasets: [{ label: 'Water Level (%)', data: initWaterLevels,
      borderColor: '#05aaf1', backgroundColor: 'rgba(5,170,241,0.12)',
      borderWidth: 2, tension: 0.4, fill: true, pointRadius: 3 }]
  },
  options: baseOpts('Level (%)', 100)
});

const inoutChart = new Chart(document.getElementById('inoutChart'), {
  type: 'line',
  data: {
    labels: fLabels,
    datasets: [
      { label: 'Inlet',  data: initInlet,  borderColor: '#28a745', backgroundColor: 'rgba(40,167,69,0.08)',  borderWidth: 2, tension: 0.4, fill: true, pointRadius: 2 },
      { label: 'Outlet', data: initOutlet, borderColor: '#e91e63', backgroundColor: 'rgba(233,30,99,0.08)',  borderWidth: 2, tension: 0.4, fill: true, pointRadius: 2 }
    ]
  },
  options: baseOpts('L/min')
});

const s1Chart = new Chart(document.getElementById('s1Chart'), {
  type: 'line',
  data: {
    labels: fLabels,
    datasets: [{ label: 'Sensor 1 (L/min)', data: initS1,
      borderColor: '#ffa000', backgroundColor: 'rgba(255,160,0,0.1)',
      borderWidth: 2, tension: 0.4, fill: true, pointRadius: 2 }]
  },
  options: baseOpts('L/min')
});

const s2Chart = new Chart(document.getElementById('s2Chart'), {
  type: 'line',
  data: {
    labels: fLabels,
    datasets: [{ label: 'Sensor 2 (L/min)', data: initS2,
      borderColor: '#9c27b0', backgroundColor: 'rgba(156,39,176,0.1)',
      borderWidth: 2, tension: 0.4, fill: true, pointRadius: 2 }]
  },
  options: baseOpts('L/min')
});

// ── Tank visual (runs once on load, then on poll) ──────────
function updateTank(level) {
  document.getElementById('waterFill').style.height = `${level}%`;
  document.getElementById('waterPct').textContent   = `${level}%`;
  const fill = document.getElementById('waterFill');
  const ws   = document.getElementById('waterStatus');
  if (level < 20) {
    fill.style.background = 'linear-gradient(to top,#e53935,#ef5350)';
    ws.innerHTML = '<span class="alert-low">⚠️ LOW — Pump needed</span>';
  } else if (level < 60) {
    fill.style.background = 'linear-gradient(to top,#fb8c00,#ffb74d)';
    ws.innerHTML = '<span class="alert-medium">Medium Level</span>';
  } else {
    fill.style.background = 'linear-gradient(to top,#05aaf1,#4fc3f7)';
    ws.innerHTML = '<span class="alert-good">✓ Good Level</span>';
  }
}
updateTank(initLevel);

// ── Load tables from DB — fetch real data ─────────────────
function renderFlowRow(r) {
  const nc = r.net >= 0 ? '#28a745' : '#e53935';
  return `<tr style="border-bottom:1px solid #f0f0f0;">
    <td style="padding:6px 10px;color:#555;white-space:nowrap;">${r.time}</td>
    <td style="padding:6px 10px;text-align:right;color:#05aaf1;font-weight:600;">${r.level}%</td>
    <td style="padding:6px 10px;text-align:right;color:#28a745;font-weight:600;">${r.inlet.toFixed(2)}</td>
    <td style="padding:6px 10px;text-align:right;color:#e91e63;font-weight:600;">${r.outlet.toFixed(2)}</td>
    <td style="padding:6px 10px;text-align:right;color:${nc};font-weight:600;">${r.net >= 0 ? '+' : ''}${r.net.toFixed(2)}</td>
  </tr>`;
}

function renderLeakRow(r) {
  const sc = r.status === 'LEAKAGE' ? '#e53935' : (r.status === 'SUSPECTED' ? '#ffa000' : (r.status === 'NO FLOW' ? '#888' : '#28a745'));
  return `<tr style="border-bottom:1px solid #f0f0f0;">
    <td style="padding:6px 10px;color:#555;white-space:nowrap;">${r.time}</td>
    <td style="padding:6px 10px;text-align:right;color:#05aaf1;font-weight:600;">${r.level}%</td>
    <td style="padding:6px 10px;text-align:right;color:#ffa000;font-weight:600;">${r.s1.toFixed(2)}</td>
    <td style="padding:6px 10px;text-align:right;color:#9c27b0;font-weight:600;">${r.s2.toFixed(2)}</td>
    <td style="padding:6px 10px;text-align:right;font-weight:600;">${r.pct !== null ? r.pct + '%' : '—'}</td>
    <td style="padding:6px 10px;text-align:center;font-weight:700;color:${sc};">${r.status}</td>
  </tr>`;
}

function loadFlowTable() {
  fetch('get_flow_history.php')
    .then(r => r.json())
    .then(d => {
      const tbody = document.getElementById('flowTableBody');
      if (!tbody || !d.data || d.data.length === 0) return;
      tbody.innerHTML = d.data.map(renderFlowRow).join('');
    }).catch(() => {});
}

function loadLeakTable() {
  fetch('get_leak_history.php')
    .then(r => r.json())
    .then(d => {
      const tbody = document.getElementById('leakTableBody');
      if (!tbody || !d.data || d.data.length === 0) return;
      tbody.innerHTML = d.data.map(renderLeakRow).join('');
    }).catch(() => {});
}

// Load on page start
loadFlowTable();
loadLeakTable();

// Reload both tables every 10s (same as sensor send interval)
setInterval(loadFlowTable, 10000);
setInterval(loadLeakTable, 10000);
(function seedFlowTable() {
  const tbody = document.getElementById('flowTableBody');
  if (!initFlowLabels || initFlowLabels.length === 0) return;
  tbody.innerHTML = '';
  // Show last 10 readings, newest first
  const len = Math.min(initFlowLabels.length, 10);
  for (let i = initFlowLabels.length - 1; i >= initFlowLabels.length - len; i--) {
    const t   = new Date(initFlowLabels[i]).toLocaleTimeString();
    const inn = (initInlet[i]  || 0).toFixed(2);
    const out = (initOutlet[i] || 0).toFixed(2);
    const net = ((initInlet[i] || 0) - (initOutlet[i] || 0)).toFixed(2);
    const nc  = net >= 0 ? '#28a745' : '#e53935';
    tbody.insertAdjacentHTML('beforeend',
      `<tr><td style="padding:6px 10px;color:#555;">${t}</td>
       <td style="padding:6px 10px;text-align:right;color:#28a745;font-weight:600;">${inn}</td>
       <td style="padding:6px 10px;text-align:right;color:#e91e63;font-weight:600;">${out}</td>
       <td style="padding:6px 10px;text-align:right;color:${nc};font-weight:600;">${net >= 0 ? '+' : ''}${net}</td></tr>`
    );
  }
})();

// ── Live poll — silently updates charts in place ───────────
function pollLiveData() {
  fetch('get_live_data.php')
    .then(r => r.json())
    .then(d => {
      if (!d.water_levels || d.water_levels.length === 0) return;

      const wL = toTime(d.timestamps);
      const fL = toTime(d.flow_labels);

      waterChart.data.labels                  = wL;
      waterChart.data.datasets[0].data        = d.water_levels;
      inoutChart.data.labels                  = fL;
      inoutChart.data.datasets[0].data        = d.inlet;
      inoutChart.data.datasets[1].data        = d.outlet;
      s1Chart.data.labels                     = fL;
      s1Chart.data.datasets[0].data           = d.s1;
      s2Chart.data.labels                     = fL;
      s2Chart.data.datasets[0].data           = d.s2;

      // update('none') = redraw pixels only, zero animation
      waterChart.update('none');
      inoutChart.update('none');
      s1Chart.update('none');
      s2Chart.update('none');

      if (d.latest_level  !== null) updateTank(d.latest_level);
      if (d.latest_cm     !== null) document.getElementById('statCm').textContent     = d.latest_cm.toFixed(1) + ' cm';
      if (d.latest_level  !== null) document.getElementById('statPct').textContent    = d.latest_level.toFixed(1) + '%';
      if (d.pump_status)            { const el = document.getElementById('statPump'); if (el) el.textContent = d.pump_status; }
      if (d.updated_at)             document.getElementById('statTime').textContent   = d.updated_at;
      if (d.latest_inlet  !== null) document.getElementById('statInlet').textContent  = d.latest_inlet.toFixed(2);
      if (d.latest_outlet !== null) document.getElementById('statOutlet').textContent = d.latest_outlet.toFixed(2);
      if (d.latest_s1     !== null) document.getElementById('statS1').textContent     = d.latest_s1.toFixed(2);
      if (d.latest_s2     !== null) document.getElementById('statS2').textContent     = d.latest_s2.toFixed(2);

      // Update flow readings table — prepend newest row at top
      if (d.latest_inlet !== null && d.latest_outlet !== null && d.updated_at) {
        const tbody = document.getElementById('flowTableBody');
        const net   = (d.latest_inlet - d.latest_outlet).toFixed(2);
        const netColor = net >= 0 ? '#28a745' : '#e53935';
        const newRow = `<tr style="background:#f9fbff;">
          <td style="padding:6px 10px;color:#555;">${d.updated_at}</td>
          <td style="padding:6px 10px;text-align:right;color:#28a745;font-weight:600;">${d.latest_inlet.toFixed(2)}</td>
          <td style="padding:6px 10px;text-align:right;color:#e91e63;font-weight:600;">${d.latest_outlet.toFixed(2)}</td>
          <td style="padding:6px 10px;text-align:right;color:${netColor};font-weight:600;">${net >= 0 ? '+' : ''}${net}</td>
        </tr>`;
        // Remove placeholder if present
        if (tbody.querySelector('td[colspan]')) tbody.innerHTML = '';
        // Prepend new row at top
        tbody.insertAdjacentHTML('afterbegin', newRow);
        // Keep max 50 rows to avoid memory bloat
        while (tbody.rows.length > 50) tbody.deleteRow(tbody.rows.length - 1);
      }

      // Update header stats
      if (d.latest_level  !== null) document.getElementById('hdrLevel').textContent  = Math.round(d.latest_level) + '%';
      if (d.latest_inlet  !== null) document.getElementById('hdrInlet').textContent  = d.latest_inlet.toFixed(1);
      if (d.latest_outlet !== null) document.getElementById('hdrOutlet').textContent = d.latest_outlet.toFixed(1);

      if (d.latest_inlet !== null && d.latest_outlet !== null) {
        const net = (d.latest_inlet - d.latest_outlet).toFixed(2);
        const el  = document.getElementById('statNet');
        el.textContent = (net >= 0 ? '+' : '') + net + ' L/min';
        el.style.color = net >= 0 ? '#28a745' : '#e53935';
      }
      if (d.latest_s1 !== null && d.latest_s2 !== null && d.latest_outlet !== null) {
        const diff = (d.latest_outlet - d.latest_s1 - d.latest_s2).toFixed(2);
        const el   = document.getElementById('statDiff');
        if (el) {
          el.textContent = diff;
          el.closest('.diff-card').className = 'diff-card ' + (diff > 2 ? 'leaking' : 'normal');
        }
        // Update header diff
        const hdrDiff = document.getElementById('hdrDiff');
        const hdrCard = document.getElementById('hdrLeakCard');
        if (hdrDiff) hdrDiff.textContent = diff;
        if (hdrCard) hdrCard.style.background = diff > 2 ? 'rgba(229,57,53,0.35)' : 'rgba(255,255,255,0.15)';

        // ── Update controls-bar cards ──────────────────────
        // Pump card — live from sensor reading
        if (d.pump_status) {
          const pumpEl = document.getElementById('cardPumpState');
          if (pumpEl) {
            pumpEl.textContent  = d.pump_status;
            pumpEl.style.color  = d.pump_status === 'ON' ? '#28a745' : '#e53935';
          }
        }

        // Update leakage table — prepend newest row
        const s1v  = d.latest_s1;
        const s2v  = d.latest_s2;
        const pct  = s1v > 0.3 ? Math.min((s2v / s1v) * 100, 100).toFixed(1) : null;
        const st   = s1v < 0.3 ? 'NO FLOW' : (pct < 85 ? 'LEAKAGE' : (pct < 95 ? 'SUSPECTED' : 'NORMAL'));
        const sc   = st === 'LEAKAGE' ? '#e53935' : (st === 'SUSPECTED' ? '#ffa000' : (st === 'NO FLOW' ? '#888' : '#28a745'));

        // ── Save leakage to DB when detected ──────────────
        // Uses d.updated_at as a unique key so the same reading is never saved twice
        if (st === 'LEAKAGE' && d.updated_at) {
          if (window._lastSavedLeakTime !== d.updated_at) {
            window._lastSavedLeakTime = d.updated_at;
            const effPct = pct !== null ? pct + '%' : 'N/A';
            const leakMsg = `Kitchen Line Leakage! [Staff dashboard] `
              + `Outlet: ${d.latest_outlet.toFixed(2)} L/min, `
              + `S1: ${s1v.toFixed(2)} L/min, S2: ${s2v.toFixed(2)} L/min, `
              + `Efficiency: ${effPct}, Diff: ${diff} L/min`;
            const fd = new FormData();
            fd.append('message', leakMsg);
            fetch('api/log_leakage.php', { method: 'POST', body: fd })
              .catch(() => {}); // silent — never break the dashboard
          }
        } else if (st !== 'LEAKAGE') {
          // Reset guard when leakage clears so next detection saves again
          window._lastSavedLeakTime = null;
        }

        const tbody = document.getElementById('leakTableBody');
        if (tbody && d.updated_at) {
          if (tbody.querySelector('td[colspan]')) tbody.innerHTML = '';
          const wlv = d.latest_level !== null ? d.latest_level.toFixed(1) + '%' : '--';
          tbody.insertAdjacentHTML('afterbegin',
            `<tr style="border-bottom:1px solid #f0f0f0;background:#fff9f9;">
              <td style="padding:6px 10px;color:#555;white-space:nowrap;">${d.updated_at}</td>
              <td style="padding:6px 10px;text-align:right;color:#05aaf1;font-weight:600;">${wlv}</td>
              <td style="padding:6px 10px;text-align:right;color:#ffa000;font-weight:600;">${s1v.toFixed(2)}</td>
              <td style="padding:6px 10px;text-align:right;color:#9c27b0;font-weight:600;">${s2v.toFixed(2)}</td>
              <td style="padding:6px 10px;text-align:right;font-weight:600;">${pct !== null ? pct + '%' : '—'}</td>
              <td style="padding:6px 10px;text-align:center;font-weight:700;color:${sc};">${st}</td>
            </tr>`
          );
          while (tbody.rows.length > 50) tbody.deleteRow(tbody.rows.length - 1);
        }
      }
    })
    .catch(() => {});
}
setInterval(pollLiveData, 10000);

// ── Valve state poll — reads from get_commands.php ─────────
function pollValveStates() {
  fetch('api/get_commands.php')
    .then(r => r.json())
    .then(d => {
      const toiletEl  = document.getElementById('cardToiletState');
      const kitchenEl = document.getElementById('cardKitchenState');
      if (toiletEl && d.valve_toilet) {
        toiletEl.textContent = d.valve_toilet;
        toiletEl.style.color = d.valve_toilet === 'OPEN' ? '#28a745' : '#e53935';
      }
      if (kitchenEl && d.valve_kitchen) {
        kitchenEl.textContent = d.valve_kitchen;
        kitchenEl.style.color = d.valve_kitchen === 'OPEN' ? '#28a745' : '#e53935';
      }
    }).catch(() => {});
}
pollValveStates();
setInterval(pollValveStates, 10000);

// ── Alerts ─────────────────────────────────────────────────
function fetchAlerts() {
  fetch('get_alerts.php').then(r => r.json()).then(data => {
    const panel = document.getElementById('alertsPanel');
    panel.innerHTML = '';
    if (data.alerts && data.alerts.length > 0) {
      data.alerts.forEach(a => {
        const d = document.createElement('div');
        d.className = `alert-banner ${a.level}`;
        const icon = a.type === 'leakage' ? '💧' : (a.type === 'full' ? '🔵' : '🔴');
        d.innerHTML = `<span style="font-size:18px">${icon}</span><span>${a.message}</span>`;
        panel.appendChild(d);
      });
    }
  }).catch(() => {});
}
fetchAlerts();
setInterval(fetchAlerts, 10000);

// ── CSV Export ─────────────────────────────────────────────
function exportToCSV() {
  const labels = waterChart.data.labels;
  const wl     = waterChart.data.datasets[0].data;
  const inn    = inoutChart.data.datasets[0].data;
  const out    = inoutChart.data.datasets[1].data;
  const ss1    = s1Chart.data.datasets[0].data;
  const ss2    = s2Chart.data.datasets[0].data;
  let csv = 'Timestamp,Level(%),Inlet(L/min),Outlet(L/min),Sensor1(L/min),Sensor2(L/min)\n';
  for (let i = 0; i < labels.length; i++)
    csv += `"${labels[i]}","${wl[i]||''}","${inn[i]||''}","${out[i]||''}","${ss1[i]||''}","${ss2[i]||''}"\n`;
  const link = document.createElement('a');
  link.href = URL.createObjectURL(new Blob([csv], {type:'text/csv'}));
  link.download = `sensor_data_${new Date().toISOString().slice(0,10)}.csv`;
  link.click();
}

// ── Init device states ─────────────────────────────────────
</script>
</body>
</html>
<?php $conn->close(); ?>
