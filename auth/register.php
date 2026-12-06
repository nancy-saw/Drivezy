<?php
$pageTitle = 'Customer Register – DRIVEZY';
require_once __DIR__ . '/../includes/functions.php';

if (isCustomerLoggedIn()) {
    redirect('customer/dashboard.php');
}

$errors = [];
$old = ['full_name' => '', 'email' => '', 'phone' => '', 'city' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $city     = trim($_POST['city'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $old = compact('full_name', 'email', 'phone', 'city');
    $old['full_name'] = $fullName;

    if (strlen($fullName) < 2) $errors[] = 'Full name must be at least 2 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[0-9+\-\s]{10,15}$/', $phone)) $errors[] = 'Please enter a valid 10-digit phone number.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    if (empty($errors)) {
        $pdo = getDB();
        if (mongoOne($pdo, 'users', ['email' => $email])) {
            $errors[] = 'An account with this email already exists.';
        } else {
            $userId = 0;
            try {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $user = mongoInsert($pdo, 'users', [
                    'full_name' => $fullName, 'email' => $email, 'phone' => $phone,
                    'password_hash' => $hash, 'status' => 'active', 'email_verified' => 0,
                ]);
                $userId = (int)$user['id'];
                mongoInsert($pdo, 'customer_profiles', ['user_id' => $userId, 'city' => $city ?: null]);
                createNotification($pdo, 'customer', $userId, 'Welcome to DRIVEZY!', 'Complete your driving licence upload in your profile to speed up pickups.', 'system', 'customer/profile.php');

                session_regenerate_id(true);
                $_SESSION['customer'] = [
                    'id'        => $userId,
                    'full_name' => $fullName,
                    'email'     => $email,
                    'phone'     => $phone,
                ];
                setFlash('success', 'Welcome to DRIVEZY, ' . $fullName . '! Your account is ready.');
                redirect('customer/dashboard.php');
            } catch (Throwable $e) {
                if ($userId > 0) {
                    $pdo->selectCollection('notifications')->deleteMany(['recipient_type' => 'customer', 'recipient_id' => $userId]);
                    $pdo->selectCollection('customer_profiles')->deleteOne(['user_id' => $userId]);
                    $pdo->selectCollection('users')->deleteOne(['id' => $userId]);
                }
                error_log('DRIVEZY Registration Error: ' . $e->getMessage());
                $errors[] = 'Registration failed. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<section class="section" style="padding:48px 0;">
  <div class="container" style="max-width:520px;">
    <div class="card" style="padding:32px;">
      <span class="section-badge">Join DRIVEZY</span>
      <h1 style="margin:0 0 8px;font-size:1.7rem;">Create Customer Account</h1>
      <p style="color:var(--text-muted);margin:0 0 22px;font-size:0.93rem;">Book self-drive cars across India in minutes.</p>

      <?php if ($errors): ?>
        <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px 14px;border-radius:8px;margin-bottom:18px;font-size:0.88rem;">
          <?php foreach ($errors as $err): ?><div>• <?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="POST">
        <?= csrfField() ?>
        <div class="form-group">
          <label>Full Name</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required>
        </div>
        <div class="form-group">
          <label>Email Address</label>
          <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" required>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label>Phone Number</label>
            <input type="text" name="phone" class="form-control" placeholder="9876543210" value="<?= e($old['phone']) ?>" required>
          </div>
          <div class="form-group">
            <label>City</label>
            <input type="text" name="city" class="form-control" placeholder="Bengaluru" value="<?= e($old['city']) ?>">
          </div>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" class="form-control" minlength="6" required>
          </div>
          <div class="form-group">
            <label>Confirm Password</label>
            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">Create Account</button>
      </form>
      <p style="text-align:center;margin:18px 0 0;font-size:0.9rem;color:var(--text-muted);">
        Already registered? <a href="<?= e(url('auth/login.php')) ?>" style="color:var(--blue);font-weight:700;">Sign in here</a>
      </p>
    </div>
  </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
