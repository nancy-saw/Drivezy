<?php
$pageTitle = 'Forgot Password – DRIVEZY';
require_once __DIR__ . '/../includes/header.php';

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'DEMO MODE: If an account exists for ' . $email . ', a password reset link would be emailed in production.';
    }
}
?>
<section class="section" style="padding:60px 0;">
  <div class="container" style="max-width:460px;">
    <div class="card" style="padding:32px;">
      <span class="section-badge">Account Recovery</span>
      <h1 style="margin:0 0 8px;font-size:1.6rem;">Reset Your Password</h1>
      <p style="color:var(--text-muted);font-size:0.9rem;margin:0 0 20px;">Enter your registered email address.</p>
      <?php if ($message): ?>
        <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:12px;border-radius:8px;margin-bottom:16px;font-size:0.88rem;"><?= e($message) ?></div>
      <?php endif; ?>
      <form method="POST">
        <?= csrfField() ?>
        <div class="form-group">
          <label>Email Address</label>
          <input type="email" name="email" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Send Reset Instructions</button>
      </form>
      <p style="text-align:center;margin-top:16px;font-size:0.88rem;"><a href="<?= e(url('auth/login.php')) ?>" style="color:var(--blue);font-weight:600;">&larr; Back to Login</a></p>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
