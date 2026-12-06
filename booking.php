<?php
require_once __DIR__ . '/includes/functions.php';
requireCustomerAuth();

$pdo = getDB();
$carId = (int)($_GET['car_id'] ?? 0);

$car = getCarDocument($pdo, $carId, false);
if ($car && $car['status'] === 'inactive') $car = null;

if (!$car) {
    setFlash('error', 'Please select a valid vehicle to book.');
    redirect('cars.php');
}

$locations = mongoFind($pdo, 'rental_locations', ['is_active' => 1], ['sort' => ['city' => 1, 'name' => 1]]);

$defaultPickup = $_GET['pickup_datetime'] ?? (($_GET['pickup_date'] ?? date('Y-m-d', strtotime('+1 day'))) . 'T' . ($_GET['pickup_time'] ?? '09:00'));
$defaultReturn = $_GET['return_datetime'] ?? (($_GET['return_date'] ?? date('Y-m-d', strtotime('+3 days'))) . 'T' . ($_GET['return_time'] ?? '09:00'));
$defaultRental = $_GET['rental_type'] ?? 'daily';
$defaultCoupon = $_GET['coupon_code'] ?? '';

$pageTitle = 'Confirm Booking – ' . $car['brand_name'] . ' ' . $car['name'];
require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top:36px;">
  <div class="container" style="max-width:1020px;">
    <span class="section-badge">Step 1 of 2 · Reservation</span>
    <h1 class="section-title" style="margin-bottom:24px;">Confirm Your Booking</h1>

    <div class="grid-2" style="grid-template-columns:1.15fr 0.85fr;gap:28px;align-items:start;">
      <div class="card" style="padding:26px;">
        <form id="booking-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="create">
          <input type="hidden" name="car_id" value="<?= (int)$car['id'] ?>">

          <div class="form-grid-2">
            <div class="form-group">
              <label>Pickup Location</label>
              <select name="pickup_location_id" class="form-control" required>
                <?php foreach ($locations as $loc): ?>
                  <option value="<?= (int)$loc['id'] ?>" <?= (int)$car['location_id'] === (int)$loc['id'] ? 'selected' : '' ?>>
                    <?= e($loc['name']) ?> (<?= e($loc['city']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Drop-off Location</label>
              <select name="dropoff_location_id" class="form-control" required>
                <?php foreach ($locations as $loc): ?>
                  <option value="<?= (int)$loc['id'] ?>" <?= (int)$car['location_id'] === (int)$loc['id'] ? 'selected' : '' ?>>
                    <?= e($loc['name']) ?> (<?= e($loc['city']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-group">
            <label>Rental Duration Plan</label>
            <select name="rental_type" id="bk_rental_type" class="form-control">
              <option value="hourly" <?= $defaultRental === 'hourly' ? 'selected' : '' ?>>Hourly (<?= formatINRCompact($car['hourly_rate']) ?>/hr)</option>
              <option value="daily" <?= $defaultRental === 'daily' ? 'selected' : '' ?>>Daily (<?= formatINRCompact($car['daily_rate']) ?>/day)</option>
              <option value="weekly" <?= $defaultRental === 'weekly' ? 'selected' : '' ?>>Weekly (<?= formatINRCompact($car['weekly_rate']) ?>/wk)</option>
            </select>
          </div>

          <div class="form-grid-2">
            <div class="form-group">
              <label>Pickup Date &amp; Time</label>
              <input type="datetime-local" id="bk_pickup" name="pickup_datetime" class="form-control" value="<?= e($defaultPickup) ?>" required>
            </div>
            <div class="form-group">
              <label>Return Date &amp; Time</label>
              <input type="datetime-local" id="bk_return" name="return_datetime" class="form-control" value="<?= e($defaultReturn) ?>" required>
            </div>
          </div>

          <div class="form-group">
            <label>Apply Coupon Code</label>
            <div style="display:flex;gap:10px;">
              <input type="text" id="bk_coupon" name="coupon_code" class="form-control" placeholder="e.g. DRIVEZY10" value="<?= e($defaultCoupon) ?>">
              <button type="button" id="apply-coupon-btn" class="btn btn-outline">Apply</button>
            </div>
            <small id="coupon-feedback" style="display:block;margin-top:6px;color:var(--text-muted);"></small>
          </div>

          <div class="form-group">
            <label>Special Notes (Optional)</label>
            <textarea name="notes" class="form-control" rows="2" placeholder="Child seat, airport terminal arrival time, etc."></textarea>
          </div>

          <button type="submit" id="confirm-booking-btn" class="btn btn-primary btn-lg btn-block">
            Confirm Booking &amp; Proceed to Payment
          </button>
        </form>
      </div>

      <aside class="card" style="padding:24px;">
        <div style="display:flex;gap:14px;align-items:center;margin-bottom:16px;padding-bottom:16px;border-bottom:1px solid var(--border);">
          <img src="<?= e(asset($car['image_path'] ?: 'assets/images/cars/default-car.svg')) ?>" alt="<?= e($car['name']) ?>" style="width:100px;height:62px;object-fit:cover;border-radius:8px;">
          <div>
            <div style="font-size:0.8rem;color:var(--text-muted);"><?= e($car['brand_name'] . ' · ' . $car['category_name']) ?></div>
            <div style="font-weight:800;font-size:1.1rem;"><?= e($car['name']) ?></div>
            <div style="font-size:0.82rem;color:var(--text-muted);"><?= e($car['fuel_type'] . ' · ' . $car['transmission'] . ' · ' . $car['seating_capacity'] . ' Seats') ?></div>
          </div>
        </div>

        <div id="bk-avail-box" style="padding:10px 12px;border-radius:8px;font-size:0.85rem;font-weight:600;margin-bottom:14px;background:#f1f5f9;">
          Checking availability...
        </div>

        <h4 style="margin:0 0 12px;">Complete Price Breakdown</h4>
        <div style="font-size:0.9rem;">
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span>Duration</span><strong id="bk-dur">-</strong></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span>Base Rental</span><span id="bk-base">-</span></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;color:var(--success);"><span>Vehicle Discount (<?= (float)$car['discount_percentage'] ?>%)</span><span id="bk-disc">-</span></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;color:var(--success);"><span>Coupon Savings</span><span id="bk-coup">-</span></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:8px;"><span>GST (<?= (float)$car['tax_percentage'] ?>%)</span><span id="bk-tax">-</span></div>
          <div style="display:flex;justify-content:space-between;margin-bottom:12px;"><span>Refundable Security Deposit</span><span id="bk-dep">-</span></div>
          <div style="display:flex;justify-content:space-between;padding-top:12px;border-top:2px solid var(--border);font-size:1.15rem;font-weight:800;color:var(--navy);">
            <span>Total Payable</span><span id="bk-tot">-</span>
          </div>
        </div>
      </aside>
    </div>
  </div>
</section>

<script>
(function() {
  const carId = <?= (int)$car['id'] ?>;
  const apiUrl = <?= json_encode(url('api/bookings.php')) ?>;
  const fmt = (n) => '₹' + Number(n).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

  async function refreshPrice() {
    const qs = new URLSearchParams({
      action: 'calculate',
      car_id: carId,
      rental_type: document.getElementById('bk_rental_type').value,
      pickup_datetime: document.getElementById('bk_pickup').value,
      return_datetime: document.getElementById('bk_return').value,
      coupon_code: document.getElementById('bk_coupon').value
    });
    const availBox = document.getElementById('bk-avail-box');
    const submitBtn = document.getElementById('confirm-booking-btn');
    const fb = document.getElementById('coupon-feedback');

    const res = await fetch(apiUrl + '?' + qs.toString());
    const data = await res.json();
    if (!data.success) {
      availBox.style.background = '#fee2e2'; availBox.style.color = '#991b1b';
      availBox.textContent = data.message;
      submitBtn.disabled = true;
      return;
    }

    document.getElementById('bk-dur').textContent = data.duration_label;
    document.getElementById('bk-base').textContent = fmt(data.base_amount);
    document.getElementById('bk-disc').textContent = '-' + fmt(data.discount_amount);
    document.getElementById('bk-coup').textContent = '-' + fmt(data.coupon_discount_amount);
    document.getElementById('bk-tax').textContent = fmt(data.tax_amount);
    document.getElementById('bk-dep').textContent = fmt(data.security_deposit);
    document.getElementById('bk-tot').textContent = fmt(data.total_payable_amount);

    if (data.coupon_message) {
      fb.textContent = data.coupon_message;
      fb.style.color = data.coupon_discount_amount > 0 ? '#16a34a' : '#dc2626';
    } else {
      fb.textContent = '';
    }

    if (data.available) {
      availBox.style.background = '#dcfce7'; availBox.style.color = '#166534';
      availBox.textContent = '✓ Vehicle is available for this window';
      submitBtn.disabled = false;
    } else {
      availBox.style.background = '#fee2e2'; availBox.style.color = '#991b1b';
      availBox.textContent = '✕ ' + data.availability_reason;
      submitBtn.disabled = true;
    }
  }

  ['bk_rental_type', 'bk_pickup', 'bk_return'].forEach(id => {
    document.getElementById(id).addEventListener('change', refreshPrice);
  });
  document.getElementById('apply-coupon-btn').addEventListener('click', refreshPrice);

  document.getElementById('booking-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('confirm-booking-btn');
    btn.disabled = true;
    btn.textContent = 'Creating Reservation...';
    try {
      const res = await fetch(apiUrl, { method: 'POST', body: new FormData(e.target) });
      const data = await res.json();
      if (data.success) {
        showToast('Booking ' + data.booking_reference + ' created! Redirecting to payment...', 'success');
        setTimeout(() => { window.location.href = data.redirect_url; }, 600);
      } else {
        showToast(data.message || 'Booking failed.', 'error');
        btn.disabled = false;
        btn.textContent = 'Confirm Booking & Proceed to Payment';
      }
    } catch (err) {
      showToast('Network error while creating booking.', 'error');
      btn.disabled = false;
    }
  });

  refreshPrice();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
