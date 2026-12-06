<?php
require_once __DIR__ . '/../includes/functions.php';
requireCustomerAuth();

$pdo = getDB();
$userId = currentCustomerId();

$user = array_merge(
    mongoOne($pdo, 'users', ['id' => $userId]) ?? [],
    mongoOne($pdo, 'customer_profiles', ['user_id' => $userId]) ?? []
);
$user['licence_verification_status'] = $user['licence_verification_status'] ?? 'pending';
$allBookings = mongoFind($pdo, 'bookings', ['user_id' => $userId]);
$stats = ['total_bookings' => count($allBookings), 'upcoming_count' => 0, 'active_count' => 0, 'completed_count' => 0, 'cancelled_count' => 0, 'total_spent' => 0];
foreach ($allBookings as $booking) {
    if (in_array($booking['booking_status'], ['pending', 'confirmed'], true)) $stats['upcoming_count']++;
    if ($booking['booking_status'] === 'active') $stats['active_count']++;
    if ($booking['booking_status'] === 'completed') $stats['completed_count']++;
    if ($booking['booking_status'] === 'cancelled') $stats['cancelled_count']++;
    if ($booking['payment_status'] === 'paid') $stats['total_spent'] += (float)$booking['total_payable_amount'];
}
$recentBookings = mongoFind($pdo, 'bookings', ['user_id' => $userId], ['sort' => ['created_at' => -1], 'limit' => 5]);
foreach ($recentBookings as &$booking) {
    $car = getCarDocument($pdo, (int)$booking['car_id'], false) ?? [];
    $booking['car_name'] = $car['name'] ?? '';
    $booking['brand_name'] = $car['brand_name'] ?? '';
    $booking['pickup_hub'] = mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['pickup_location_id']])['name'] ?? '';
}
unset($booking);
$notifications = mongoFind($pdo, 'notifications', ['recipient_type' => 'customer', 'recipient_id' => $userId], ['sort' => ['created_at' => -1], 'limit' => 4]);

$pageTitle = 'Customer Dashboard – DRIVEZY';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="section" style="padding-top:34px;">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;margin-bottom:24px;">
      <div>
        <span class="section-badge">Customer Dashboard</span>
        <h1 class="section-title" style="margin:0;">Welcome, <?= e($user['full_name']) ?></h1>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="<?= e(url('customer/bookings.php')) ?>" class="btn btn-outline btn-sm">My Bookings</a>
        <a href="<?= e(url('customer/payments.php')) ?>" class="btn btn-outline btn-sm">Payment History</a>
        <a href="<?= e(url('customer/profile.php')) ?>" class="btn btn-outline btn-sm">Edit Profile &amp; Licence</a>
        <a href="<?= e(url('cars.php')) ?>" class="btn btn-primary btn-sm">+ Book a Car</a>
      </div>
    </div>

    <?php if (($user['licence_verification_status'] ?? 'pending') !== 'verified'): ?>
      <div style="background:#fffbeb;border:1px solid #fde68a;padding:14px 18px;border-radius:10px;margin-bottom:22px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <div>
          <strong>Driving Licence Status: <?= e(ucfirst($user['licence_verification_status'] ?? 'pending')) ?></strong>
          <div style="font-size:0.86rem;color:#78350f;">Upload your driving licence in your profile so our team can verify it before pickup.</div>
        </div>
        <a href="<?= e(url('customer/profile.php')) ?>" class="btn btn-accent btn-sm">Update Licence</a>
      </div>
    <?php endif; ?>

    <div class="grid-4" style="margin-bottom:28px;">
      <div class="card" style="padding:20px;">
        <div style="font-size:0.82rem;color:var(--text-muted);font-weight:600;">Upcoming Bookings</div>
        <div style="font-size:1.8rem;font-weight:800;color:var(--blue);"><?= (int)$stats['upcoming_count'] ?></div>
      </div>
      <div class="card" style="padding:20px;">
        <div style="font-size:0.82rem;color:var(--text-muted);font-weight:600;">Active Rentals</div>
        <div style="font-size:1.8rem;font-weight:800;color:var(--success);"><?= (int)$stats['active_count'] ?></div>
      </div>
      <div class="card" style="padding:20px;">
        <div style="font-size:0.82rem;color:var(--text-muted);font-weight:600;">Completed Trips</div>
        <div style="font-size:1.8rem;font-weight:800;color:var(--navy);"><?= (int)$stats['completed_count'] ?></div>
      </div>
      <div class="card" style="padding:20px;">
        <div style="font-size:0.82rem;color:var(--text-muted);font-weight:600;">Total Spent</div>
        <div style="font-size:1.8rem;font-weight:800;color:var(--navy);"><?= formatINRCompact($stats['total_spent']) ?></div>
      </div>
    </div>

    <div class="grid-2" style="grid-template-columns:1.4fr 0.6fr;align-items:start;">
      <div class="card" style="padding:22px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
          <h3 style="margin:0;">Recent Bookings</h3>
          <a href="<?= e(url('customer/bookings.php')) ?>" style="color:var(--blue);font-size:0.88rem;font-weight:600;">View All &rarr;</a>
        </div>
        <?php if (empty($recentBookings)): ?>
          <p style="color:var(--text-muted);">No bookings yet. <a href="<?= e(url('cars.php')) ?>" style="color:var(--blue);">Explore cars</a> to start your first trip!</p>
        <?php else: ?>
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr><th>Ref</th><th>Vehicle</th><th>Pickup</th><th>Total</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach ($recentBookings as $bk): ?>
                  <tr>
                    <td><strong><?= e($bk['booking_reference']) ?></strong></td>
                    <td><?= e($bk['brand_name'] . ' ' . $bk['car_name']) ?></td>
                    <td><?= e(date('d M Y', strtotime($bk['pickup_datetime']))) ?></td>
                    <td><?= formatINR($bk['total_payable_amount']) ?></td>
                    <td><span class="status-badge status-<?= e($bk['booking_status']) ?>"><?= e($bk['booking_status']) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="card" style="padding:22px;">
        <h3 style="margin:0 0 14px;">Notifications</h3>
        <?php if (empty($notifications)): ?>
          <p style="color:var(--text-muted);font-size:0.9rem;">No notifications.</p>
        <?php else: ?>
          <?php foreach ($notifications as $n): ?>
            <div style="padding:10px 0;border-bottom:1px solid var(--border);font-size:0.88rem;">
              <strong><?= e($n['title']) ?></strong>
              <div style="color:var(--text-muted);"><?= e($n['message']) ?></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
