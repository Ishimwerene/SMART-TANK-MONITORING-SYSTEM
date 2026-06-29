<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>About — IoT Water Tank Monitoring System</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', Arial, sans-serif; background: #0a0e1a; color: #fff; }

    /* ── Top Nav ── */
    .topnav { position: fixed; top: 0; left: 0; right: 0; z-index: 200; display: flex; justify-content: space-between; align-items: center; padding: 16px 40px; background: rgba(10,14,26,0.85); backdrop-filter: blur(10px); border-bottom: 1px solid rgba(5,170,241,0.2); }
    .topnav .logo { display: flex; align-items: center; gap: 10px; }
    .topnav .logo .dot { width: 10px; height: 10px; background: #05aaf1; border-radius: 50%; animation: pulse 2s infinite; }
    .topnav .logo span { color: #fff; font-size: 15px; font-weight: 700; }
    .topnav .logo small { color: rgba(255,255,255,0.5); font-size: 11px; display: block; margin-top: 1px; }
    .topnav-links { display: flex; align-items: center; gap: 6px; }
    .topnav-links a { color: rgba(255,255,255,0.7); text-decoration: none; padding: 8px 14px; font-size: 14px; border-radius: 6px; transition: color .2s; }
    .topnav-links a:hover, .topnav-links a.active { color: #05aaf1; }
    .btn-login-nav { padding: 9px 24px; background: #05aaf1; color: #fff; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: background .2s; text-decoration: none; }
    .btn-login-nav:hover { background: #0489c7; }

    /* ── Page hero ── */
    .page-hero { padding: 120px 40px 60px; text-align: center; background: linear-gradient(to bottom, rgba(5,170,241,0.08) 0%, transparent 100%); border-bottom: 1px solid rgba(5,170,241,0.1); }
    .page-hero .badge { display: inline-block; background: rgba(5,170,241,0.15); border: 1px solid rgba(5,170,241,0.3); color: #05aaf1; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; padding: 5px 16px; border-radius: 20px; margin-bottom: 18px; }
    .page-hero h1 { font-size: clamp(26px, 4vw, 44px); font-weight: 800; margin-bottom: 14px; }
    .page-hero h1 span { color: #05aaf1; }
    .page-hero p { font-size: 16px; color: rgba(255,255,255,0.65); max-width: 620px; margin: 0 auto; line-height: 1.7; }

    /* ── Sections ── */
    .section { padding: 72px 40px; max-width: 1100px; margin: 0 auto; }
    .section-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; color: #05aaf1; margin-bottom: 10px; }
    .section h2 { font-size: clamp(22px, 3vw, 34px); font-weight: 800; margin-bottom: 12px; }
    .section .sub { font-size: 15px; color: rgba(255,255,255,0.6); max-width: 640px; line-height: 1.7; margin-bottom: 48px; }

    /* ── Feature cards ── */
    .features-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; }
    .feature-card { background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 26px 22px; transition: border-color .2s, transform .2s; }
    .feature-card:hover { border-color: rgba(5,170,241,0.4); transform: translateY(-3px); }
    .feature-card .icon { font-size: 34px; margin-bottom: 14px; }
    .feature-card h3 { font-size: 16px; font-weight: 700; margin-bottom: 8px; }
    .feature-card p { font-size: 13px; color: rgba(255,255,255,0.55); line-height: 1.65; }

    /* ── Divider ── */
    .divider { border: none; border-top: 1px solid rgba(255,255,255,0.07); margin: 0 40px; }

    /* ── How it works ── */
    .steps-wrap { display: flex; align-items: flex-start; gap: 0; flex-wrap: wrap; justify-content: center; }
    .step { text-align: center; padding: 20px 16px; flex: 1; min-width: 160px; max-width: 220px; }
    .step .num { width: 48px; height: 48px; background: #05aaf1; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 800; margin: 0 auto 14px; box-shadow: 0 4px 16px rgba(5,170,241,0.35); }
    .step h3 { font-size: 15px; font-weight: 700; margin-bottom: 8px; }
    .step p { font-size: 13px; color: rgba(255,255,255,0.55); line-height: 1.6; }
    .step-arrow { display: flex; align-items: center; padding-top: 24px; color: rgba(5,170,241,0.4); font-size: 28px; }

    /* ── Footer ── */
    footer { background: rgba(0,0,0,0.4); border-top: 1px solid rgba(5,170,241,0.15); padding: 32px 40px; text-align: center; }
    footer p { font-size: 13px; color: rgba(255,255,255,0.35); }
    footer a { color: #05aaf1; text-decoration: none; }

    @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:.4;} }
    @media (max-width: 700px) {
      .topnav { padding: 14px 20px; }
      .topnav-links { display: none; }
      .section { padding: 50px 20px; }
      .step-arrow { display: none; }
    }
  </style>
</head>
<body>

<!-- Nav -->
<nav class="topnav">
  <div class="logo">
    <div class="dot"></div>
    <div><span>IoT Water Tank IMS</span><small>RP Musanze College</small></div>
  </div>
  <div class="topnav-links">
    <a href="index.php">Home</a>
    <a href="about.php" class="active">About</a>
  </div>
  <a href="index.php" class="btn-login-nav">Sign In</a>
</nav>

<!-- Page Hero -->
<div class="page-hero">
  <div class="badge">📘 System Documentation</div>
  <h1>About the <span>System</span></h1>
  <p>Everything you need to know about the IoT-Based Water Tank Monitoring System developed for RP Musanze College — why it was built, how it works, and what it does.</p>
</div>

<!-- Why Built -->
<div class="section">
  <div class="section-label">Background</div>
  <h2>Why This System Was Built</h2>
  <p class="sub">At RP Musanze College, water tanks were monitored manually — staff had to physically check levels, pumps sometimes ran too long causing overflow, and leakages went undetected for days. This system solves all of that.</p>

  <!-- Features -->
  <div class="section-label">Key Features</div>
  <h2 style="margin-bottom:12px;">What the System Does</h2>
  <p class="sub">Six core capabilities that make water management at RP Musanze College smart, automatic, and reliable.</p>

  <div class="features-grid">
    <div class="feature-card">
      <div class="icon">📡</div>
      <h3>Real-Time Monitoring</h3>
      <p>Ultrasonic sensor measures water level every 15 seconds and sends data to the dashboard automatically. No manual checking required.</p>
    </div>
    <div class="feature-card">
      <div class="icon">⚙️</div>
      <h3>Automatic Pump Control</h3>
      <p>Pump turns ON when tank drops below 25% and OFF when it reaches 90% — no manual intervention needed. Dashboard override available.</p>
    </div>
    <div class="feature-card">
      <div class="icon">💧</div>
      <h3>Leakage Detection</h3>
      <p>Two flow sensors compare water in vs water out. A difference above 2 L/min triggers an immediate alert logged to the maintenance dashboard.</p>
    </div>
    <div class="feature-card">
      <div class="icon">🚰</div>
      <h3>Water Distribution</h3>
      <p>Kitchen and toilet valves are monitored as part of the system so water flow can be tracked and managed safely.</p>
    </div>
    <div class="feature-card">
      <div class="icon">🔔</div>
      <h3>Instant Alerts</h3>
      <p>Dashboard alerts for tank full, tank low, and leakage events. Maintenance team sees a dedicated red alert banner with full details.</p>
    </div>
    <div class="feature-card">
      <div class="icon">👥</div>
      <h3>Role-Based Access</h3>
      <p>Admin manages users. Staff monitors the full dashboard. Maintenance focuses on leakage alerts only.</p>
    </div>
  </div>
</div>

<hr class="divider">

<!-- How It Works -->
<div id="how" class="section" style="text-align:center;">
  <div class="section-label">System Flow</div>
  <h2>How It Works</h2>
  <p class="sub" style="margin: 0 auto 48px;">The ESP32 microcontroller reads all sensors, sends data to the server, and listens for commands from the dashboard.</p>

  <div class="steps-wrap">
    <div class="step">
      <div class="num">1</div>
      <h3>Sensors Read</h3>
      <p>Ultrasonic + 4 flow sensors measure water level and flow rates every second on the ESP32.</p>
    </div>
    <div class="step-arrow">→</div>
    <div class="step">
      <div class="num">2</div>
      <h3>ESP32 Processes</h3>
      <p>ESP32 calculates percentages, detects leakage threshold, and controls pump/valve relays automatically.</p>
    </div>
    <div class="step-arrow">→</div>
    <div class="step">
      <div class="num">3</div>
      <h3>Data Sent</h3>
      <p>Every 15 seconds, all readings are posted to the PHP server over WiFi via HTTP POST.</p>
    </div>
    <div class="step-arrow">→</div>
    <div class="step">
      <div class="num">4</div>
      <h3>Dashboard Updates</h3>
      <p>Charts and alerts update live without page reload using AJAX polling.</p>
    </div>
  </div>
</div>

<hr class="divider">

<!-- Footer -->
<footer>
  <p>© 2025 IoT Water Tank Monitoring System — RP Musanze College &nbsp;·&nbsp; <a href="index.php">Home</a> &nbsp;·&nbsp; <a href="index.php" onclick="event.preventDefault();history.back();">Back</a></p>
</footer>

</body>
</html>
