<?php
require_once __DIR__ . '/includes/functions.php';
requireCustomerAuth();

$pdo = getDB();
$bookingId = (int)($_GET['booking_id'] ?? 0);
$userId = currentCustomerId();

$booking = mongoOne($pdo, 'bookings', ['id' => $bookingId, 'user_id' => $userId]);
if ($booking) {
    $car = getCarDocument($pdo, (int)$booking['car_id'], false);
    $pickupHub = mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['pickup_location_id']]);
    $dropoffHub = mongoOne($pdo, 'rental_locations', ['id' => (int)$booking['dropoff_location_id']]);
    $booking['car_name'] = $car['name'] ?? '';
    $booking['brand_name'] = $car['brand_name'] ?? '';
    $booking['pickup_hub'] = $pickupHub['name'] ?? '';
    $booking['dropoff_hub'] = $dropoffHub['name'] ?? '';
}

if (!$booking) {
    setFlash('error', 'Booking not found.');
    redirect('customer/bookings.php');
}

$pageTitle = 'DEMO Payment Gateway – ' . $booking['booking_reference'];
require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top:36px;">
  <div class="container" style="max-width:780px;">
    <div style="background:#fffbeb;border:2px dashed #f59e0b;border-radius:12px;padding:14px 18px;margin-bottom:22px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
      <div>
        <strong style="color:#b45309;">DEMO MODE PAYMENT GATEWAY</strong>
        <div style="font-size:0.86rem;color:#78350f;">College demonstration simulator. Do NOT enter real card numbers, CVVs, or banking passwords.</div>
      </div>
      <span class="status-badge status-pending">DEMO MODE</span>
    </div>

    <div class="card" style="padding:28px;" id="payment-card">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding-bottom:16px;border-bottom:1px solid var(--border);margin-bottom:20px;">
        <div>
          <div style="font-size:0.82rem;color:var(--text-muted);">Booking Reference</div>
          <h2 style="margin:0;"><?= e($booking['booking_reference']) ?></h2>
          <div style="font-size:0.9rem;color:var(--text-muted);"><?= e($booking['brand_name'] . ' ' . $booking['car_name']) ?> · <?= e($booking['pickup_hub']) ?></div>
        </div>
        <div style="text-align:right;">
          <div style="font-size:0.82rem;color:var(--text-muted);">Total Payable</div>
          <div style="font-size:1.75rem;font-weight:800;color:var(--blue);"><?= formatINR($booking['total_payable_amount']) ?></div>
        </div>
      </div>

      <?php if ($booking['payment_status'] === 'paid'): ?>
        <div style="text-align:center;padding:24px;">
          <h3 style="color:var(--success);margin-top:0;">Payment Already Completed!</h3>
          <p>Your booking is confirmed.</p>
          <a href="<?= e(url('invoice.php?booking_id=' . $bookingId)) ?>" class="btn btn-primary">View / Download Invoice</a>
          <a href="<?= e(url('customer/bookings.php')) ?>" class="btn btn-outline">My Bookings</a>
        </div>
      <?php else: ?>
        <form id="demo-payment-form">
          <?= csrfField() ?>
          <input type="hidden" name="booking_id" value="<?= (int)$bookingId ?>">
          <input type="hidden" name="simulate_outcome" id="simulate_outcome" value="success">

          <h4 style="margin:0 0 12px;">Select Simulated Payment Method</h4>
          <div class="grid-2" style="gap:12px;margin-bottom:20px;">
            <label class="card" style="padding:14px;cursor:pointer;display:flex;align-items:center;gap:10px;">
              <input type="radio" name="payment_method" value="upi" checked>
              <div><strong>UPI (Demo)</strong><br><small style="color:var(--text-muted);">GPay / PhonePe / Paytm simulation</small></div>
            </label>
            <label class="card" style="padding:14px;cursor:pointer;display:flex;align-items:center;gap:10px;">
              <input type="radio" name="payment_method" value="card">
              <div><strong>Debit / Credit Card (Demo)</strong><br><small style="color:var(--text-muted);">No real card details collected</small></div>
            </label>
            <label class="card" style="padding:14px;cursor:pointer;display:flex;align-items:center;gap:10px;">
              <input type="radio" name="payment_method" value="netbanking">
              <div><strong>Net Banking (Demo)</strong><br><small style="color:var(--text-muted);">Simulated Indian bank portal</small></div>
            </label>
            <label class="card" style="padding:14px;cursor:pointer;display:flex;align-items:center;gap:10px;">
              <input type="radio" name="payment_method" value="cash_on_pickup">
              <div><strong>Cash on Pickup (Demo)</strong><br><small style="color:var(--text-muted);">Pay at hub during vehicle handover</small></div>
            </label>
          </div>

          <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <button type="button" class="btn btn-primary btn-lg" style="flex:1;" onclick="submitDemoPay('success')">
              Simulate Successful Payment
            </button>
            <button type="button" class="btn btn-danger btn-lg" style="flex:1;" onclick="submitDemoPay('failed')">
              Simulate Failed Payment
            </button>
          </div>
        </form>

        <div id="payment-result" style="display:none;margin-top:22px;padding:22px;border-radius:10px;"></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<script>
async function submitDemoPay(outcome) {
  document.getElementById('simulate_outcome').value = outcome;
  const form = document.getElementById('demo-payment-form');
  const box = document.getElementById('payment-result');
  const res = await fetch(<?= json_encode(url('api/payments.php')) ?>, {
    method: 'POST',
    body: new FormData(form)
  });
  const data = await res.json();
  box.style.display = 'block';

  if (data.success) {
    form.style.display = 'none';
    box.style.background = '#dcfce7';
    box.style.color = '#166534';
    box.innerHTML = `
      <h3 style="margin-top:0;">✓ Payment Successful (DEMO MODE)</h3>
      <p><strong>Transaction ID:</strong> ${data.transaction_id}<br>
         <strong>Booking Reference:</strong> ${data.booking_reference}<br>
         <strong>Invoice Number:</strong> ${data.invoice_number}</p>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
        <a href="<?= e(url('invoice.php?booking_id=' . $bookingId)) ?>" class="btn btn-primary">Download / Print Receipt</a>
        <a href="<?= e(url('customer/bookings.php')) ?>" class="btn btn-outline">Go to My Bookings</a>
      </div>
    `;
    showToast('Payment confirmed!', 'success');
  } else {
    box.style.background = '#fee2e2';
    box.style.color = '#991b1b';
    box.innerHTML = `
      <h3 style="margin-top:0;">✕ Payment Failed (DEMO MODE)</h3>
      <p><strong>Transaction ID:</strong> ${data.transaction_id || 'N/A'}<br>${data.message}</p>
      <p style="font-size:0.85rem;margin:0;">You may retry using any payment method above.</p>
    `;
    showToast('Simulated payment failed.', 'error');
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
