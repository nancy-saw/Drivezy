<?php
require_once __DIR__ . '/includes/functions.php';

if (!isCustomerLoggedIn() && !isAdminLoggedIn()) {
    requireCustomerAuth();
}

$pdo = getDB();
$bookingId = (int)($_GET['booking_id'] ?? 0);

$inv = mongoOne($pdo, 'bookings', ['id' => $bookingId]);
if ($inv) {
    $user = mongoOne($pdo, 'users', ['id' => (int)$inv['user_id']]) ?? [];
    $profile = mongoOne($pdo, 'customer_profiles', ['user_id' => (int)$inv['user_id']]) ?? [];
    $car = getCarDocument($pdo, (int)$inv['car_id'], false) ?? [];
    $pickupHub = mongoOne($pdo, 'rental_locations', ['id' => (int)$inv['pickup_location_id']]) ?? [];
    $dropoffHub = mongoOne($pdo, 'rental_locations', ['id' => (int)$inv['dropoff_location_id']]) ?? [];
    $invoice = mongoOne($pdo, 'invoices', ['booking_id' => $bookingId]) ?? [];
    $payment = isset($invoice['payment_id']) ? (mongoOne($pdo, 'payments', ['id' => (int)$invoice['payment_id']]) ?? []) : [];
    $inv = array_merge($inv, $user, $profile, [
        'car_name' => $car['name'] ?? '', 'registration_number' => $car['registration_number'] ?? '',
        'brand_name' => $car['brand_name'] ?? '', 'pickup_hub' => $pickupHub['name'] ?? '',
        'dropoff_hub' => $dropoffHub['name'] ?? '', 'invoice_number' => $invoice['invoice_number'] ?? null,
        'issued_at' => $invoice['issued_at'] ?? null, 'transaction_id' => $payment['transaction_id'] ?? null,
        'payment_method' => $payment['payment_method'] ?? null, 'txn_status' => $payment['payment_status'] ?? null,
        'paid_at' => $payment['paid_at'] ?? null,
    ]);
}

if (!$inv || (!isAdminLoggedIn() && (int)$inv['user_id'] !== currentCustomerId())) {
    http_response_code(403);
    die('Invoice not found or access denied.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Invoice <?= e($inv['invoice_number'] ?? $inv['booking_reference']) ?> – DRIVEZY</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; background: #f1f5f9; margin: 0; padding: 30px; color: #0f172a; }
    .inv-box { max-width: 780px; margin: 0 auto; background: #fff; padding: 36px; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
    .top { display: flex; justify-content: space-between; border-bottom: 2px solid #e2e8f0; padding-bottom: 20px; margin-bottom: 24px; }
    table { width: 100%; border-collapse: collapse; margin: 20px 0; }
    th, td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
    th { background: #f8fafc; font-size: 13px; text-transform: uppercase; }
    .right { text-align: right; }
    .actions { max-width: 780px; margin: 0 auto 16px; display: flex; justify-content: space-between; }
    .btn { padding: 9px 16px; border-radius: 8px; text-decoration: none; font-weight: 600; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; cursor: pointer; }
    .btn-primary { background: #2563eb; color: #fff; border-color: #2563eb; }
    @media print { .actions { display: none; } body { background: #fff; padding: 0; } .inv-box { box-shadow: none; } }
  </style>
</head>
<body>
  <div class="actions">
    <a href="javascript:history.back()" class="btn">&larr; Back</a>
    <button onclick="window.print()" class="btn btn-primary">Print / Save as PDF</button>
  </div>
  <div class="inv-box">
    <div class="top">
      <div>
        <h1 style="margin:0;color:#0f172a;">DRIVEZY</h1>
        <div style="font-size:13px;color:#64748b;">Smart Car Rental &amp; Fleet Management<br>Indiranagar, Bengaluru 560038 · support@drivezy.in</div>
      </div>
      <div class="right">
        <div style="font-size:12px;color:#64748b;">INVOICE / RECEIPT</div>
        <strong style="font-size:18px;"><?= e($inv['invoice_number'] ?? ('INV-' . $inv['booking_reference'])) ?></strong><br>
        <small>Booking Ref: <?= e($inv['booking_reference']) ?></small><br>
        <small>Date: <?= e(date('d M Y', strtotime($inv['issued_at'] ?? $inv['created_at']))) ?></small>
      </div>
    </div>

    <div style="display:flex;justify-content:space-between;gap:20px;margin-bottom:24px;font-size:14px;">
      <div>
        <strong>Billed To:</strong><br>
        <?= e($inv['full_name']) ?><br>
        <?= e($inv['email']) ?> · <?= e($inv['phone']) ?><br>
        <?= e(trim(($inv['address'] ?? '') . ', ' . ($inv['city'] ?? '') . ' ' . ($inv['pin_code'] ?? ''), ', ')) ?>
      </div>
      <div class="right">
        <strong>Vehicle &amp; Trip:</strong><br>
        <?= e($inv['brand_name'] . ' ' . $inv['car_name']) ?> (<?= e($inv['registration_number']) ?>)<br>
        Pickup: <?= e($inv['pickup_hub']) ?> (<?= e(date('d M Y, h:i A', strtotime($inv['pickup_datetime']))) ?>)<br>
        Return: <?= e($inv['dropoff_hub']) ?> (<?= e(date('d M Y, h:i A', strtotime($inv['return_datetime']))) ?>)
      </div>
    </div>

    <table>
      <thead>
        <tr><th>Description</th><th class="right">Amount (INR)</th></tr>
      </thead>
      <tbody>
        <tr><td>Base Rental (<?= e(ucfirst($inv['rental_type'])) ?> · <?= (int)$inv['duration_units'] ?> unit(s))</td><td class="right"><?= formatINR($inv['base_amount']) ?></td></tr>
        <tr><td>Vehicle Discount</td><td class="right">-<?= formatINR($inv['discount_amount']) ?></td></tr>
        <tr><td>Coupon Discount</td><td class="right">-<?= formatINR($inv['coupon_discount_amount']) ?></td></tr>
        <tr><td>GST / Taxes</td><td class="right"><?= formatINR($inv['tax_amount']) ?></td></tr>
        <tr><td>Refundable Security Deposit</td><td class="right"><?= formatINR($inv['security_deposit']) ?></td></tr>
        <tr><th>Grand Total</th><th class="right"><?= formatINR($inv['total_payable_amount']) ?></th></tr>
      </tbody>
    </table>

    <div style="font-size:13px;color:#475569;background:#f8fafc;padding:12px 16px;border-radius:8px;">
      <strong>Payment Mode:</strong> <?= e(strtoupper($inv['payment_method'] ?? $inv['payment_status'])) ?> (DEMO MODE) ·
      <strong>Transaction ID:</strong> <?= e($inv['transaction_id'] ?? 'N/A') ?> ·
      <strong>Booking Status:</strong> <?= e(strtoupper($inv['booking_status'])) ?>
    </div>
  </div>
</body>
</html>
