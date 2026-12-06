<?php
require_once __DIR__ . '/../includes/functions.php';
requireCustomerAuth();

$pdo = getDB();
$payments = mongoFind($pdo, 'payments', ['user_id' => currentCustomerId()], ['sort' => ['created_at' => -1]]);
foreach ($payments as &$payment) {
    $booking = mongoOne($pdo, 'bookings', ['id' => (int)$payment['booking_id']]) ?? [];
    $car = getCarDocument($pdo, (int)($booking['car_id'] ?? 0), false) ?? [];
    $payment['booking_reference'] = $booking['booking_reference'] ?? '';
    $payment['car_name'] = $car['name'] ?? '';
    $payment['brand_name'] = $car['brand_name'] ?? '';
}
unset($payment);

$pageTitle = 'Payment History – DRIVEZY';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="section" style="padding-top:34px;">
  <div class="container">
    <h1 class="section-title" style="margin-bottom:22px;">Payment History</h1>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Transaction ID</th><th>Booking Ref</th><th>Vehicle</th><th>Method</th><th>Amount</th><th>Status</th><th>Refund</th><th>Date</th><th>Receipt</th></tr>
        </thead>
        <tbody>
          <?php if (empty($payments)): ?>
            <tr><td colspan="9" style="text-align:center;padding:30px;color:var(--text-muted);">No payments recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($payments as $p): ?>
              <tr>
                <td><code><?= e($p['transaction_id']) ?></code></td>
                <td><strong><?= e($p['booking_reference']) ?></strong></td>
                <td><?= e($p['brand_name'] . ' ' . $p['car_name']) ?></td>
                <td><?= e(strtoupper($p['payment_method'])) ?></td>
                <td><strong><?= formatINR($p['amount']) ?></strong></td>
                <td><span class="status-badge status-<?= e($p['payment_status']) ?>"><?= e($p['payment_status']) ?></span></td>
                <td><?= $p['refund_status'] !== 'none' ? e(ucfirst($p['refund_status'])) . ' (' . formatINR($p['refund_amount']) . ')' : '—' ?></td>
                <td><?= e(date('d M Y, h:i A', strtotime($p['paid_at'] ?? $p['created_at']))) ?></td>
                <td><a href="<?= e(url('invoice.php?booking_id=' . (int)$p['booking_id'])) ?>" class="btn btn-outline btn-sm">Invoice</a></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
