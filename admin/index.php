<?php
require_once __DIR__ . '/../includes/functions.php';

if (isAdminLoggedIn()) {
    redirect('admin/dashboard.php');
}

$error = '';
$identity = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';

    $pdo = getDB();
    $admin = mongoOne($pdo, 'admins', ['$or' => [['email' => strtolower($identity)], ['username' => $identity]]]);

    if ($admin && password_verify($password, $admin['password_hash'])) {
        if ($admin['status'] !== 'active') {
            $error = 'Admin account is inactive.';
        } else {
            mongoUpdate($pdo, 'admins', ['id' => (int)$admin['id']], ['last_login_at' => date('Y-m-d H:i:s')]);
            session_regenerate_id(true);
            $_SESSION['admin'] = [
                'id'        => (int)$admin['id'],
                'username'  => $admin['username'],
                'full_name' => $admin['full_name'],
                'email'     => $admin['email'],
                'role'      => $admin['role'],
            ];
            setFlash('success', 'Welcome to DRIVEZY Admin Console.');
            redirect('admin/dashboard.php');
        }
    } else {
        $error = 'Invalid admin credentials.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login – DRIVEZY</title>
  <link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>">
</head>
<body style="display:grid;place-items:center;min-height:100vh;background:linear-gradient(135deg,#0f172a,#1e3a8a);padding:20px;">
  <div class="panel" style="max-width:420px;width:100%;padding:32px;">
    <div style="text-align:center;margin-bottom:22px;">
      <span style="display:inline-block;background:#2563eb;color:#fff;padding:4px 12px;border-radius:999px;font-size:11px;font-weight:700;">ADMIN CONSOLE</span>
      <h1 style="margin:10px 0 4px;font-size:1.6rem;">DRIVEZY Management</h1>
      <p style="margin:0;color:var(--admin-muted);font-size:0.88rem;">Authorized personnel only</p>
    </div>

    <?php if ($error): ?>
      <div style="background:#fee2e2;color:#991b1b;padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:0.86rem;"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrfField() ?>
      <div class="form-group">
        <label>Admin Email or Username</label>
        <input type="text" name="identity" class="form-control" value="<?= e($identity) ?>" placeholder="admin@drivezy.in" required>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:11px;">Sign In to Admin Panel</button>
    </form>

    <?php if (APP_ENV !== 'production'): ?>
      <div style="margin-top:18px;padding:12px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:8px;font-size:0.8rem;color:#334155;">
        <strong>Demo Admin:</strong> <code>admin@drivezy.in</code> (or <code>superadmin</code>)<br>
        <strong>Password:</strong> <code>password</code>
      </div>
    <?php endif; ?>
    <p style="text-align:center;margin:14px 0 0;font-size:0.85rem;">
      <a href="<?= e(url('index.php')) ?>" style="color:var(--admin-primary);">&larr; Back to Customer Website</a>
    </p>
  </div>
</body>
</html>
