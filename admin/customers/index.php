<?php
$adminPageTitle = 'Customer & Licence Management';
require_once __DIR__ . '/../../includes/admin_header.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $custId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($action === 'verify_licence') {
        $status = $_POST['licence_status'] === 'verified' ? 'verified' : 'rejected';
        mongoUpdate($pdo, 'customer_profiles', ['user_id' => $custId], [
            'licence_verification_status' => $status, 'verified_by_admin_id' => currentAdminId(),
            'verified_at' => date('Y-m-d H:i:s'),
        ]);
        setFlash('success', 'Customer driving licence marked as ' . $status . '.');
    } elseif ($action === 'toggle_status') {
        $newStatus = $_POST['new_status'] === 'active' ? 'active' : 'inactive';
        mongoUpdate($pdo, 'users', ['id' => $custId], ['status' => $newStatus]);
        setFlash('info', 'Customer account status updated to ' . $newStatus . '.');
    }
    redirect('admin/customers/index.php');
}

$viewCustomer = null;
$custBookings = [];
$custPayments = [];
if (isset($_GET['view'])) {
    $vid = (int)$_GET['view'];
    $viewCustomer = array_merge(
        mongoOne($pdo, 'users', ['id' => $vid]) ?? [],
        mongoOne($pdo, 'customer_profiles', ['user_id' => $vid]) ?? []
    );
    if (!$viewCustomer) $viewCustomer = null;
    if ($viewCustomer) {
        $custBookings = mongoFind($pdo, 'bookings', ['user_id' => $vid], ['sort' => ['created_at' => -1]]);
        foreach ($custBookings as &$booking) $booking['car_name'] = mongoOne($pdo, 'cars', ['id' => (int)$booking['car_id']])['name'] ?? '';
        unset($booking);
        $custPayments = mongoFind($pdo, 'payments', ['user_id' => $vid], ['sort' => ['created_at' => -1]]);
        foreach ($custPayments as &$payment) $payment['booking_reference'] = mongoOne($pdo, 'bookings', ['id' => (int)$payment['booking_id']])['booking_reference'] ?? '';
        unset($payment);
    }
}

$customers = mongoFind($pdo, 'users', [], ['sort' => ['id' => -1]]);
foreach ($customers as &$customer) {
    $customer = array_merge($customer, mongoOne($pdo, 'customer_profiles', ['user_id' => (int)$customer['id']]) ?? []);
    $customer['total_bookings'] = $pdo->selectCollection('bookings')->countDocuments(['user_id' => (int)$customer['id']]);
}
unset($customer);
?>

<?php if ($viewCustomer): ?>
  <div class="panel">
    <div class="panel-header">
      <h3 class="panel-title">Customer Profile: <?= e($viewCustomer['full_name']) ?></h3>
      <a href="<?= e(url('admin/customers/index.php')) ?>" class="btn btn-outline btn-sm">Close</a>
    </div>
    <p style="font-size:0.9rem;">
      <strong>Email:</strong> <?= e($viewCustomer['email']) ?> · <strong>Phone:</strong> <?= e($viewCustomer['phone']) ?><br>
      <strong>Address:</strong> <?= e(($viewCustomer['address'] ?? '-') . ', ' . ($viewCustomer['city'] ?? '') . ', ' . ($viewCustomer['state'] ?? '') . ' ' . ($viewCustomer['pin_code'] ?? '')) ?><br>
      <strong>Licence:</strong> <?= e($viewCustomer['driving_licence_number'] ?? 'Not provided') ?>
      <?php if (!empty($viewCustomer['driving_licence_doc_path'])): ?>
        · <a href="<?= e(url('secure_licence.php?file=' . rawurlencode(basename($viewCustomer['driving_licence_doc_path'])))) ?>" style="color:var(--admin-primary);font-weight:600;">Download Licence Document</a>
      <?php endif; ?>
    </p>
    <div class="form-grid-2">
      <div>
        <h4>Booking History (<?= count($custBookings) ?>)</h4>
        <table class="data-table">
          <thead><tr><th>Ref</th><th>Car</th><th>Total</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($custBookings as $cb): ?>
              <tr><td><?= e($cb['booking_reference']) ?></td><td><?= e($cb['car_name']) ?></td><td><?= formatINR($cb['total_payable_amount']) ?></td><td><span class="status-badge status-<?= e($cb['booking_status']) ?>"><?= e($cb['booking_status']) ?></span></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div>
        <h4>Payment History (<?= count($custPayments) ?>)</h4>
        <table class="data-table">
          <thead><tr><th>Txn ID</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($custPayments as $cp): ?>
              <tr><td><code><?= e($cp['transaction_id']) ?></code></td><td><?= e(strtoupper($cp['payment_method'])) ?></td><td><?= formatINR($cp['amount']) ?></td><td><span class="status-badge status-<?= e($cp['payment_status']) ?>"><?= e($cp['payment_status']) ?></span></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">Registered Customers (<?= count($customers) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>ID</th><th>Name &amp; Contact</th><th>City / PIN</th><th>Driving Licence</th><th>Bookings</th><th>Account</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($customers as $c): ?>
          <tr>
            <td>#<?= (int)$c['id'] ?></td>
            <td><strong><?= e($c['full_name']) ?></strong><br><small><?= e($c['email']) ?> · <?= e($c['phone']) ?></small></td>
            <td><?= e(($c['city'] ?? '-') . ', ' . ($c['state'] ?? '')) ?><br><small><?= e($c['pin_code'] ?? '') ?></small></td>
            <td>
              <code><?= e($c['driving_licence_number'] ?? 'N/A') ?></code><br>
              <span class="status-badge status-<?= e($c['licence_verification_status'] ?? 'pending') ?>"><?= e($c['licence_verification_status'] ?? 'pending') ?></span>
            </td>
            <td><strong><?= (int)$c['total_bookings'] ?></strong></td>
            <td><span class="status-badge status-<?= e($c['status']) ?>"><?= e($c['status']) ?></span></td>
            <td>
              <div style="display:flex;gap:5px;flex-wrap:wrap;">
                <a href="<?= e(url('admin/customers/index.php?view=' . (int)$c['id'])) ?>" class="btn btn-outline btn-sm">Profile</a>
                <?php if (($c['licence_verification_status'] ?? 'pending') !== 'verified'): ?>
                  <form method="POST" style="display:inline;">
                    <?= csrfField() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                    <input type="hidden" name="action" value="verify_licence">
                    <button name="licence_status" value="verified" class="btn btn-success btn-sm">Verify DL</button>
                    <button name="licence_status" value="rejected" class="btn btn-danger btn-sm">Reject DL</button>
                  </form>
                <?php endif; ?>
                <form method="POST" style="display:inline;">
                  <?= csrfField() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                  <input type="hidden" name="action" value="toggle_status">
                  <button name="new_status" value="<?= $c['status'] === 'active' ? 'inactive' : 'active' ?>" class="btn btn-outline btn-sm">
                    <?= $c['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
