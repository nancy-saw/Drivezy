<?php
require_once __DIR__ . '/../includes/functions.php';
requireCustomerAuth();

$pdo = getDB();
$userId = currentCustomerId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();

    if (isset($_POST['update_profile'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $address  = trim($_POST['address'] ?? '');
        $city     = trim($_POST['city'] ?? '');
        $state    = trim($_POST['state'] ?? '');
        $pinCode  = trim($_POST['pin_code'] ?? '');
        $dlNum    = strtoupper(trim($_POST['driving_licence_number'] ?? ''));
        $dlExp    = $_POST['driving_licence_expiry'] ?: null;

        $docPath = null;
        if (!empty($_FILES['driving_licence_doc']['name'])) {
            if (!LICENCE_UPLOADS_ENABLED) {
                setFlash('error', 'Driving licence uploads are disabled on this public demo.');
                redirect('customer/profile.php');
            }
            $up = handleSecureUpload($_FILES['driving_licence_doc'], 'licences', ['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);
            if (!$up['success']) {
                setFlash('error', $up['error']);
                redirect('customer/profile.php');
            }
            $docPath = $up['path'];
        }

        mongoUpdate($pdo, 'users', ['id' => $userId], ['full_name' => $fullName, 'phone' => $phone]);
        $_SESSION['customer']['full_name'] = $fullName;
        $_SESSION['customer']['phone'] = $phone;

        $profileChanges = [
            'address' => $address, 'city' => $city, 'state' => $state, 'pin_code' => $pinCode,
            'driving_licence_number' => $dlNum, 'driving_licence_expiry' => $dlExp,
        ];
        if ($docPath !== null) {
            $profileChanges['driving_licence_doc_path'] = $docPath;
            $profileChanges['licence_verification_status'] = 'pending';
        }
        $existingProfile = mongoOne($pdo, 'customer_profiles', ['user_id' => $userId]);
        if ($existingProfile) {
            mongoUpdate($pdo, 'customer_profiles', ['user_id' => $userId], $profileChanges);
        } else {
            mongoInsert($pdo, 'customer_profiles', ['user_id' => $userId] + $profileChanges);
        }

        setFlash('success', 'Profile updated successfully.');
        redirect('customer/profile.php');
    }

    if (isset($_POST['change_password'])) {
        $curr = $_POST['current_password'] ?? '';
        $newP = $_POST['new_password'] ?? '';
        $conf = $_POST['confirm_password'] ?? '';

        $row = mongoOne($pdo, 'users', ['id' => $userId]);

        if (!$row || !password_verify($curr, $row['password_hash'])) {
            setFlash('error', 'Current password is incorrect.');
        } elseif (strlen($newP) < 6 || $newP !== $conf) {
            setFlash('error', 'New passwords must match and be at least 6 characters.');
        } else {
            mongoUpdate($pdo, 'users', ['id' => $userId], ['password_hash' => password_hash($newP, PASSWORD_BCRYPT)]);
            setFlash('success', 'Password changed successfully.');
        }
        redirect('customer/profile.php');
    }
}

$profile = array_merge(
    mongoOne($pdo, 'users', ['id' => $userId]) ?? [],
    mongoOne($pdo, 'customer_profiles', ['user_id' => $userId]) ?? []
);

$pageTitle = 'My Profile – DRIVEZY';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="section" style="padding-top:34px;">
  <div class="container" style="max-width:980px;">
    <h1 class="section-title" style="margin-bottom:24px;">Profile &amp; Driving Licence</h1>

    <div class="grid-2" style="align-items:start;">
      <div class="card" style="padding:26px;">
        <h3 style="margin:0 0 16px;">Personal &amp; Licence Details</h3>
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?>
          <div class="form-group">
            <label>Full Name</label>
            <input type="text" name="full_name" class="form-control" value="<?= e($profile['full_name']) ?>" required>
          </div>
          <div class="form-grid-2">
            <div class="form-group">
              <label>Email (Read-only)</label>
              <input type="email" class="form-control" value="<?= e($profile['email']) ?>" disabled>
            </div>
            <div class="form-group">
              <label>Phone</label>
              <input type="text" name="phone" class="form-control" value="<?= e($profile['phone']) ?>" required>
            </div>
          </div>
          <div class="form-group">
            <label>Address</label>
            <input type="text" name="address" class="form-control" value="<?= e($profile['address']) ?>">
          </div>
          <div class="form-grid-3" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
            <div class="form-group"><label>City</label><input type="text" name="city" class="form-control" value="<?= e($profile['city']) ?>"></div>
            <div class="form-group"><label>State</label><input type="text" name="state" class="form-control" value="<?= e($profile['state']) ?>"></div>
            <div class="form-group"><label>PIN Code</label><input type="text" name="pin_code" class="form-control" value="<?= e($profile['pin_code']) ?>"></div>
          </div>
          <div class="form-grid-2">
            <div class="form-group">
              <label>Driving Licence No.</label>
              <input type="text" name="driving_licence_number" class="form-control" value="<?= e($profile['driving_licence_number']) ?>">
            </div>
            <div class="form-group">
              <label>Licence Expiry</label>
              <input type="date" name="driving_licence_expiry" class="form-control" value="<?= e($profile['driving_licence_expiry']) ?>">
            </div>
          </div>
          <div class="form-group">
            <label>Upload Driving Licence (JPG, PNG, PDF · Max 3MB)</label>
            <?php if (LICENCE_UPLOADS_ENABLED): ?>
            <input type="file" name="driving_licence_doc" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
            <?php else: ?>
            <p class="form-control" style="height:auto;">Licence document uploads are disabled on this public demo. Do not upload real documents.</p>
            <?php endif; ?>
            <small style="color:var(--text-muted);">
              Verification Status: <span class="status-badge status-<?= e($profile['licence_verification_status'] ?? 'pending') ?>"><?= e($profile['licence_verification_status'] ?? 'pending') ?></span>
              <?php if (!empty($profile['driving_licence_doc_path'])): ?>
              · <a href="<?= e(url('secure_licence.php?file=' . rawurlencode(basename($profile['driving_licence_doc_path'])))) ?>" style="color:var(--blue);font-weight:600;">Download Uploaded File</a>
              <?php endif; ?>
            </small>
          </div>
          <button type="submit" name="update_profile" class="btn btn-primary btn-block">Save Profile</button>
        </form>
      </div>

      <div class="card" style="padding:26px;">
        <h3 style="margin:0 0 16px;">Change Password</h3>
        <form method="POST">
          <?= csrfField() ?>
          <div class="form-group">
            <label>Current Password</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="form-group">
            <label>New Password (min 6 chars)</label>
            <input type="password" name="new_password" class="form-control" minlength="6" required>
          </div>
          <div class="form-group">
            <label>Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
          </div>
          <button type="submit" name="change_password" class="btn btn-outline btn-block">Update Password</button>
        </form>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
