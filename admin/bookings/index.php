<?php
require_once __DIR__ . '/../../includes/functions.php';
requireAdminAuth();

$pdo = getDB();
$search   = trim($_GET['q'] ?? '');
$dateFrom = $_GET['date_from'] ?? '';
$statusF  = $_GET['status'] ?? '';

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="drivezy_bookings_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Booking ID', 'Reference', 'Customer', 'Phone', 'Email', 'Vehicle', 'Reg No', 'Pickup', 'Return', 'Total INR', 'Payment', 'Status']);
    foreach (mongoFind($pdo, 'bookings', [], ['sort' => ['id' => -1]]) as $booking) {
        $user = mongoOne($pdo, 'users', ['id' => (int)$booking['user_id']]) ?? [];
        $car = getCarDocument($pdo, (int)$booking['car_id'], false) ?? [];
        fputcsv($out, [
            $booking['id'], $booking['booking_reference'], $user['full_name'] ?? '',
            $user['phone'] ?? '', $user['email'] ?? '',
            trim(($car['brand_name'] ?? '') . ' ' . ($car['name'] ?? '')),
            $car['registration_number'] ?? '', $booking['pickup_datetime'], $booking['return_datetime'],
            $booking['total_payable_amount'], $booking['payment_status'], $booking['booking_status'],
        ]);
    }
    fclose($out);
    exit;
}

// Handle status transitions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['new_status'])) {
    requireCsrfOrAbort();
    $bkId = (int)$_POST['booking_id'];
    $newSt = $_POST['new_status'];
    $allowed = ['confirmed', 'rejected', 'cancelled', 'active', 'completed'];

    if (in_array($newSt, $allowed, true)) {
        $bk = mongoOne($pdo, 'bookings', ['id' => $bkId]);
        if ($bk) {
            mongoUpdate($pdo, 'bookings', ['id' => $bkId], ['booking_status' => $newSt]);
            if ($newSt === 'active') {
                mongoUpdate($pdo, 'cars', ['id' => (int)$bk['car_id']], ['status' => 'rented']);
            } elseif (in_array($newSt, ['completed', 'cancelled', 'rejected'], true)) {
                mongoUpdate($pdo, 'cars', ['id' => (int)$bk['car_id'], 'status' => 'rented'], ['status' => 'available']);
            }
            mongoInsert($pdo, 'booking_status_history', [
                'booking_id' => $bkId, 'old_status' => $bk['booking_status'], 'new_status' => $newSt,
                'changed_by_type' => 'admin', 'changed_by_id' => currentAdminId(), 'remarks' => 'Updated by admin',
            ]);
            setFlash('success', 'Booking ' . $bk['booking_reference'] . ' marked as ' . $newSt . '.');
        }
    }
    redirect('admin/bookings/index.php');
}

$bookings = mongoFind($pdo, 'bookings', [], ['sort' => ['created_at' => -1]]);
foreach ($bookings as $index => &$booking) {
    $user = mongoOne($pdo, 'users', ['id' => (int)$booking['user_id']]) ?? [];
    $profile = mongoOne($pdo, 'customer_profiles', ['user_id' => (int)$booking['user_id']]) ?? [];
    $car = getCarDocument($pdo, (int)$booking['car_id'], false) ?? [];
    $booking = array_merge($booking, [
        'full_name' => $user['full_name'] ?? '', 'phone' => $user['phone'] ?? '',
        'email' => $user['email'] ?? '', 'cust_address' => $profile['address'] ?? '',
        'car_name' => $car['name'] ?? '', 'registration_number' => $car['registration_number'] ?? '',
        'brand_name' => $car['brand_name'] ?? '',
        'pickup_hub' => mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['pickup_location_id']])['name'] ?? '',
        'dropoff_hub' => mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['dropoff_location_id']])['name'] ?? '',
    ]);
    if ($search !== '' && stripos($booking['booking_reference'] . ' ' . $booking['full_name'], $search) === false && (int)$booking['id'] !== (int)$search) unset($bookings[$index]);
    if ($dateFrom !== '' && substr($booking['pickup_datetime'], 0, 10) < $dateFrom) unset($bookings[$index]);
    if ($statusF !== '' && $booking['booking_status'] !== $statusF) unset($bookings[$index]);
}
unset($booking);
$bookings = array_values($bookings);

$adminPageTitle = 'Booking Management';
require_once __DIR__ . '/../../includes/admin_header.php';
?>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title">Filter &amp; Export Bookings</h3>
    <a href="<?= e(url('admin/bookings/index.php?export=csv')) ?>" class="btn btn-success btn-sm">Export CSV</a>
  </div>
  <form method="GET" class="form-grid-3" style="grid-template-columns:1.5fr 1fr 1fr auto;align-items:end;">
    <div class="form-group" style="margin:0;"><label>Search Customer / Ref / ID</label><input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="DRZ-2026... or Name"></div>
    <div class="form-group" style="margin:0;"><label>Pickup From Date</label><input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>"></div>
    <div class="form-group" style="margin:0;"><label>Status</label>
      <select name="status" class="form-control">
        <option value="">All Statuses</option>
        <?php foreach (['pending','confirmed','active','completed','cancelled','rejected'] as $st): ?>
          <option value="<?= $st ?>" <?= $statusF === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Filter</button>
  </form>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">All Bookings (<?= count($bookings) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>ID / Ref</th><th>Customer</th><th>Vehicle</th><th>Pickup &amp; Drop-off</th><th>Duration &amp; Total</th><th>Payment</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($bookings as $bk): ?>
          <tr>
            <td>#<?= (int)$bk['id'] ?><br><strong><?= e($bk['booking_reference']) ?></strong></td>
            <td><?= e($bk['full_name']) ?><br><small><?= e($bk['phone']) ?> · <?= e($bk['email']) ?></small><?php if (!empty($bk['cust_address'])): ?><br><small style="color:var(--admin-muted);"><?= e($bk['cust_address']) ?></small><?php endif; ?></td>
            <td><?= e($bk['brand_name'] . ' ' . $bk['car_name']) ?><br><small><?= e($bk['registration_number']) ?></small></td>
            <td>
              <small><strong>From:</strong> <?= e(date('d M, H:i', strtotime($bk['pickup_datetime']))) ?> (<?= e($bk['pickup_hub']) ?>)</small><br>
              <small><strong>To:</strong> <?= e(date('d M, H:i', strtotime($bk['return_datetime']))) ?> (<?= e($bk['dropoff_hub']) ?>)</small>
            </td>
            <td><?= e(ucfirst($bk['rental_type'])) ?> (<?= (int)$bk['duration_units'] ?>)<br><strong><?= formatINR($bk['total_payable_amount']) ?></strong></td>
            <td><span class="status-badge status-<?= e($bk['payment_status']) ?>"><?= e($bk['payment_status']) ?></span></td>
            <td><span class="status-badge status-<?= e($bk['booking_status']) ?>"><?= e($bk['booking_status']) ?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;flex-wrap:wrap;">
                <?= csrfField() ?>
                <input type="hidden" name="booking_id" value="<?= (int)$bk['id'] ?>">
                <?php if ($bk['booking_status'] === 'pending'): ?>
                  <button name="new_status" value="confirmed" class="btn btn-success btn-sm">Confirm</button>
                  <button name="new_status" value="rejected" class="btn btn-danger btn-sm">Reject</button>
                <?php elseif ($bk['booking_status'] === 'confirmed'): ?>
                  <button name="new_status" value="active" class="btn btn-primary btn-sm">Mark Picked Up</button>
                  <button name="new_status" value="cancelled" class="btn btn-danger btn-sm">Cancel</button>
                <?php elseif ($bk['booking_status'] === 'active'): ?>
                  <button name="new_status" value="completed" class="btn btn-success btn-sm">Mark Returned</button>
                <?php endif; ?>
                <a href="<?= e(url('invoice.php?booking_id=' . (int)$bk['id'])) ?>" target="_blank" class="btn btn-outline btn-sm">Invoice</a>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
