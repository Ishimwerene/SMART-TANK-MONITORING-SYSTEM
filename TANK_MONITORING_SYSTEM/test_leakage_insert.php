<?php
/**
 * test_leakage_insert.php
 * Two tests in one:
 * 1. Direct insert into leakage_alerts table
 * 2. Simulate ESP32 POST to api/save_reading.php with leakage values
 * DELETE this file after testing.
 */
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$result  = null;
$error   = null;
$rows    = [];
$dbInfo  = [];
$simResult = null;

// Collect DB diagnostics always
$ti = $conn->query("SHOW TABLE STATUS LIKE 'leakage_alerts'");
if ($ti) {
    $ts = $ti->fetch_assoc();
    $dbInfo['auto_increment'] = $ts['Auto_increment'] ?? '?';
    $dbInfo['engine']         = $ts['Engine'] ?? '?';
    $dbInfo['rows']           = $ts['Rows'] ?? '?';
}
$ci = $conn->query("SHOW COLUMNS FROM leakage_alerts");
$dbInfo['columns'] = [];
if ($ci) while ($col = $ci->fetch_assoc()) $dbInfo['columns'][] = $col;

// ── Test 1: Direct insert ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['message'])) {
    $msg  = strip_tags(trim($_POST['message']));
    $stmt = $conn->prepare("INSERT INTO leakage_alerts (message) VALUES (?)");
    if (!$stmt) {
        $error = 'prepare() failed: ' . $conn->error;
    } else {
        $stmt->bind_param("s", $msg);
        if ($stmt->execute()) {
            $result = [
                'id'          => $stmt->insert_id,
                'message'     => $msg,
                'detected_at' => date('Y-m-d H:i:s'),
                'resolved'    => 0,
            ];
        } else {
            $error = 'execute() failed: ' . $stmt->error . ' (errno ' . $stmt->errno . ')';
        }
        $stmt->close();
    }
}

// ── Test 2: Simulate ESP32 POST to save_reading.php ────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simulate_esp32'])) {
    // Build the same POST data the ESP32 sends when leakage is detected
    $postData = http_build_query([
        'water_level_cm'      => '12.50',
        'water_level_percent' => '50.00',
        'inlet_flow_lpm'      => '5.20',
        'outlet_flow_lpm'     => '5.10',
        'sensor_1_flow_lpm'   => '3.80',   // s1 > 0.3
        'sensor_2_flow_lpm'   => '0.90',   // s2/s1 = 23.7% < 80% → LEAKAGE
        'pump_status'         => 'OFF',
        'hostel_valve'        => 'OPEN',
        'toilet_valve'        => 'CLOSED',
        'leak_status'         => 'LEAK CONFIRMED',
        'leak_efficiency'     => '23.7',
    ]);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'http://localhost/' . basename(dirname(__DIR__)) . '/TANK_MONITORING_SYSTEM/api/save_reading.php');
    // Try relative path approach instead
    $url = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
         . rtrim(dirname($_SERVER['PHP_SELF']), '/') . '/api/save_reading.php';
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    $simResult = [
        'url'      => $url,
        'response' => $response ?: $curlErr,
        'code'     => $httpCode,
        'post'     => $postData,
    ];
}

// Fetch last 10 rows
$r = $conn->query("SELECT * FROM leakage_alerts ORDER BY detected_at DESC LIMIT 10");
if ($r) while ($row = $r->fetch_assoc()) $rows[] = $row;
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Test — Insert Leakage Alert</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', sans-serif; background: #f0f4f8; padding: 40px 20px; color: #333; }
    .wrap { max-width: 700px; margin: 0 auto; }
    h2 { font-size: 20px; margin-bottom: 6px; color: #c62828; }
    .sub { font-size: 13px; color: #888; margin-bottom: 28px; }
    .card { background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 3px 14px rgba(0,0,0,0.07); margin-bottom: 24px; }
    label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; color: #555; margin-bottom: 6px; }
    textarea { width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px; resize: vertical; min-height: 80px; }
    textarea:focus { outline: none; border-color: #e53935; box-shadow: 0 0 0 3px rgba(229,57,53,0.12); }
    .btn-row { display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap; }
    button { padding: 10px 22px; border: none; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; }
    .btn-insert { background: #e53935; color: #fff; }
    .btn-insert:hover { background: #b71c1c; }
    .btn-demo { background: #05aaf1; color: #fff; }
    .btn-demo:hover { background: #0270a8; }
    .success { background: #e8f5e9; border-left: 4px solid #28a745; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px; font-size: 13px; color: #1b5e20; }
    .success strong { display: block; font-size: 15px; margin-bottom: 6px; }
    .err { background: #fdecea; border-left: 4px solid #e53935; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px; font-size: 13px; color: #b71c1c; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th { background: #e53935; color: #fff; padding: 9px 12px; text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
    td { padding: 9px 12px; border-bottom: 1px solid #f0f0f0; }
    tr:last-child td { border-bottom: none; }
    .badge-open     { background: #fdecea; color: #c62828; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 700; }
    .badge-resolved { background: #e8f5e9; color: #2e7d32; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 700; }
    .note { font-size: 12px; color: #e65100; background: #fff8e1; border-radius: 6px; padding: 10px 14px; margin-top: 20px; }
  </style>
</head>
<body>
<div class="wrap">

  <h2>🧪 Test — Insert Leakage Alert</h2>
  <p class="sub">Manually insert a row into <code>leakage_alerts</code> table to verify the insert works correctly.</p>

  <!-- DB diagnostics -->
  <div class="card" style="background:#f8fafc;border:1px solid #e0e8f0;">
    <label style="margin-bottom:10px;">📊 Table Diagnostics</label>
    <div style="font-size:13px;color:#555;line-height:2;">
      Engine: <strong><?= $dbInfo['engine'] ?? '?' ?></strong> &nbsp;·&nbsp;
      Rows: <strong><?= $dbInfo['rows'] ?? '?' ?></strong> &nbsp;·&nbsp;
      Next Auto_increment: <strong><?= $dbInfo['auto_increment'] ?? '?' ?></strong>
    </div>
    <?php if (!empty($dbInfo['columns'])): ?>
    <div style="margin-top:10px;font-size:12px;color:#888;">
      Columns:
      <?php foreach ($dbInfo['columns'] as $col): ?>
        <code style="background:#eee;padding:1px 6px;border-radius:4px;margin-right:4px;">
          <?= $col['Field'] ?> (<?= $col['Type'] ?><?= $col['Null']==='NO'?' NOT NULL':'' ?><?= $col['Default']!==null?' DEFAULT '.$col['Default']:'' ?>)
        </code>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Result -->
  <?php if ($result): ?>
  <div class="success">
    <strong>✅ Inserted successfully!</strong>
    ID: <strong><?= $result['id'] ?></strong> &nbsp;·&nbsp;
    detected_at: <strong><?= $result['detected_at'] ?></strong> &nbsp;·&nbsp;
    resolved: <strong><?= $result['resolved'] ?></strong><br>
    Message: <?= htmlspecialchars($result['message']) ?>
  </div>
  <?php elseif ($error): ?>
  <div class="err">❌ DB Error: <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <!-- Insert form -->
  <div class="card">
    <label style="margin-bottom:8px;">Test 1 — Direct insert into leakage_alerts</label>
    <form method="POST">
      <textarea name="message" id="msgField" placeholder="e.g. Kitchen Line Leakage! Outlet: 3.5 L/min..."><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
      <div class="btn-row">
        <button type="submit" class="btn-insert">💾 Insert Directly</button>
        <button type="button" class="btn-demo" onclick="fillDemo()">📋 Fill Demo Message</button>
      </div>
    </form>
  </div>

  <!-- Simulate ESP32 -->
  <div class="card" style="border:2px solid #05aaf1;">
    <label style="margin-bottom:8px;color:#0270a8;">Test 2 — Simulate ESP32 POST to save_reading.php (with LEAK CONFIRMED)</label>
    <p style="font-size:12px;color:#666;margin-bottom:14px;line-height:1.6;">
      Sends a fake ESP32 reading with <code>leak_status=LEAK CONFIRMED</code>, <code>S1=3.80</code>, <code>S2=0.90</code> (efficiency 23.7% — below 80% threshold).
      This should trigger the leakage detection in save_reading.php and insert a new row.
    </p>
    <form method="POST">
      <input type="hidden" name="simulate_esp32" value="1">
      <button type="submit" class="btn-demo">🤖 Simulate ESP32 Leakage POST</button>
    </form>
  </div>

  <?php if ($simResult): ?>
  <div class="card" style="border-left:4px solid <?= str_contains($simResult['response'], 'saved=YES') ? '#28a745' : '#e53935' ?>;">
    <label style="margin-bottom:8px;">Simulation Result (HTTP <?= $simResult['code'] ?>)</label>
    <div style="font-size:13px;margin-bottom:8px;">
      URL: <code><?= htmlspecialchars($simResult['url']) ?></code>
    </div>
    <div style="background:#f4f4f4;padding:10px;border-radius:6px;font-size:13px;font-family:monospace;word-break:break-all;">
      <?= htmlspecialchars($simResult['response']) ?>
    </div>
    <div style="font-size:11px;color:#888;margin-top:8px;">
      POST data: <code><?= htmlspecialchars($simResult['post']) ?></code>
    </div>
  </div>
  <?php endif; ?>

  <!-- Last 10 rows -->
  <div class="card">
    <label style="margin-bottom:14px;">Last 10 rows in leakage_alerts table</label>
    <?php if (empty($rows)): ?>
      <p style="color:#aaa;font-size:13px;text-align:center;padding:20px;">No records found in leakage_alerts.</p>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Message</th>
          <th>Detected At</th>
          <th>Resolved</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
          <td><strong><?= $row['id'] ?></strong></td>
          <td style="max-width:320px;word-break:break-word;"><?= htmlspecialchars($row['message']) ?></td>
          <td style="white-space:nowrap;"><?= $row['detected_at'] ?></td>
          <td>
            <?php if ($row['resolved']): ?>
              <span class="badge-resolved">✓ Resolved</span>
            <?php else: ?>
              <span class="badge-open">⚠ Open</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <div class="note">
    ⚠️ <strong>Delete this file after testing.</strong>
    It has no authentication — anyone who knows the URL can insert records.
  </div>

</div>

<script>
function fillDemo() {
  const now = new Date().toLocaleString();
  document.getElementById('msgField').value =
    `Kitchen Line Leakage! [Staff dashboard] Outlet: 3.50 L/min, S1: 2.10 L/min, S2: 0.80 L/min, Efficiency: 38.1%, Diff: 0.60 L/min — ${now}`;
}
</script>
</body>
</html>
