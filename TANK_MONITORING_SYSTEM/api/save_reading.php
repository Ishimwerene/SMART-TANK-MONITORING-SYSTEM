<?php
header('Content-Type: text/plain');
include '../db_config.php';

$fields = ['water_level_cm', 'water_level_percent', 'inlet_flow_lpm',
           'outlet_flow_lpm', 'sensor_1_flow_lpm', 'sensor_2_flow_lpm', 'pump_status'];

foreach ($fields as $f) {
    if (!isset($_POST[$f])) {
        http_response_code(400);
        echo "Missing: $f";
        exit;
    }
}

$wlcm   = (float)$_POST['water_level_cm'];
$wlpct  = (float)$_POST['water_level_percent'];
$inlet  = (float)$_POST['inlet_flow_lpm'];
$outlet = (float)$_POST['outlet_flow_lpm'];
$s1     = (float)$_POST['sensor_1_flow_lpm'];
$s2     = (float)$_POST['sensor_2_flow_lpm'];
$pump   = in_array($_POST['pump_status'], ['ON','OFF']) ? $_POST['pump_status'] : 'OFF';

// Save to sensor_readings
$stmt = $conn->prepare(
    "INSERT INTO sensor_readings
     (water_level_cm, water_level_percent, inlet_flow_lpm, outlet_flow_lpm,
      sensor_1_flow_lpm, sensor_2_flow_lpm, pump_status)
     VALUES (?,?,?,?,?,?,?)"
);
$stmt->bind_param("dddddds", $wlcm, $wlpct, $inlet, $outlet, $s1, $s2, $pump);
$stmt->execute();
$stmt->close();

// ── Sync pump_status table so dashboard always shows live state ──
$pumpNum = ($pump === 'ON') ? 1 : 0;
$conn->query("UPDATE pump_status SET state='$pump', numeric_state=$pumpNum, updated_at=NOW() WHERE id=1");

// ── Sync valve states from optional POST fields (sent by ESP32) ──
// hostel_valve maps to valve_kitchen_status, toilet_valve to valve_toilet_status
if (isset($_POST['hostel_valve'])) {
    $hv = in_array(strtoupper($_POST['hostel_valve']), ['OPEN','CLOSED']) ? strtoupper($_POST['hostel_valve']) : 'CLOSED';
    $hvNum = ($hv === 'OPEN') ? 1 : 0;
    $conn->query("UPDATE valve_kitchen_status SET state='$hv', numeric_state=$hvNum, updated_at=NOW() WHERE id=1");
}
if (isset($_POST['toilet_valve'])) {
    $tv = in_array(strtoupper($_POST['toilet_valve']), ['OPEN','CLOSED']) ? strtoupper($_POST['toilet_valve']) : 'CLOSED';
    $tvNum = ($tv === 'OPEN') ? 1 : 0;
    $conn->query("UPDATE valve_toilet_status SET state='$tv', numeric_state=$tvNum, updated_at=NOW() WHERE id=1");
}

// Also mirror into tankdata for backward compatibility (skip if table missing)
$stmt2 = $conn->prepare("INSERT INTO tankdata (distance, percentage) VALUES (?,?)");
if ($stmt2) {
    $distanceCm = 25.0 - $wlcm;
    $stmt2->bind_param("dd", $distanceCm, $wlpct);
    $stmt2->execute();
    $stmt2->close();
}

// ── Leakage detection ─────────────────────────────────────────────────────
// Method 1: ESP32 sends leak_status directly (requires reflashed firmware)
// Method 2: Efficiency ratio — same logic ESP32 uses internally (s2/s1 < 80%)
// Method 3: Flow diff fallback (outlet - s1 - s2 > 2 L/min)

$diff       = round($outlet - ($s1 + $s2), 2);
$leakStatus = isset($_POST['leak_status'])     ? trim($_POST['leak_status'])       : '';
$leakEff    = isset($_POST['leak_efficiency']) ? round((float)$_POST['leak_efficiency'], 1) : null;

// Calculate efficiency ratio from s1/s2 (same as ESP32 calculateLeakage())
$serverEff    = null;
$serverLeakBy = '';
if ($s1 > 0.3) {
    $serverEff = round(($s2 / $s1) * 100, 1);
    if ($serverEff < 80.0) {
        $serverLeakBy = "Sensor ratio: S1={$s1} S2={$s2} Eff={$serverEff}%";
    }
}

// Determine if leakage detected by any method
$leakDetected = false;
$leakSource   = '';

if (stripos($leakStatus, 'LEAK') !== false) {
    $leakDetected = true;
    $leakSource   = "ESP32: {$leakStatus}" . ($leakEff !== null ? " (Eff:{$leakEff}%)" : '');
} elseif ($serverLeakBy !== '') {
    $leakDetected = true;
    $leakSource   = $serverLeakBy;
} elseif ($diff > 2.0) {
    $leakDetected = true;
    $leakSource   = "Flow diff: {$diff} L/min";
}

if ($leakDetected) {
    $timestamp   = date('Y-m-d H:i:s');
    $diffRounded = $diff;
    $effDisplay  = ($leakEff !== null) ? $leakEff : $serverEff;
    $effStr      = ($effDisplay !== null) ? ", Efficiency: {$effDisplay}%" : '';
    $msg = "Kitchen Line Leakage! [{$leakSource}] Outlet: {$outlet} L/min, S1: {$s1} L/min, S2: {$s2} L/min, Diff: {$diffRounded} L/min{$effStr}";

    // Log to leakage_alerts table
    $la = $conn->prepare("INSERT INTO leakage_alerts (message) VALUES (?)");
    $la->bind_param("s", $msg);
    $la->execute();
    $la->close();

    // Send email immediately on every leakage detection
    try {
            include __DIR__ . '/../email_config.php';
            if (!empty($mail_enabled)) {

                $subject = ($mail_subject_prefix ?? '[Tank Alert] ') . '⚠️ Kitchen Line Leakage Detected — Immediate Action Required';

                // ── Professional HTML email body ─────────────────────
                $body = '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Leakage Alert</title>
</head>
<body style="margin:0;padding:0;background:#f0f4f8;font-family:\'Segoe UI\',Arial,sans-serif;">

  <!-- Wrapper -->
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f4f8;padding:30px 0;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">

        <!-- Header -->
        <tr>
          <td style="background:linear-gradient(135deg,#c62828,#e53935);border-radius:12px 12px 0 0;padding:32px 36px;text-align:center;">
            <div style="font-size:42px;margin-bottom:8px;">💧</div>
            <h1 style="margin:0;color:#fff;font-size:22px;font-weight:800;letter-spacing:0.5px;">
              KITCHEN LINE LEAKAGE ALERT
            </h1>
            <p style="margin:8px 0 0;color:rgba(255,255,255,0.85);font-size:13px;">
              IoT Water Tank Monitoring System — RP Musanze College
            </p>
          </td>
        </tr>

        <!-- Alert banner -->
        <tr>
          <td style="background:#b71c1c;padding:12px 36px;text-align:center;">
            <span style="color:#fff;font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:1px;">
              ⚠️ Immediate Maintenance Action Required
            </span>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="background:#ffffff;padding:32px 36px;">

            <p style="margin:0 0 20px;color:#333;font-size:15px;line-height:1.7;">
              Dear Maintenance Team,
            </p>
            <p style="margin:0 0 24px;color:#555;font-size:14px;line-height:1.7;">
              The IoT Water Tank Monitoring System has detected a <strong style="color:#c62828;">significant water leakage on the Kitchen Line</strong>
              (Hostel pipeline). The flow difference between the outlet sensor and the leakage sensors
              exceeds the safe threshold. Please inspect the kitchen/hostel pipeline immediately.
            </p>

            <!-- Recommended actions -->
            <div style="background:#fff8e1;border-left:4px solid #ffa000;border-radius:6px;padding:16px 20px;margin-bottom:24px;">
              <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#e65100;margin-bottom:10px;">
                Recommended Actions
              </div>
              <ul style="margin:0;padding-left:18px;color:#555;font-size:13px;line-height:1.9;">
                <li>Inspect all pipeline joints and connections immediately</li>
                <li>Check the hostel and toilet water lines for visible leaks</li>
                <li>Verify flow sensor readings on-site</li>
                <li>If leakage is confirmed, shut off the affected valve</li>
                <li>Log the incident and report to the system administrator</li>
              </ul>
            </div>

            <p style="margin:0;color:#777;font-size:13px;line-height:1.6;">
              This alert was automatically generated by the IoT Water Tank Monitoring System.
              Log in to the dashboard to view real-time sensor data and full leakage history.
            </p>

          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="background:#f8fafc;border-top:1px solid #e8edf2;border-radius:0 0 12px 12px;padding:20px 36px;">
            <table width="100%" cellpadding="0" cellspacing="0">
              <tr>
                <td style="font-size:12px;color:#aaa;">
                  <strong style="color:#555;">IoT Water Tank IMS</strong><br>
                  RP Musanze College — Department of ICT<br>
                  Northern Province, Rwanda
                </td>
                <td style="text-align:right;font-size:11px;color:#bbb;">
                  Alert sent:<br>' . $timestamp . '
                </td>
              </tr>
            </table>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>

</body>
</html>';

                // ── Collect maintenance recipients ────────────────────
                $recipients = [];
                $staffRes = $conn->query(
                    "SELECT email, full_name FROM users
                     WHERE role = 'maintenance'
                     AND COALESCE(is_active,1) = 1
                     AND email <> ''
                     ORDER BY full_name ASC"
                );
                if ($staffRes) {
                    while ($row = $staffRes->fetch_assoc()) {
                        $recipients[] = ['email' => $row['email'], 'name' => $row['full_name']];
                    }
                }
                // Fallback to config address if no maintenance users found
                if (empty($recipients) && !empty($mail_to)) {
                    $recipients[] = ['email' => $mail_to, 'name' => 'Maintenance Team'];
                }

                if (!empty($recipients)) {
                    if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
                        require __DIR__ . '/../vendor/autoload.php';
                        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                        $mail->isSMTP();
                        $mail->Host       = $mail_host;
                        $mail->SMTPAuth   = true;
                        $mail->Username   = $mail_username;
                        $mail->Password   = $mail_password;
                        $mail->SMTPSecure = $mail_secure ?? 'tls';
                        $mail->Port       = $mail_port   ?? 587;
                        $mail->setFrom($mail_from, $mail_from_name ?? 'Water Tank Alerts');
                        $mail->isHTML(true);
                        $mail->Subject = $subject;
                        $mail->Body    = $body;
                        $mail->AltBody = "LEAKAGE ALERT\n\nOutlet: {$outlet} L/min | Sensor1: {$s1} L/min | Sensor2: {$s2} L/min\nFlow Difference: {$diffRounded} L/min\nTank Level: {$wlpct}% | Pump: {$pump}\nTimestamp: {$timestamp}\n\nPlease inspect the pipeline immediately.";
                        foreach ($recipients as $r) {
                            $mail->addAddress($r['email'], $r['name']);
                        }
                        $mail->send();
                    } else {
                        // Fallback: PHP mail()
                        $headers  = "MIME-Version: 1.0\r\n";
                        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
                        $headers .= "From: " . ($mail_from_name ?? 'Water Tank Alerts') . " <" . ($mail_from ?? 'alerts@example.com') . ">\r\n";
                        foreach ($recipients as $r) {
                            @mail($r['email'], $subject, $body, $headers);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            // Swallow email errors — never break device data reporting
        }
}

echo "OK|leak_status=" . $leakStatus . "|diff=" . $diff . "|saved=" . ($leakDetected ? "YES" : "NO");
$conn->close();
?>
