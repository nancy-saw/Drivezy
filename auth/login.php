<?php
$pageTitle = 'Customer Login – DRIVEZY';
require_once __DIR__ . '/../includes/functions.php';

if (isCustomerLoggedIn()) {
    redirect('customer/dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $pdo = getDB();
    $user = mongoOne($pdo, 'users', ['email' => $email]);

    if ($user && password_verify($password, $user['password_hash'])) {
        if ($user['status'] !== 'active') {
            $error = 'Your account is currently ' . $user['status'] . '. Please contact support.';
        } else {
            mongoUpdate($pdo, 'users', ['id' => (int)$user['id']], ['last_login_at' => date('Y-m-d H:i:s')]);
            session_regenerate_id(true);
            $_SESSION['customer'] = [
                'id'        => (int)$user['id'],
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'phone'     => $user['phone'],
            ];
            setFlash('success', 'Welcome back, ' . $user['full_name'] . '!');
            $dest = $_SESSION['redirect_after_login'] ?? url('customer/dashboard.php');
            unset($_SESSION['redirect_after_login']);
            redirect($dest);
        }
    } else {
        $error = 'Invalid email or password.';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<section class="section" style="padding:54px 0;">
  <div class="container" style="max-width:460px;">
    <div class="card" style="padding:32px;">
      <span class="section-badge">Customer Portal</span>
      <h1 style="margin:0 0 8px;font-size:1.7rem;">Sign In to DRIVEZY</h1>
      <p style="color:var(--text-muted);margin:0 0 22px;font-size:0.93rem;">Manage your bookings, driving licence, and invoices.</p>

      <?php if ($error): ?>
        <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px 14px;border-radius:8px;margin-bottom:18px;font-size:0.88rem;">
          <?= e($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST">
        <?= csrfField() ?>
        <div class="form-group">
          <label>Email Address</label>
          <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required>
        </div>
        <div class="form-group">
          <label>Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;font-size:0.86rem;">
          <a href="<?= e(url('auth/forgot_password.php')) ?>" style="color:var(--blue);font-weight:600;">Forgot password?</a>
          <a href="<?= e(url('admin/index.php')) ?>" style="color:var(--text-muted);">Admin Login &rarr;</a>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign In</button>
      </form>

      <?php if (APP_ENV !== 'production'): ?>
        <div style="margin-top:20px;padding:12px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:8px;font-size:0.82rem;color:#334155;">
          <strong>Demo Customer:</strong> <code>aarav.sharma@example.com</code><br>
          <strong>Password:</strong> <code>password</code>
        </div>
      <?php endif; ?>

      <p style="text-align:center;margin:18px 0 0;font-size:0.9rem;color:var(--text-muted);">
        New to DRIVEZY? <a href="<?= e(url('auth/register.php')) ?>" style="color:var(--blue);font-weight:700;">Create an account</a>
      </p>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
