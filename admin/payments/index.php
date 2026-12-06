<?php
require_once __DIR__ . '/../../includes/functions.php';
requireAdminAuth();

$pdo = getDB();
$statusF = $_GET['status'] ?? '';
$methodF = $_GET['method'] ?? '';

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="drivezy_payments_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Transaction ID', 'Booking Ref', 'Customer', 'Amount INR', 'Method', 'Status', 'Refund Status', 'Refund Amount', 'Date']);
    foreach (mongoFind($pdo, 'payments', [], ['sort' => ['id' => -1]]) as $payment) {
        fputcsv($out, [
            $payment['transaction_id'], mongoOne($pdo, 'bookings', ['id' => (int)$payment['booking_id']])['booking_reference'] ?? '',
            mongoOne($pdo, 'users', ['id' => (int)$payment['user_id']])['full_name'] ?? '',
            $payment['amount'], $payment['payment_method'], $payment['payment_status'],
            $payment['refund_status'] ?? 'none', $payment['refund_amount'] ?? 0, $payment['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['refund_payment_id'])) {
    requireCsrfOrAbort();
    $pid = (int)$_POST['refund_payment_id'];
    $pay = mongoOne($pdo, 'payments', ['id' => $pid, 'payment_status' => 'success']);
    if ($pay) {
        mongoUpdate($pdo, 'payments', ['id' => $pid], [
            'payment_status' => 'refunded', 'refund_status' => 'processed',
            'refund_amount' => $pay['amount'], 'refund_date' => date('Y-m-d H:i:s'),
        ]);
        mongoUpdate($pdo, 'bookings', ['id' => (int)$pay['booking_id']], ['payment_status' => 'refunded']);
        setFlash('success', 'Demo refund processed for ' . $pay['transaction_id']);
    }
    redirect('admin/payments/index.php');
}

$filter = [];
if ($statusF !== '') $filter['payment_status'] = $statusF;
if ($methodF !== '') $filter['payment_method'] = $methodF;
$payments = mongoFind($pdo, 'payments', $filter, ['sort' => ['created_at' => -1]]);
foreach ($payments as &$payment) {
    $payment['booking_reference'] = mongoOne($pdo, 'bookings', ['id' => (int)$payment['booking_id']])['booking_reference'] ?? '';
    $payment['full_name'] = mongoOne($pdo, 'users', ['id' => (int)$payment['user_id']])['full_name'] ?? '';
    $payment['refund_status'] = $payment['refund_status'] ?? 'none';
    $payment['refund_amount'] = $payment['refund_amount'] ?? 0;
}
unset($payment);

$adminPageTitle = 'Payment & Refund Management';
require_once __DIR__ . '/../../includes/admin_header.php';
?>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title">Filter Transactions</h3>
    <a href="<?= e(url('admin/payments/index.php?export=csv')) ?>" class="btn btn-success btn-sm">Export Transactions CSV</a>
  </div>
  <form method="GET" class="form-grid-3" style="grid-template-columns:1fr 1fr auto;align-items:end;">
    <div class="form-group" style="margin:0;"><label>Payment Status</label>
      <select name="status" class="form-control">
        <option value="">All</option>
        <?php foreach (['success','pending','failed','refunded'] as $s): ?><option value="<?= $s ?>" <?= $statusF === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="margin:0;"><label>Payment Method</label>
      <select name="method" class="form-control">
        <option value="">All</option>
        <?php foreach (['upi','card','netbanking','cash_on_pickup'] as $m): ?><option value="<?= $m ?>" <?= $methodF === $m ? 'selected' : '' ?>><?= strtoupper($m) ?></option><?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">Filter</button>
  </form>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">All Transactions (<?= count($payments) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Transaction ID</th><th>Booking Ref</th><th>Customer</th><th>Amount</th><th>Method</th><th>Status</th><th>Refund</th><th>Date</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
          <tr>
            <td><code><?= e($p['transaction_id']) ?></code></td>
            <td><strong><?= e($p['booking_reference']) ?></strong></td>
            <td><?= e($p['full_name']) ?></td>
            <td><strong><?= formatINR($p['amount']) ?></strong></td>
            <td><?= e(strtoupper($p['payment_method'])) ?></td>
            <td><span class="status-badge status-<?= e($p['payment_status']) ?>"><?= e($p['payment_status']) ?></span></td>
            <td><?= $p['refund_status'] !== 'none' ? e(ucfirst($p['refund_status'])) . ' (' . formatINR($p['refund_amount']) . ')' : '—' ?></td>
            <td><?= e(date('d M Y, H:i', strtotime($p['paid_at'] ?? $p['created_at']))) ?></td>
            <td>
              <?php if ($p['payment_status'] === 'success'): ?>
                <form method="POST" onsubmit="return confirm('Record demo refund for <?= e($p['transaction_id']) ?>?');">
                  <?= csrfField() ?>
                  <input type="hidden" name="refund_payment_id" value="<?= (int)$p['id'] ?>">
                  <button type="submit" class="btn btn-warning btn-sm">Demo Refund</button>
                </form>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
