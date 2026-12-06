<?php
require_once __DIR__ . '/../includes/functions.php';
requireCustomerAuth();

$pdo = getDB();
$userId = currentCustomerId();

// Handle cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_booking_id'])) {
    requireCsrfOrAbort();
    $bkId = (int)$_POST['cancel_booking_id'];
    $reason = trim($_POST['cancellation_reason'] ?? 'Cancelled by customer');

    $bk = mongoOne($pdo, 'bookings', ['id' => $bkId, 'user_id' => $userId]);

    if ($bk && in_array($bk['booking_status'], ['pending', 'confirmed'], true)) {
        mongoUpdate($pdo, 'bookings', ['id' => $bkId, 'user_id' => $userId], [
            'booking_status' => 'cancelled', 'cancellation_reason' => $reason,
        ]);
        mongoInsert($pdo, 'booking_status_history', [
            'booking_id' => $bkId, 'old_status' => $bk['booking_status'],
            'new_status' => 'cancelled', 'changed_by_type' => 'customer',
            'changed_by_id' => $userId, 'remarks' => $reason,
        ]);
        setFlash('success', 'Booking ' . $bk['booking_reference'] . ' has been cancelled.');
    } else {
        setFlash('error', 'This booking cannot be cancelled.');
    }
    redirect('customer/bookings.php');
}

$filter = $_GET['status'] ?? 'all';
$bookingFilter = ['user_id' => $userId];
if ($filter === 'upcoming') $bookingFilter['booking_status'] = ['$in' => ['pending', 'confirmed']];
elseif (in_array($filter, ['active', 'completed', 'cancelled'], true)) $bookingFilter['booking_status'] = $filter;
$bookings = mongoFind($pdo, 'bookings', $bookingFilter, ['sort' => ['created_at' => -1]]);
foreach ($bookings as &$booking) {
    $car = getCarDocument($pdo, (int)$booking['car_id'], false) ?? [];
    $booking['car_name'] = $car['name'] ?? '';
    $booking['registration_number'] = $car['registration_number'] ?? '';
    $booking['brand_name'] = $car['brand_name'] ?? '';
    $booking['pickup_hub'] = mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['pickup_location_id']])['name'] ?? '';
    $booking['dropoff_hub'] = mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['dropoff_location_id']])['name'] ?? '';
}
unset($booking);

$pageTitle = 'My Bookings – DRIVEZY';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="section" style="padding-top:34px;">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:22px;">
      <div>
        <h1 class="section-title" style="margin:0;">My Bookings</h1>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php foreach (['all' => 'All', 'upcoming' => 'Upcoming', 'active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $lbl): ?>
          <a href="<?= e(url('customer/bookings.php?status=' . $k)) ?>" class="btn <?= $filter === $k ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= $lbl ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Vehicle</th>
            <th>Pickup &amp; Return</th>
            <th>Plan</th>
            <th>Total</th>
            <th>Payment</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bookings)): ?>
            <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--text-muted);">No bookings found in this category.</td></tr>
          <?php else: ?>
            <?php foreach ($bookings as $bk): ?>
              <tr>
                <td><strong><?= e($bk['booking_reference']) ?></strong></td>
                <td>
                  <?= e($bk['brand_name'] . ' ' . $bk['car_name']) ?><br>
                  <small style="color:var(--text-muted);"><?= e($bk['registration_number']) ?></small>
                </td>
                <td>
                  <small><strong>From:</strong> <?= e(date('d M Y, h:i A', strtotime($bk['pickup_datetime']))) ?> (<?= e($bk['pickup_hub']) ?>)</small><br>
                  <small><strong>To:</strong> <?= e(date('d M Y, h:i A', strtotime($bk['return_datetime']))) ?> (<?= e($bk['dropoff_hub']) ?>)</small>
                </td>
                <td><?= e(ucfirst($bk['rental_type'])) ?> (<?= (int)$bk['duration_units'] ?>)</td>
                <td><strong><?= formatINR($bk['total_payable_amount']) ?></strong></td>
                <td><span class="status-badge status-<?= e($bk['payment_status']) ?>"><?= e($bk['payment_status']) ?></span></td>
                <td><span class="status-badge status-<?= e($bk['booking_status']) ?>"><?= e($bk['booking_status']) ?></span></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <?php if (in_array($bk['payment_status'], ['unpaid', 'failed'], true) && $bk['booking_status'] !== 'cancelled'): ?>
                      <a href="<?= e(url('payment.php?booking_id=' . (int)$bk['id'])) ?>" class="btn btn-primary btn-sm">Pay Now</a>
                    <?php endif; ?>
                    <a href="<?= e(url('invoice.php?booking_id=' . (int)$bk['id'])) ?>" class="btn btn-outline btn-sm">Invoice</a>
                    <?php if (in_array($bk['booking_status'], ['pending', 'confirmed'], true)): ?>
                      <form method="POST" style="display:inline;" onsubmit="return confirm('Cancel booking <?= e($bk['booking_reference']) ?>?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="cancel_booking_id" value="<?= (int)$bk['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
