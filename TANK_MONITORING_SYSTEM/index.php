<?php
session_start();
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

if (!empty($_SESSION['user_id'])) {
    // Redirect to correct dashboard based on role
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'maintenance') {
        header('Location: maintenance.php');
    } elseif (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: view_temp.php');
    }
    exit();
}

$error       = '';
$sel_role    = $_POST['role'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role     = trim($_POST['role']     ?? '');

    if ($username && $password && $role) {
        // Allow login with either username or email
        $stmt = $conn->prepare(
            "SELECT id, full_name, password, role FROM users
             WHERE (username = ? OR email = ?) AND role = ? AND is_active = 1 LIMIT 1"
        );
        $stmt->bind_param("sss", $username, $username, $role);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['username']  = $username;
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role']      = $user['role'];
                $stmt->close();
                $conn->close();
                // Redirect based on role
                if ($user['role'] === 'maintenance') {
                    header('Location: maintenance.php');
                } elseif ($user['role'] === 'admin') {
                    header('Location: admin_dashboard.php');
                } else {
                    header('Location: view_temp.php');
                }
                exit();
            }
        }
        $stmt->close();
        $error = 'Invalid credentials, role mismatch, or account is inactive.';
    } else {
        $error = 'Please fill in all fields and select your role.';
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>IoT Water Tank Monitoring System — RP Musanze College</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', Arial, sans-serif; background: #0b1120; color: #fff; }

    /* ── Top Navigation ── */
    .topnav {
      position: fixed; top: 0; left: 0; right: 0; z-index: 200;
      display: flex; justify-content: space-between; align-items: center;
      padding: 16px 40px;
      background: rgba(11,17,32,0.75);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(5,170,241,0.2);
    }
    .topnav .logo { display: flex; align-items: center; gap: 10px; }
    .topnav .logo .dot { width: 10px; height: 10px; background: #05aaf1; border-radius: 50%; animation: pulse 2s infinite; }
    .topnav .logo span { color: #fff; font-size: 15px; font-weight: 700; }
    .topnav .logo small { color: rgba(255,255,255,0.55); font-size: 11px; display: block; margin-top: 1px; }
    .btn-login-nav {
      padding: 9px 24px; background: #05aaf1; color: #fff;
      border: none; border-radius: 8px; font-size: 14px; font-weight: 600;
      cursor: pointer; transition: background .2s;
    }
    .btn-login-nav:hover { background: #0489c7; }

    /* ── Hero ── */
    .hero {
      min-height: 100vh;
      position: relative;
      display: flex; flex-direction: column; justify-content: center; align-items: center;
      text-align: center; padding: 120px 24px 80px;
      overflow: hidden;
      background-image: url('image/istockphoto-501485950-1024x1024.jpg');
      background-size: cover;
      background-position: center;
      background-repeat: no-repeat;
    }
    .hero::before {
      content: '';
      position: absolute; inset: 0;
      background: linear-gradient(to bottom, rgba(0,0,0,0.55) 0%, rgba(0,0,0,0.35) 55%, rgba(11,17,32,0.95) 100%);
      z-index: 0;
    }
    .hero-content { position: relative; z-index: 1; }
    .hero-badge {
      display: inline-block; background: rgba(5,170,241,0.2); border: 1px solid rgba(5,170,241,0.4);
      color: #05aaf1; font-size: 12px; font-weight: 700; text-transform: uppercase;
      letter-spacing: 1px; padding: 5px 16px; border-radius: 20px; margin-bottom: 22px;
    }
    .hero h1 { font-size: clamp(28px, 5vw, 52px); font-weight: 800; line-height: 1.15; margin-bottom: 18px; text-shadow: 0 2px 12px rgba(0,0,0,0.5); color: #fff; }
    .hero h1 span { color: #05aaf1; }
    .hero p { font-size: 16px; color: rgba(255,255,255,0.9); max-width: 600px; line-height: 1.7; margin-bottom: 36px; }
    .hero-btns { display: flex; gap: 14px; flex-wrap: wrap; justify-content: center; }
    .btn-hero-primary { padding: 13px 32px; background: #05aaf1; color: #fff; border: none; border-radius: 10px; font-size: 15px; font-weight: 600; cursor: pointer; transition: all .2s; box-shadow: 0 4px 20px rgba(5,170,241,0.4); }
    .btn-hero-primary:hover { background: #0489c7; transform: translateY(-1px); }
    .btn-hero-outline { padding: 13px 32px; background: transparent; color: #fff; border: 2px solid rgba(255,255,255,0.35); border-radius: 10px; font-size: 15px; font-weight: 600; cursor: pointer; transition: all .2s; }
    .btn-hero-outline:hover { border-color: #05aaf1; color: #05aaf1; }

    /* ── Footer ── */
    footer { background: #0d1526; border-top: 1px solid rgba(5,170,241,0.15); padding: 48px 40px 24px; }
    .footer-grid { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 40px; max-width: 1100px; margin: 0 auto 36px; }
    .footer-brand h3 { font-size: 16px; font-weight: 700; margin-bottom: 8px; color: #fff; }
    .footer-brand p { font-size: 13px; color: rgba(255,255,255,0.5); line-height: 1.7; max-width: 320px; }
    .footer-col h4 { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #05aaf1; margin-bottom: 14px; }
    .footer-col ul { list-style: none; }
    .footer-col ul li { font-size: 13px; color: rgba(255,255,255,0.5); margin-bottom: 8px; }
    .footer-col ul li a { color: rgba(255,255,255,0.5); text-decoration: none; transition: color .2s; }
    .footer-col ul li a:hover { color: #05aaf1; text-decoration: none; }
    .footer-bottom { max-width: 1100px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.08); }
    .footer-bottom p { font-size: 12px; color: rgba(255,255,255,0.3); }

    /* ── Modal overlay ── */
    .modal-overlay {
      display: none; position: fixed; inset: 0; z-index: 300;
      background: rgba(0,0,0,0.4); backdrop-filter: blur(4px);
      justify-content: center; align-items: center; padding: 20px;
    }
    .modal-overlay.open { display: flex; }

    /* ── Login box (inside modal) ── */
    .login-box {
      background: rgba(5, 170, 241, 0.12);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid rgba(5, 170, 241, 0.35);
      padding: 36px 32px;
      border-radius: 16px;
      box-shadow: 0 8px 32px rgba(5, 170, 241, 0.2), 0 2px 8px rgba(0,0,0,0.3);
      width: 100%; max-width: 380px; position: relative;
    }
    .login-box .close-btn {
      position: absolute; top: 14px; right: 16px;
      background: none; border: none; color: rgba(255,255,255,0.5);
      font-size: 20px; cursor: pointer; line-height: 1;
    }
    .login-box .close-btn:hover { color: #fff; }
    .login-box h2 { color: #fff; font-size: 20px; margin-bottom: 6px; text-align: center; }
    .login-box .login-sub { text-align: center; color: rgba(255,255,255,0.5); font-size: 12px; margin-bottom: 22px; }
    .role-tabs { display: flex; gap: 8px; margin-bottom: 20px; }
    .role-tab { flex: 1; padding: 9px 6px; border: 2px solid rgba(255,255,255,0.25); border-radius: 8px; background: rgba(255,255,255,0.08); color: rgba(255,255,255,0.65); font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; cursor: pointer; transition: all .2s; text-align: center; }
    .role-tab:hover { border-color: #05aaf1; color: #05aaf1; background: rgba(5,170,241,0.1); }
    .role-tab.active { border-color: #05aaf1; background: #05aaf1; color: #fff; box-shadow: 0 2px 10px rgba(5,170,241,0.4); }
    .field-label { display: block; color: rgba(255,255,255,0.6); font-size: 11px; text-transform: uppercase; letter-spacing: .6px; margin-bottom: 5px; margin-top: 14px; }
    input[type="text"], input[type="password"] { width: 100%; padding: 10px 12px; border-radius: 7px; border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.1); color: #fff; font-size: 14px; transition: border .2s, background .2s; }
    input::placeholder { color: rgba(255,255,255,0.35); }
    input:focus { outline: none; border-color: #05aaf1; background: rgba(5,170,241,0.12); box-shadow: 0 0 0 3px rgba(5,170,241,0.15); }
    .btn-login { width: 100%; padding: 12px; margin-top: 22px; background: #05aaf1; color: #fff; border: none; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; transition: background .2s; }
    .btn-login:hover { background: #0489c7; }
    .error-msg { background: rgba(220,53,69,0.2); border: 1px solid rgba(220,53,69,0.5); color: #ff8a80; padding: 9px 12px; border-radius: 7px; font-size: 13px; text-align: center; margin-bottom: 14px; }
    .selected-role-display { text-align: center; color: rgba(255,255,255,0.45); font-size: 12px; margin-top: 16px; }
    .selected-role-display span { color: #05aaf1; font-weight: 600; text-transform: capitalize; }

    @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:.4;} }
    @media (max-width: 700px) {
      .topnav { padding: 14px 20px; }
      .stats-strip { gap: 30px; }
      .footer-grid { grid-template-columns: 1fr; }
      .section { padding: 60px 20px; }
    }
  </style>
</head>
<body>

<!-- ── Top Navigation ── -->
<nav class="topnav">
  <div class="logo">
    <div class="dot"></div>
    <div>
      <span>IoT Water Tank IMS</span>
      <small>RP Musanze College</small>
    </div>
  </div>
  <button class="btn-login-nav" onclick="openLogin()">Sign In</button>
</nav>

<!-- ── Hero Section ── -->
<section class="hero">
  <div class="hero-content">
    <div class="hero-badge">🔵 Live Monitoring</div>
    <h1>Smart Water Tank<br><span>Monitoring System</span></h1>
    <p>An IoT-based solution for RP Musanze College that monitors tank levels, controls pumps and valves, detects leaks, and keeps water operations reliable.</p>
    <div class="hero-btns">
      <button class="btn-hero-primary" onclick="openLogin()">Access Dashboard</button>
      <a href="about.php"><button class="btn-hero-outline">Learn More ↓</button></a>
    </div>
  </div>
</section>

<!-- ── Footer ── -->
<footer>
  <div class="footer-grid">
    <div class="footer-brand">
      <h3>IoT Water Tank IMS</h3>
      <p>An IoT-based water tank monitoring and control system developed for RP Musanze College as a capstone project. Designed to reduce water wastage, prevent overflow, and detect leakage in real time.</p>
    </div>
    <div class="footer-col">
      <h4>About Us</h4>
      <ul>
        <li>RP Musanze College</li>
        <li>Department of ICT</li>
        <li>Capstone Project 2025/2026</li>
        <li><a href="about.php">System Overview</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Support</h4>
      <ul>
        <li><a href="mailto:ishimwerene77@gmail.com">ishimwerene77@gmail.com</a></li>
        <li>RP Musanze Campus</li>
        <li>Northern Province, Rwanda</li>
        <li><a href="#" onclick="openLogin();return false;">Staff Login →</a></li>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    <p>© 2025 IoT Water Tank Monitoring System — RP Musanze College. All rights reserved.</p>
    <p style="color:rgba(255,255,255,0.25);">Built with ESP32 · PHP · MySQL · Chart.js</p>
  </div>
</footer>

<!-- ── Login Modal ── -->
<div class="modal-overlay" id="loginModal">
  <div class="login-box">
    <button class="close-btn" onclick="closeLogin()">✕</button>
    <h2>Sign In</h2>
    <p class="login-sub">RP Musanze College — Staff Portal</p>

    <?php if ($error): ?>
      <div class="error-msg"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="loginForm">
      <input type="hidden" name="role" id="roleInput" value="<?= htmlspecialchars($sel_role) ?>">
      <div class="role-tabs">
        <div class="role-tab <?= $sel_role === 'admin'       ? 'active' : '' ?>" onclick="selectRole('admin',this)">Admin</div>
        <div class="role-tab <?= $sel_role === 'staff'       ? 'active' : '' ?>" onclick="selectRole('staff',this)">Staff</div>
        <div class="role-tab <?= $sel_role === 'maintenance' ? 'active' : '' ?>" onclick="selectRole('maintenance',this)">Maintenance</div>
      </div>
      <label class="field-label">Username or Email</label>
      <input type="text" name="username" placeholder="Enter username or email"
             value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
      <label class="field-label">Password</label>
      <input type="password" name="password" placeholder="Enter your password" required>
      <button type="submit" class="btn-login">Sign In</button>
      <div class="selected-role-display" id="roleDisplay">
        <?php if ($sel_role): ?>
          Signing in as <span><?= htmlspecialchars($sel_role) ?></span>
        <?php else: ?>
          Please select your role above
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<script>
function openLogin()  { document.getElementById('loginModal').classList.add('open'); }
function closeLogin() { document.getElementById('loginModal').classList.remove('open'); }

// Close on backdrop click
document.getElementById('loginModal').addEventListener('click', function(e) {
  if (e.target === this) closeLogin();
});

// Auto-open if there's a login error (form was submitted)
<?php if ($error): ?>
openLogin();
<?php endif; ?>

// Auto-open if role was pre-selected (page reload after submit)
<?php if ($sel_role): ?>
openLogin();
<?php endif; ?>

function selectRole(role, el) {
  document.getElementById('roleInput').value = role;
  document.querySelectorAll('.role-tab').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
  document.getElementById('roleDisplay').innerHTML = `Signing in as <span>${role}</span>`;
}

document.getElementById('loginForm').addEventListener('submit', function(e) {
  if (!document.getElementById('roleInput').value) {
    e.preventDefault();
    alert('Please select your role before signing in.');
  }
});
</script>
</body>
</html>
