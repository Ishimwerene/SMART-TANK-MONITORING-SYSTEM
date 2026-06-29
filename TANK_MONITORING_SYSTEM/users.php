<?php
include 'auth.php';
requireAdmin();
include 'db_config.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Ensure is_active column exists (compatible with older MariaDB)
$col_check = $conn->query("SHOW COLUMNS FROM users LIKE 'is_active'");
if ($col_check && $col_check->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN is_active tinyint(1) NOT NULL DEFAULT 1");
}

$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // ── Edit user ────────────────────────────────────────────
    if ($_POST['action'] === 'edit' && !empty($_POST['user_id'])) {
        $uid       = (int)$_POST['user_id'];
        $full_name = trim($_POST['full_name']);
        $email     = trim($_POST['email']);
        $phone     = trim($_POST['phone'] ?? '');
        $role      = in_array($_POST['role'], ['staff','maintenance']) ? $_POST['role'] : 'staff';

        $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check->bind_param("si", $email, $uid);
        $check->execute(); $check->store_result();
        if ($check->num_rows > 0) {
            $error = "Email already used by another account.";
        } else {
            $stmt = $conn->prepare("UPDATE users SET full_name=?, email=?, phone=?, role=? WHERE id=? AND role != 'admin'");
            $stmt->bind_param("ssssi", $full_name, $email, $phone, $role, $uid);
            $stmt->execute() ? $success = "User updated successfully." : $error = $stmt->error;
            $stmt->close();
        }
        $check->close();
    }

    // ── Toggle active/inactive ───────────────────────────────
    if ($_POST['action'] === 'toggle_active' && !empty($_POST['user_id'])) {
        $uid    = (int)$_POST['user_id'];
        $active = (int)$_POST['is_active'];
        $new    = $active ? 0 : 1;
        $result = $conn->query("UPDATE users SET is_active=$new WHERE id=$uid AND role != 'admin'");
        if ($result && $conn->affected_rows >= 0) {
            $success = $new ? "Account activated successfully." : "Account deactivated successfully.";
        } else {
            $error = "Failed to update account status: " . $conn->error;
        }
    }

    // ── Reset password ───────────────────────────────────────
    if ($_POST['action'] === 'reset_password' && !empty($_POST['user_id'])) {
        $uid     = (int)$_POST['user_id'];
        $newpass = trim($_POST['new_password']);
        if ($newpass) {
            $hash = password_hash($newpass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=? AND role != 'admin'");
            $stmt->bind_param("si", $hash, $uid);
            $stmt->execute() ? $success = "Password reset." : $error = $stmt->error;
            $stmt->close();
        } else { $error = "Password cannot be empty."; }
    }

    // ── Delete user ──────────────────────────────────────────
    if ($_POST['action'] === 'delete' && !empty($_POST['user_id'])) {
        $uid = (int)$_POST['user_id'];
        if ($uid === (int)$_SESSION['user_id']) {
            $error = "You cannot delete your own account.";
        } else {
            $stmt = $conn->prepare("DELETE FROM users WHERE id=? AND role != 'admin'");
            $stmt->bind_param("i", $uid);
            $stmt->execute();
            $success = "User deleted.";
            $stmt->close();
        }
    }
}

// Fetch all users
$users = [];
$r = $conn->query("SELECT id, full_name, username, email, COALESCE(phone,'') as phone, role, COALESCE(is_active,1) as is_active, created_at FROM users ORDER BY FIELD(role,'admin','staff','maintenance'), created_at DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) $users[] = $row;
} else {
    $r2 = $conn->query("SELECT id, full_name, username, email, COALESCE(phone,'') as phone, role, 1 as is_active, created_at FROM users ORDER BY created_at DESC");
    if ($r2) while ($row = $r2->fetch_assoc()) $users[] = $row;
}
$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
  <link rel="shortcut icon" href="image.ico">
  <title>Manage Users — RP Musanze</title>
  <style>
    <?php include 'sidebar_css.php'; ?>
    .page-wrap { margin-left: 210px; flex: 1; }
    .panel { background: #fff; border-radius: 12px; padding: 22px; box-shadow: 0 3px 14px rgba(0,0,0,0.06); }
    .section-title { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #05aaf1; margin-bottom: 16px; padding-bottom: 8px; border-bottom: 2px solid #e8f4fd; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 11px 13px; text-align: left; border-bottom: 1px solid #f0f0f0; font-size: 12px; }
    th { background: #f8f9fa; font-weight: 700; color: #555; font-size: 11px; text-transform: uppercase; }
    tr:hover td { background: #f9fbff; }
    .badge { display: inline-block; padding: 2px 9px; border-radius: 20px; font-size: 10px; font-weight: 700; text-transform: uppercase; }
    .badge.admin       { background: #e3f2fd; color: #1565c0; }
    .badge.staff       { background: #e8f5e9; color: #2e7d32; }
    .badge.maintenance { background: #fff3e0; color: #e65100; }
    .badge.active      { background: #e8f5e9; color: #2e7d32; }
    .badge.inactive    { background: #fdecea; color: #c62828; }
    .btn { padding: 5px 10px; border: none; border-radius: 5px; cursor: pointer; font-size: 11px; font-weight: 600; transition: background .2s; }
    .btn-primary { background: #05aaf1; color: #fff; } .btn-primary:hover { background: #0489c7; }
    .btn-danger  { background: #dc3545; color: #fff; } .btn-danger:hover  { background: #c82333; }
    .btn-warning { background: #ffa000; color: #fff; } .btn-warning:hover { background: #e65100; }
    .btn-success { background: #28a745; color: #fff; } .btn-success:hover { background: #218838; }
    .btn-info    { background: #17a2b8; color: #fff; } .btn-info:hover    { background: #138496; }
    .actions { display: flex; gap: 5px; flex-wrap: wrap; }
    .success { background: #e8f5e9; border-left: 4px solid #28a745; color: #1b5e20; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; font-size: 13px; }
    .error   { background: #fdecea; border-left: 4px solid #e53935; color: #b71c1c; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; font-size: 13px; }
    /* Modal */
    .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 200; justify-content: center; align-items: center; }
    .modal-overlay.open { display: flex; }
    .modal { background: #fff; border-radius: 12px; padding: 26px; width: 400px; max-width: 95vw; box-shadow: 0 8px 30px rgba(0,0,0,0.18); max-height: 90vh; overflow-y: auto; }
    .modal h3 { margin-bottom: 4px; color: #333; font-size: 16px; }
    .modal .sub { font-size: 12px; color: #888; margin-bottom: 14px; }
    .modal label { display: block; font-size: 13px; color: #555; margin-bottom: 4px; margin-top: 11px; }
    .modal input, .modal select { width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; }
    .modal input:focus, .modal select:focus { outline: none; border-color: #05aaf1; }
    .modal-actions { display: flex; gap: 10px; margin-top: 16px; }
    .modal-actions .btn { padding: 9px 18px; font-size: 13px; flex: 1; }
  </style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div class="page-wrap">

  <!-- Banner -->
  <div style="background:linear-gradient(135deg,#05aaf1 0%,#0270a8 100%);padding:22px 32px;box-shadow:0 3px 10px rgba(5,170,241,0.25);margin-bottom:28px;">
    <h2 style="color:#fff;font-size:1.2rem;font-weight:700;margin:0;">Manage Users</h2>
    <p style="color:rgba(255,255,255,0.8);font-size:13px;margin-top:6px;max-width:700px;line-height:1.6;">
      View and manage all registered <strong style="color:#fff;">Staff</strong> and <strong style="color:#fff;">Maintenance</strong> accounts.
      You can edit their details, activate or deactivate accounts, reset passwords, or delete users.
    </p>
  </div>

  <div style="padding: 0 30px 30px;">

    <?php if ($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error):   ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="panel">
      <div class="section-title">All Users (<?= count($users) ?>)</div>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Full Name</th>
            <th>Username</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Role</th>
            <th>Status</th>
            <th>Created</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $i => $u): ?>
          <tr style="<?= !$u['is_active'] ? 'opacity:.5;' : '' ?>">
            <td><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($u['full_name']) ?></td>
            <td><?= htmlspecialchars($u['username']) ?></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['phone'] ?: '—') ?></td>
            <td><span class="badge <?= $u['role'] ?>"><?= $u['role'] ?></span></td>
            <td><span class="badge <?= $u['is_active'] ? 'active' : 'inactive' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
            <td>
              <?php if ($u['role'] !== 'admin'): ?>
              <div class="actions">
                <button class="btn btn-info"
                  onclick="openEdit(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['full_name'])) ?>','<?= htmlspecialchars($u['email']) ?>','<?= htmlspecialchars($u['phone']) ?>','<?= $u['role'] ?>')">
                  ✏️ Edit
                </button>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="action" value="toggle_active">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <input type="hidden" name="is_active" value="<?= $u['is_active'] ?>">
                  <button type="submit" class="btn <?= $u['is_active'] ? 'btn-warning' : 'btn-success' ?>">
                    <?= $u['is_active'] ? '🔒 Deactivate' : '✅ Activate' ?>
                  </button>
                </form>                <button class="btn btn-primary"
                  onclick="openReset(<?= $u['id'] ?>,'<?= htmlspecialchars($u['username']) ?>')">
                  🔑 Reset PW
                </button>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete <?= htmlspecialchars($u['username']) ?>? This cannot be undone.')">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                  <button type="submit" class="btn btn-danger">🗑️ Delete</button>
                </form>
              </div>
              <?php else: ?>
              <span style="font-size:11px;color:#aaa;">Admin — Protected</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($users)): ?>
          <tr><td colspan="9" style="text-align:center;color:#aaa;padding:24px;">No users found. <a href="register_user.php" style="color:#05aaf1;">Register one →</a></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
  <div class="modal">
    <h3>✏️ Edit User</h3>
    <p class="sub">Update staff or maintenance account details.</p>
    <form method="POST">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="user_id" id="editUserId">
      <label>Full Name</label>
      <input type="text" name="full_name" id="editFullName" required>
      <label>Email</label>
      <input type="email" name="email" id="editEmail" required>
      <label>Phone</label>
      <input type="text" name="phone" id="editPhone">
      <label>Role</label>
      <select name="role" id="editRole">
        <option value="staff">Staff</option>
        <option value="maintenance">Maintenance</option>
      </select>
      <div class="modal-actions">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <button type="button" class="btn btn-warning" onclick="closeModal('editModal')">Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="modal-overlay" id="resetModal">
  <div class="modal">
    <h3>🔑 Reset Password</h3>
    <p class="sub">User: <strong id="resetUsername"></strong></p>
    <form method="POST">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="user_id" id="resetUserId">
      <label>New Password</label>
      <input type="password" name="new_password" placeholder="Min 6 characters" required>
      <div class="modal-actions">
        <button type="submit" class="btn btn-primary">Reset Password</button>
        <button type="button" class="btn btn-warning" onclick="closeModal('resetModal')">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEdit(id, name, email, phone, role) {
  document.getElementById('editUserId').value   = id;
  document.getElementById('editFullName').value = name;
  document.getElementById('editEmail').value    = email;
  document.getElementById('editPhone').value    = phone;
  document.getElementById('editRole').value     = role;
  document.getElementById('editModal').classList.add('open');
}
function openReset(id, username) {
  document.getElementById('resetUserId').value         = id;
  document.getElementById('resetUsername').textContent = username;
  document.getElementById('resetModal').classList.add('open');
}
function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}
document.querySelectorAll('.modal-overlay').forEach(m => {
  m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); });
});
</script>
</body>
</html>
