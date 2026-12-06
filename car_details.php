<?php
require_once __DIR__ . '/includes/functions.php';

$pdo = getDB();
$carId = (int)($_GET['id'] ?? 0);

$car = getCarDocument($pdo, $carId);
if ($car && $car['status'] === 'inactive') $car = null;

if (!$car) {
    setFlash('error', 'Vehicle not found.');
    redirect('cars.php');
}

// Handle new review submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    requireCustomerAuth();
    requireCsrfOrAbort();
    $rating  = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $title   = trim($_POST['title'] ?? '');
    $comment = trim($_POST['comment'] ?? '');
    if (strlen($comment) >= 5) {
        mongoInsert($pdo, 'reviews', [
            'car_id' => $carId,
            'user_id' => currentCustomerId(),
            'rating' => $rating,
            'title' => $title ?: 'Customer Review',
            'comment' => $comment,
            'is_approved' => 1,
        ]);
        setFlash('success', 'Thank you! Your review has been published.');
        redirect('car_details.php?id=' . $carId . '#reviews');
    } else {
        setFlash('error', 'Please enter a review comment (at least 5 characters).');
    }
}

$images = mongoFind($pdo, 'car_images', ['car_id' => $carId], ['sort' => ['is_primary' => -1, 'sort_order' => 1]]);
if (empty($images)) {
    $images = [['image_path' => 'assets/images/cars/default-car.svg']];
}

// Upcoming booked windows so customer can see occupied dates
$bookedSlots = mongoFind($pdo, 'bookings', [
    'car_id' => $carId,
    'booking_status' => ['$in' => ['confirmed', 'active']],
    'return_datetime' => ['$gte' => date('Y-m-d H:i:s')],
], ['sort' => ['pickup_datetime' => 1], 'limit' => 6, 'projection' => ['pickup_datetime' => 1, 'return_datetime' => 1, 'booking_status' => 1]]);

// Reviews
$reviews = mongoFind($pdo, 'reviews', ['car_id' => $carId, 'is_approved' => 1], ['sort' => ['created_at' => -1]]);
foreach ($reviews as &$review) {
    $review['full_name'] = mongoOne($pdo, 'users', ['id' => (int)$review['user_id']])['full_name'] ?? 'Customer';
}
unset($review);
$avgRating = count($reviews) ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 5.0;

// Similar vehicles
$similarCars = [];
foreach (mongoFind($pdo, 'cars', ['category_id' => (int)$car['category_id'], 'id' => ['$ne' => $carId], 'status' => ['$ne' => 'inactive']], ['sort' => ['popularity_score' => -1], 'limit' => 3]) as $similar) {
    $similarCars[] = getCarDocument($pdo, (int)$similar['id'], false);
}

$features = json_decode($car['features_json'] ?? '[]', true) ?: [];
$defaultPickup = ($_GET['pickup_date'] ?? date('Y-m-d', strtotime('+1 day'))) . 'T' . ($_GET['pickup_time'] ?? '09:00');
$defaultReturn = ($_GET['return_date'] ?? date('Y-m-d', strtotime('+3 days'))) . 'T' . ($_GET['return_time'] ?? '09:00');

$pageTitle = $car['brand_name'] . ' ' . $car['name'] . ' – DRIVEZY';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top:32px;">
  <div class="container">
    <div style="margin-bottom:18px;font-size:0.9rem;color:var(--text-muted);">
      <a href="<?= e(url('index.php')) ?>">Home</a> / <a href="<?= e(url('cars.php')) ?>">Cars</a> / <strong><?= e($car['brand_name'] . ' ' . $car['name']) ?></strong>
    </div>

    <div class="grid-2" style="grid-template-columns:1.25fr 0.75fr;gap:30px;align-items:start;">
      <!-- Left: Images & Specs -->
      <div>
        <div class="card" style="padding:16px;margin-bottom:24px;">
          <img id="main-car-img" src="<?= e(asset($images[0]['image_path'])) ?>" alt="<?= e($car['name']) ?>" style="width:100%;border-radius:10px;aspect-ratio:16/9;object-fit:cover;">
          <?php if (count($images) > 1): ?>
            <div style="display:flex;gap:10px;margin-top:12px;overflow-x:auto;">
              <?php foreach ($images as $img): ?>
                <img src="<?= e(asset($img['image_path'])) ?>" alt="Thumb" onclick="document.getElementById('main-car-img').src=this.src" style="width:96px;height:60px;object-fit:cover;border-radius:8px;cursor:pointer;border:2px solid var(--border);">
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="card" style="padding:26px;margin-bottom:24px;">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
            <span class="section-badge <?= $car['collection_type'] === 'premium' ? 'gold' : '' ?>" style="margin:0;"><?= e($car['category_name']) ?></span>
            <span class="status-badge status-<?= e($car['status']) ?>"><?= e($car['status']) ?></span>
          </div>
          <h1 style="margin:0 0 8px;font-size:1.9rem;"><?= e($car['brand_name'] . ' ' . $car['name']) ?> <span style="font-weight:500;color:var(--text-muted);font-size:1.1rem;">(<?= (int)$car['model_year'] ?>)</span></h1>
          <p style="margin:0 0 18px;color:var(--text-muted);"><?= e($car['description']) ?></p>

          <div class="grid-4" style="gap:12px;margin-bottom:20px;">
            <div style="background:#f8fafc;padding:12px;border-radius:8px;"><small style="color:var(--text-muted);">Fuel</small><div style="font-weight:700;"><?= e($car['fuel_type']) ?></div></div>
            <div style="background:#f8fafc;padding:12px;border-radius:8px;"><small style="color:var(--text-muted);">Transmission</small><div style="font-weight:700;"><?= e($car['transmission']) ?></div></div>
            <div style="background:#f8fafc;padding:12px;border-radius:8px;"><small style="color:var(--text-muted);">Seating</small><div style="font-weight:700;"><?= (int)$car['seating_capacity'] ?> Persons</div></div>
            <div style="background:#f8fafc;padding:12px;border-radius:8px;"><small style="color:var(--text-muted);">Reg. No.</small><div style="font-weight:700;"><?= e($car['registration_number']) ?></div></div>
          </div>

          <?php if ($features): ?>
            <h3 style="font-size:1rem;margin:0 0 10px;">Key Features</h3>
            <div class="car-specs" style="margin-bottom:20px;">
              <?php foreach ($features as $feat): ?>
                <span class="spec-pill">&check; <?= e($feat) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <h3 style="font-size:1rem;margin:0 0 10px;">Transparent Rental Plans</h3>
          <div class="grid-3" style="gap:12px;margin-bottom:18px;">
            <div style="border:1px solid var(--border);padding:14px;border-radius:10px;text-align:center;">
              <div style="font-size:0.8rem;color:var(--text-muted);">Hourly</div>
              <div style="font-size:1.25rem;font-weight:800;color:var(--blue);"><?= formatINRCompact($car['hourly_rate']) ?>/hr</div>
            </div>
            <div style="border:1px solid var(--border);padding:14px;border-radius:10px;text-align:center;">
              <div style="font-size:0.8rem;color:var(--text-muted);">Daily</div>
              <div style="font-size:1.25rem;font-weight:800;color:var(--blue);"><?= formatINRCompact($car['daily_rate']) ?>/day</div>
            </div>
            <div style="border:1px solid var(--border);padding:14px;border-radius:10px;text-align:center;">
              <div style="font-size:0.8rem;color:var(--text-muted);">Weekly</div>
              <div style="font-size:1.25rem;font-weight:800;color:var(--blue);"><?= formatINRCompact($car['weekly_rate']) ?>/wk</div>
            </div>
          </div>

          <div style="font-size:0.88rem;color:var(--text-muted);background:#f8fafc;padding:14px;border-radius:8px;">
            <strong>Base Hub:</strong> <?= e($car['location_name']) ?> (<?= e($car['city']) ?>)<br>
            <strong>Refundable Security Deposit:</strong> <?= formatINR($car['security_deposit']) ?> · <strong>Car Discount:</strong> <?= (float)$car['discount_percentage'] ?>% · <strong>GST:</strong> <?= (float)$car['tax_percentage'] ?>%<br>
            <strong>Cancellation Policy:</strong> Free cancellation up to <?= e(getSetting('free_cancellation_hours', '12')) ?> hours before pickup. Valid Indian Driving Licence required.
          </div>
        </div>

        <!-- Upcoming Reserved Slots -->
        <div class="card" style="padding:22px;margin-bottom:24px;">
          <h3 style="margin:0 0 12px;font-size:1.05rem;">Booked Dates &amp; Availability</h3>
          <?php if (empty($bookedSlots)): ?>
            <p style="margin:0;color:var(--success);font-weight:600;font-size:0.92rem;">&check; No upcoming reservations! This vehicle is wide open for your dates.</p>
          <?php else: ?>
            <p style="margin:0 0 10px;font-size:0.88rem;color:var(--text-muted);">The following time windows are already reserved (double-booking is blocked):</p>
            <?php foreach ($bookedSlots as $slot): ?>
              <div style="padding:8px 12px;background:#fef2f2;border-radius:6px;margin-bottom:6px;font-size:0.86rem;color:#991b1b;">
                Reserved: <?= e(date('d M Y, h:i A', strtotime($slot['pickup_datetime']))) ?> &rarr; <?= e(date('d M Y, h:i A', strtotime($slot['return_datetime']))) ?>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <!-- Customer Reviews -->
        <div class="card" style="padding:24px;" id="reviews">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
            <h3 style="margin:0;">Customer Reviews (<?= count($reviews) ?>)</h3>
            <span style="font-weight:800;color:#d97706;">★ <?= $avgRating ?> / 5.0</span>
          </div>
          <?php foreach ($reviews as $rev): ?>
            <div style="border-bottom:1px solid var(--border);padding:12px 0;">
              <div style="display:flex;justify-content:space-between;font-size:0.86rem;">
                <strong><?= e($rev['full_name']) ?></strong>
                <span style="color:#f59e0b;"><?= str_repeat('★', (int)$rev['rating']) ?></span>
              </div>
              <div style="font-weight:600;font-size:0.92rem;margin:4px 0;"><?= e($rev['title']) ?></div>
              <p style="margin:0;color:var(--text-muted);font-size:0.88rem;"><?= e($rev['comment']) ?></p>
            </div>
          <?php endforeach; ?>

          <?php if (isCustomerLoggedIn()): ?>
            <form method="POST" style="margin-top:18px;">
              <?= csrfField() ?>
              <h4 style="margin:0 0 10px;font-size:0.95rem;">Write a Review</h4>
              <div class="form-grid-2">
                <div class="form-group">
                  <label>Rating</label>
                  <select name="rating" class="form-control">
                    <option value="5">5 Stars - Excellent</option>
                    <option value="4">4 Stars - Very Good</option>
                    <option value="3">3 Stars - Good</option>
                    <option value="2">2 Stars - Fair</option>
                    <option value="1">1 Star - Poor</option>
                  </select>
                </div>
                <div class="form-group">
                  <label>Title</label>
                  <input type="text" name="title" class="form-control" placeholder="Smooth drive!">
                </div>
              </div>
              <div class="form-group">
                <label>Your Experience</label>
                <textarea name="comment" class="form-control" rows="2" required></textarea>
              </div>
              <button type="submit" name="submit_review" class="btn btn-outline btn-sm">Submit Review</button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <!-- Right: Dynamic Price Calculator -->
      <aside class="card" style="padding:24px;position:sticky;top:90px;">
        <h3 style="margin:0 0 16px;">Dynamic Fare Calculator</h3>
        <form id="calc-form" action="<?= e(url('booking.php')) ?>" method="GET">
          <input type="hidden" name="car_id" value="<?= (int)$car['id'] ?>">
          <div class="form-group">
            <label>Rental Plan</label>
            <select name="rental_type" id="calc_rental_type" class="form-control">
              <option value="hourly">Hourly (<?= formatINRCompact($car['hourly_rate']) ?>/hr)</option>
              <option value="daily" selected>Daily (<?= formatINRCompact($car['daily_rate']) ?>/day)</option>
              <option value="weekly">Weekly (<?= formatINRCompact($car['weekly_rate']) ?>/wk)</option>
            </select>
          </div>
          <div class="form-group">
            <label>Pickup Date &amp; Time</label>
            <input type="datetime-local" id="calc_pickup" name="pickup_datetime" class="form-control" value="<?= e($defaultPickup) ?>" required>
          </div>
          <div class="form-group">
            <label>Return Date &amp; Time</label>
            <input type="datetime-local" id="calc_return" name="return_datetime" class="form-control" value="<?= e($defaultReturn) ?>" required>
          </div>
          <div class="form-group">
            <label>Promo Code (Optional)</label>
            <input type="text" id="calc_coupon" name="coupon_code" class="form-control" placeholder="e.g. DRIVEZY10">
          </div>

          <div id="calc-availability-banner" style="padding:10px 12px;border-radius:8px;font-size:0.85rem;font-weight:600;margin-bottom:14px;background:#f1f5f9;">
            Calculating live fare...
          </div>

          <div id="calc-breakdown" style="font-size:0.9rem;border-top:1px solid var(--border);padding-top:14px;margin-bottom:16px;">
            <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span>Duration</span><strong id="b-duration">-</strong></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span>Base Rental</span><span id="b-base">-</span></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:6px;color:var(--success);"><span>Car Discount</span><span id="b-disc">-</span></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:6px;color:var(--success);"><span>Coupon Discount</span><span id="b-coupon">-</span></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:6px;"><span>GST (<?= (float)$car['tax_percentage'] ?>%)</span><span id="b-tax">-</span></div>
            <div style="display:flex;justify-content:space-between;margin-bottom:10px;"><span>Security Deposit</span><span id="b-deposit">-</span></div>
            <div style="display:flex;justify-content:space-between;padding-top:10px;border-top:2px solid var(--border);font-size:1.1rem;font-weight:800;color:var(--navy);">
              <span>Total Payable</span><span id="b-total">-</span>
            </div>
          </div>

          <button type="submit" id="calc-book-btn" class="btn <?= $car['collection_type'] === 'premium' ? 'btn-gold' : 'btn-primary' ?> btn-lg btn-block">
            Proceed to Book
          </button>
        </form>
      </aside>
    </div>

    <?php if ($similarCars): ?>
      <div style="margin-top:56px;">
        <h2 class="section-title" style="font-size:1.6rem;margin-bottom:22px;">Similar Vehicles</h2>
        <div class="grid-3">
          <?php foreach ($similarCars as $car): ?>
            <?php require __DIR__ . '/includes/car_card.php'; ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<script>
(function() {
  const carId = <?= (int)$carId ?>;
  const apiUrl = <?= json_encode(url('api/bookings.php')) ?>;
  const fmt = (n) => '₹' + Number(n).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

  async function updateCalc() {
    const rt = document.getElementById('calc_rental_type').value;
    const pu = document.getElementById('calc_pickup').value;
    const re = document.getElementById('calc_return').value;
    const cp = document.getElementById('calc_coupon').value;
    const banner = document.getElementById('calc-availability-banner');
    const btn = document.getElementById('calc-book-btn');

    const qs = new URLSearchParams({ action: 'calculate', car_id: carId, rental_type: rt, pickup_datetime: pu, return_datetime: re, coupon_code: cp });
    try {
      const res = await fetch(apiUrl + '?' + qs.toString());
      const data = await res.json();
      if (!data.success) {
        banner.style.background = '#fee2e2'; banner.style.color = '#991b1b';
        banner.textContent = data.message || 'Invalid dates selected.';
        btn.disabled = true;
        return;
      }
      document.getElementById('b-duration').textContent = data.duration_label;
      document.getElementById('b-base').textContent = fmt(data.base_amount);
      document.getElementById('b-disc').textContent = '-' + fmt(data.discount_amount);
      document.getElementById('b-coupon').textContent = '-' + fmt(data.coupon_discount_amount);
      document.getElementById('b-tax').textContent = fmt(data.tax_amount);
      document.getElementById('b-deposit').textContent = fmt(data.security_deposit);
      document.getElementById('b-total').textContent = fmt(data.total_payable_amount);

      if (data.available) {
        banner.style.background = '#dcfce7'; banner.style.color = '#166534';
        banner.textContent = '✓ Available for selected dates' + (data.coupon_message ? ' · ' + data.coupon_message : '');
        btn.disabled = false;
      } else {
        banner.style.background = '#fee2e2'; banner.style.color = '#991b1b';
        banner.textContent = '✕ ' + data.availability_reason;
        btn.disabled = true;
      }
    } catch (e) {
      banner.textContent = 'Could not reach pricing service.';
    }
  }

  ['calc_rental_type', 'calc_pickup', 'calc_return', 'calc_coupon'].forEach(id => {
    document.getElementById(id).addEventListener('change', updateCalc);
  });
  updateCalc();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
