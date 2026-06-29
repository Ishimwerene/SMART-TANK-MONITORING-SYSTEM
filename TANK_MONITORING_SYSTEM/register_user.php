<?php
include 'auth.php';
requireAdmin();
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // ── Create user ──────────────────────────────────────────
    if ($_POST['action'] === 'create') {
        $full_name = trim($_POST['full_name']);
        $username  = trim($_POST['username']);
        $email     = trim($_POST['email']);
        $phone     = trim($_POST['phone'] ?? '');
        $password  = trim($_POST['password']);
        $role      = in_array($_POST['role'], ['staff','maintenance']) ? $_POST['role'] : 'staff';

        if ($full_name && $username && $email && $password) {
            $check = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $check->bind_param("ss", $username, $email);
            $check->execute(); $check->store_result();
            if ($check->num_rows > 0) {
                $error = "Username or email already exists.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (full_name, username, email, phone, password, role) VALUES (?,?,?,?,?,?)");
                $stmt->bind_param("ssssss", $full_name, $username, $email, $phone, $hash, $role);
                $stmt->execute() ? $success = "User '$username' created successfully." : $error = $stmt->error;
                $stmt->close();
            }
            $check->close();
        } else { $error = "Full name, username, email and password are required."; }
    }

    // ── Admin: edit own profile ──────────────────────────────
    if ($_POST['action'] === 'edit_profile') {
        $full_name = trim($_POST['full_name']);
        $email     = trim($_POST['email']);
        $phone     = trim($_POST['phone'] ?? '');
        $uid       = (int)$_SESSION['user_id'];

        $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check->bind_param("si", $email, $uid);
        $check->execute(); $check->store_result();
        if ($check->num_rows > 0) {
            $error = "Email already used by another account.";
        } else {
            $stmt = $conn->prepare("UPDATE users SET full_name=?, email=?, phone=? WHERE id=?");
            $stmt->bind_param("sssi", $full_name, $email, $phone, $uid);
            if ($stmt->execute()) { $_SESSION['full_name'] = $full_name; $success = "Profile updated."; }
            else { $error = $stmt->error; }
            $stmt->close();
        }
        $check->close();
    }

    // ── Admin: change own password ───────────────────────────
    if ($_POST['action'] === 'change_password') {
        $uid     = (int)$_SESSION['user_id'];
        $current = trim($_POST['current_password']);
        $newpass = trim($_POST['new_password']);
        $confirm = trim($_POST['confirm_password']);

        $r = $conn->prepare("SELECT password FROM users WHERE id=?");
        $r->bind_param("i", $uid); $r->execute();
        $row = $r->get_result()->fetch_assoc(); $r->close();

        if (!password_verify($current, $row['password'])) {
            $error = "Current password is incorrect.";
        } elseif (strlen($newpass) < 6) {
            $error = "New password must be at least 6 characters.";
        } elseif ($newpass !== $confirm) {
            $error = "New passwords do not match.";
        } else {
            $hash = password_hash($newpass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $stmt->bind_param("si", $hash, $uid);
            $stmt->execute() ? $success = "Password changed successfully." : $error = $stmt->error;
            $stmt->close();
        }
    }
}

// Fetch admin own info
$admin = null;
$admin_id = (int)$_SESSION['user_id'];
$ra = $conn->prepare("SELECT full_name, username, email, phone FROM users WHERE id=?");
$ra->bind_param("i", $admin_id); $ra->execute();
$admin = $ra->get_result()->fetch_assoc(); $ra->close();
$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>Register User — RP Musanze</title>
  <style>
    <?php include 'sidebar_css.php'; ?>
    .page-wrap { margin-left: 210px; flex: 1; }
    .panel { background: #fff; border-radius: 12px; padding: 22px; box-shadow: 0 3px 14px rgba(0,0,0,0.06); }
    .section-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #05aaf1; margin-bottom: 16px; padding-bottom: 8px; border-bottom: 2px solid #e8f4fd; }
    label { display: block; font-size: 13px; color: #555; margin-bottom: 4px; margin-top: 11px; }
    input[type=text], input[type=password], input[type=email], select { width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; }
    input:focus, select:focus { outline: none; border-color: #05aaf1; }
    .btn { padding: 8px 14px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: 600; transition: background .2s; }
    .btn-primary { background: #05aaf1; color: #fff; width: 100%; margin-top: 14px; padding: 11px; }
    .btn-primary:hover { background: #0489c7; }
    .success { background: #e8f5e9; border-left: 4px solid #28a745; color: #1b5e20; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; font-size: 13px; }
    .error   { background: #fdecea; border-left: 4px solid #e53935; color: #b71c1c; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; font-size: 13px; }
    .tab-bar { display: flex; margin-bottom: 18px; border-bottom: 2px solid #eee; }
    .tab-btn { padding: 9px 18px; border: none; background: none; font-size: 13px; font-weight: 600; color: #888; cursor: pointer; border-bottom: 2px solid transparent; margin-bottom: -2px; transition: all .2s; }
    .tab-btn.active { color: #05aaf1; border-bottom-color: #05aaf1; }
    .tab-pane { display: none; } .tab-pane.active { display: block; }
  </style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div class="page-wrap">
  <!-- Banner -->
  <div style="background:linear-gradient(135deg,#05aaf1 0%,#0270a8 100%);padding:22px 32px;box-shadow:0 3px 10px rgba(5,170,241,0.25);margin-bottom:28px;">
    <h2 style="color:#fff;font-size:1.2rem;font-weight:700;margin:0;">Register New User</h2>
    <p style="color:rgba(255,255,255,0.8);font-size:13px;margin-top:6px;max-width:700px;line-height:1.6;">
      Create new <strong style="color:#fff;">Staff</strong> or <strong style="color:#fff;">Maintenance</strong> accounts.
      Only the admin can register users — there is no self-registration.
      Use the <strong style="color:#fff;">My Profile</strong> tab to update your own credentials.
    </p>
  </div>

  <?php if ($success): ?><div class="success" style="margin:0 30px 16px;"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error):   ?><div class="error"   style="margin:0 30px 16px;"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:22px;padding:0 30px 30px;">

    <!-- Create user -->
    <div class="panel">
      <div class="section-title">Create New User</div>
      <form method="POST">
        <input type="hidden" name="action" value="create">
        <label>Full Name</label>
        <input type="text" name="full_name" placeholder="e.g. John Doe" required>
        <label>Username</label>
        <input type="text" name="username" placeholder="e.g. john.doe" required>
        <label>Email</label>
        <input type="email" name="email" placeholder="e.g. john@example.com" required>
        <label>Phone (optional)</label>
        <input type="text" name="phone" placeholder="+250788000000">
        <label>Password</label>
        <input type="password" name="password" placeholder="Min 6 characters" required>
        <label>Role</label>
        <select name="role">
          <option value="staff">Staff</option>
          <option value="maintenance">Maintenance</option>
        </select>
        <button type="submit" class="btn btn-primary">Create User</button>
      </form>
    </div>

    <!-- Admin own profile -->
    <div class="panel">
      <div class="tab-bar">
        <button class="tab-btn active" onclick="switchTab('profile',this)">My Profile</button>
        <button class="tab-btn" onclick="switchTab('password',this)">Change Password</button>
      </div>

      <div class="tab-pane active" id="tab-profile">
        <div class="section-title">Edit My Profile</div>
        <form method="POST">
          <input type="hidden" name="action" value="edit_profile">
          <label>Full Name</label>
          <input type="text" name="full_name" value="<?= htmlspecialchars($admin['full_name'] ?? '') ?>" required>
          <label>Email</label>
          <input type="email" name="email" value="<?= htmlspecialchars($admin['email'] ?? '') ?>" required>
          <label>Phone</label>
          <input type="text" name="phone" value="<?= htmlspecialchars($admin['phone'] ?? '') ?>">
          <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
      </div>

      <div class="tab-pane" id="tab-password">
        <div class="section-title">Change My Password</div>
        <form method="POST">
          <input type="hidden" name="action" value="change_password">
          <label>Current Password</label>
          <input type="password" name="current_password" placeholder="Enter current password" required>
          <label>New Password</label>
          <input type="password" name="new_password" placeholder="Min 6 characters" required>
          <label>Confirm New Password</label>
          <input type="password" name="confirm_password" placeholder="Repeat new password" required>
          <button type="submit" class="btn btn-primary">Change Password</button>
        </form>
      </div>
    </div>

  </div>
</div>

<script>
function switchTab(name, btn) {
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('tab-' + name).classList.add('active');
  btn.classList.add('active');
}
</script>
</body>
</html>
