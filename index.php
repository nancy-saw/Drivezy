<?php
$pageTitle = 'DRIVEZY – Smart Car Rental & Fleet Management';
require_once __DIR__ . '/includes/header.php';

$pdo = getDB();

// Active locations for search dropdown
$locations = mongoFind($pdo, 'rental_locations', ['is_active' => 1], ['sort' => ['city' => 1, 'name' => 1]]);

// Popular categories
$categories = mongoFind($pdo, 'car_categories', ['is_active' => 1], ['sort' => ['sort_order' => 1]]);
foreach ($categories as &$category) {
    $category['car_count'] = $pdo->selectCollection('cars')->countDocuments([
        'category_id' => (int)$category['id'], 'status' => ['$ne' => 'inactive'],
    ]);
}
unset($category);

// Featured Regular Fleet (6 cars)
$regularCars = [];
foreach (mongoFind($pdo, 'cars', ['status' => ['$ne' => 'inactive']], ['sort' => ['is_featured' => -1, 'popularity_score' => -1]]) as $car) {
    if ((mongoOne($pdo, 'car_categories', ['id' => (int)$car['category_id']])['collection_type'] ?? '') === 'regular') {
        $regularCars[] = getCarDocument($pdo, (int)$car['id']);
        if (count($regularCars) === 6) break;
    }
}

// Separate Luxury & Premium Collection (3 cars)
$premiumCars = [];
foreach (mongoFind($pdo, 'cars', ['status' => ['$ne' => 'inactive']], ['sort' => ['is_featured' => -1, 'popularity_score' => -1]]) as $car) {
    if ((mongoOne($pdo, 'car_categories', ['id' => (int)$car['category_id']])['collection_type'] ?? '') === 'premium') {
        $premiumCars[] = getCarDocument($pdo, (int)$car['id']);
        if (count($premiumCars) === 3) break;
    }
}

// Active Promotional Coupons
$today = date('Y-m-d');
$coupons = mongoFind($pdo, 'coupons', [
    'is_active' => 1, 'start_date' => ['$lte' => $today], 'expiry_date' => ['$gte' => $today],
], ['sort' => ['id' => 1], 'limit' => 4]);

// Customer Testimonials from real reviews
$testimonials = mongoFind($pdo, 'reviews', ['is_approved' => 1], ['sort' => ['created_at' => -1], 'limit' => 3]);
foreach ($testimonials as &$review) {
    $review['full_name'] = mongoOne($pdo, 'users', ['id' => (int)$review['user_id']])['full_name'] ?? 'Customer';
    $review['car_name'] = mongoOne($pdo, 'cars', ['id' => (int)$review['car_id']])['name'] ?? '';
    $review['brand_name'] = mongoOne($pdo, 'car_brands', ['id' => (int)(mongoOne($pdo, 'cars', ['id' => (int)$review['car_id']])['brand_id'] ?? 0)])['name'] ?? '';
}
unset($review);

$defaultPickupDate = date('Y-m-d', strtotime('+1 day'));
$defaultReturnDate = date('Y-m-d', strtotime('+3 days'));
?>

<section class="hero">
  <div class="container hero-grid">
    <div>
      <span class="section-badge" style="background:rgba(96,165,250,0.2);color:#93c5fd;">Self-Drive Across India</span>
      <h1>Smart, Affordable Rides for <span>Every Journey</span></h1>
      <p>
        From everyday hatchbacks like Swift &amp; Baleno to executive BMW &amp; Mercedes sedans. Book by the hour, day, or week with instant confirmation and transparent pricing.
      </p>
      <div style="display:flex;gap:12px;flex-wrap:wrap;">
        <a href="<?= e(url('cars.php')) ?>" class="btn btn-accent btn-lg">Explore Regular Fleet</a>
        <a href="<?= e(url('cars.php?collection=premium')) ?>" class="btn btn-outline btn-lg" style="color:#fff;border-color:rgba(255,255,255,0.35);">Luxury Collection</a>
      </div>
      <div class="hero-stats">
        <div class="hero-stat"><strong>21+</strong><span>Verified Vehicles</span></div>
        <div class="hero-stat"><strong>6 Cities</strong><span>24/7 Airport &amp; City Hubs</span></div>
        <div class="hero-stat"><strong>₹110/hr</strong><span>Starting Hourly Rate</span></div>
      </div>
    </div>

    <div class="search-card">
      <h3>Find Your Perfect Ride</h3>
      <form action="<?= e(url('cars.php')) ?>" method="GET">
        <div class="form-group">
          <label for="pickup_location">Pickup Hub / City</label>
          <select name="location_id" id="pickup_location" class="form-control">
            <option value="">All Active Locations</option>
            <?php foreach ($locations as $loc): ?>
              <option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?> (<?= e($loc['city']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label for="pickup_date">Pickup Date</label>
            <input type="date" id="pickup_date" name="pickup_date" class="form-control" value="<?= e($defaultPickupDate) ?>" min="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label for="pickup_time">Pickup Time</label>
            <input type="time" id="pickup_time" name="pickup_time" class="form-control" value="09:00" required>
          </div>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label for="return_date">Return Date</label>
            <input type="date" id="return_date" name="return_date" class="form-control" value="<?= e($defaultReturnDate) ?>" min="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label for="return_time">Return Time</label>
            <input type="time" id="return_time" name="return_time" class="form-control" value="09:00" required>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">Search Available Cars</button>
      </form>
    </div>
  </div>
</section>

<!-- Regular Fleet Showcase -->
<section class="section">
  <div class="container">
    <div class="section-header">
      <span class="section-badge">Everyday Indian Fleet</span>
      <h2 class="section-title">Featured City &amp; Highway Cars</h2>
      <p class="section-subtitle">Fuel-efficient hatchbacks, comfortable sedans, and rugged compact SUVs at honest hourly &amp; daily rates.</p>
    </div>
    <div class="grid-3">
      <?php foreach ($regularCars as $car): ?>
        <?php require __DIR__ . '/includes/car_card.php'; ?>
      <?php endforeach; ?>
    </div>
    <div style="text-align:center;margin-top:34px;">
      <a href="<?= e(url('cars.php?collection=regular')) ?>" class="btn btn-primary btn-lg">View All Regular Vehicles</a>
    </div>
  </div>
</section>

<!-- Separate Luxury & Premium Collection -->
<section class="section luxury-section">
  <div class="container">
    <div class="section-header">
      <span class="section-badge gold">Luxury &amp; Premium Collection</span>
      <h2 class="section-title">Arrive in Unmatched Style</h2>
      <p class="section-subtitle">Curated executive sedans and flagship SUVs for weddings, corporate travel, and special occasions.</p>
    </div>
    <div class="grid-3">
      <?php foreach ($premiumCars as $car): ?>
        <?php require __DIR__ . '/includes/car_card.php'; ?>
      <?php endforeach; ?>
    </div>
    <div style="text-align:center;margin-top:34px;">
      <a href="<?= e(url('cars.php?collection=premium')) ?>" class="btn btn-gold btn-lg">Explore Luxury Collection</a>
    </div>
  </div>
</section>

<!-- Popular Categories -->
<section class="section section-alt" id="categories">
  <div class="container">
    <div class="section-header">
      <span class="section-badge">Browse by Body Style</span>
      <h2 class="section-title">Popular Car Categories</h2>
      <p class="section-subtitle">Pick the exact vehicle class that fits your passenger count, luggage, and budget.</p>
    </div>
    <div class="grid-3">
      <?php foreach ($categories as $cat): ?>
        <a href="<?= e(url('cars.php?category_id=' . (int)$cat['id'])) ?>" class="card" style="padding:24px;display:block;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <span class="section-badge <?= $cat['collection_type'] === 'premium' ? 'gold' : '' ?>" style="margin:0;">
              <?= $cat['collection_type'] === 'premium' ? 'Premium' : 'Regular' ?>
            </span>
            <span style="font-size:0.85rem;font-weight:700;color:var(--blue);"><?= (int)$cat['car_count'] ?> Cars</span>
          </div>
          <h3 style="margin:0 0 8px;font-size:1.15rem;"><?= e($cat['name']) ?></h3>
          <p style="margin:0;color:var(--text-muted);font-size:0.9rem;"><?= e($cat['description']) ?></p>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Offers & Coupons -->
<section class="section" id="offers">
  <div class="container">
    <div class="section-header">
      <span class="section-badge">Special Discounts</span>
      <h2 class="section-title">Active Promo Codes &amp; Offers</h2>
      <p class="section-subtitle">Apply these verified coupon codes at checkout for instant savings on your rental.</p>
    </div>
    <div class="grid-4">
      <?php foreach ($coupons as $cp): ?>
        <div class="card" style="padding:20px;border-top:4px solid var(--orange);">
          <div style="font-size:0.78rem;font-weight:700;color:var(--orange);text-transform:uppercase;margin-bottom:6px;">
            <?= $cp['discount_type'] === 'percentage' ? (int)$cp['discount_value'] . '% OFF' : formatINRCompact($cp['discount_value']) . ' OFF' ?>
          </div>
          <h3 style="margin:0 0 8px;font-size:1.02rem;"><?= e($cp['title']) ?></h3>
          <p style="font-size:0.86rem;color:var(--text-muted);margin:0 0 14px;"><?= e($cp['description']) ?></p>
          <div style="background:#f1f5f9;padding:8px 12px;border-radius:8px;display:flex;justify-content:space-between;align-items:center;">
            <code style="font-weight:800;color:var(--navy);font-size:0.95rem;"><?= e($cp['code']) ?></code>
            <button type="button" class="btn btn-outline btn-sm" onclick="navigator.clipboard?.writeText('<?= e($cp['code']) ?>');showToast('Copied code <?= e($cp['code']) ?>!','success');">Copy</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- How It Works & Why Choose Us -->
<section class="section section-alt" id="how-it-works">
  <div class="container">
    <div class="section-header">
      <span class="section-badge">Simple 4-Step Process</span>
      <h2 class="section-title">How DRIVEZY Works</h2>
    </div>
    <div class="grid-4">
      <div class="card" style="padding:22px;">
        <div style="font-size:1.5rem;font-weight:800;color:var(--blue);margin-bottom:8px;">01</div>
        <h3 style="margin:0 0 8px;font-size:1.05rem;">Search &amp; Compare</h3>
        <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">Enter your city, pickup &amp; return dates to see real-time available cars.</p>
      </div>
      <div class="card" style="padding:22px;">
        <div style="font-size:1.5rem;font-weight:800;color:var(--blue);margin-bottom:8px;">02</div>
        <h3 style="margin:0 0 8px;font-size:1.05rem;">Choose Plan &amp; Coupon</h3>
        <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">Pick hourly, daily, or weekly pricing and apply promo codes transparently.</p>
      </div>
      <div class="card" style="padding:22px;">
        <div style="font-size:1.5rem;font-weight:800;color:var(--blue);margin-bottom:8px;">03</div>
        <h3 style="margin:0 0 8px;font-size:1.05rem;">Instant Confirmation</h3>
        <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">Complete demo payment via UPI, Card, NetBanking, or Cash on Pickup.</p>
      </div>
      <div class="card" style="padding:22px;">
        <div style="font-size:1.5rem;font-weight:800;color:var(--blue);margin-bottom:8px;">04</div>
        <h3 style="margin:0 0 8px;font-size:1.05rem;">Pick Up &amp; Drive</h3>
        <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">Show your verified driving licence at the hub and hit the road worry-free.</p>
      </div>
    </div>
  </div>
</section>

<!-- Why Choose Us & About Us -->
<section class="section" id="about">
  <div class="container">
    <div class="grid-2" style="align-items:center;gap:36px;">
      <div>
        <span class="section-badge">About DRIVEZY</span>
        <h2 class="section-title">Why Choose DRIVEZY?</h2>
        <p style="color:var(--text-muted);margin-bottom:18px;">
          Built for Indian roads and everyday travelers, DRIVEZY bridges the gap between affordable daily mobility and executive luxury rentals—with zero hidden charges, verified vehicles, and instant online booking.
        </p>
        <div style="display:grid;gap:12px;">
          <div style="background:#fff;padding:14px 16px;border-radius:10px;border:1px solid var(--border);">
            <strong>100% Transparent Pricing</strong> — Hourly, daily, and weekly rates with itemized GST &amp; refundable deposit.
          </div>
          <div style="background:#fff;padding:14px 16px;border-radius:10px;border:1px solid var(--border);">
            <strong>Well-Maintained Fleet</strong> — Regular service tracking that automatically blocks maintenance vehicles.
          </div>
          <div style="background:#fff;padding:14px 16px;border-radius:10px;border:1px solid var(--border);">
            <strong>Zero Double-Bookings</strong> — Real-time database locking guarantees your reserved car is waiting for you.
          </div>
        </div>
      </div>
      <div class="card" style="padding:28px;background:linear-gradient(135deg,#0f172a,#1e3a8a);color:#fff;">
        <h3 style="margin:0 0 12px;font-size:1.35rem;">24/7 Pan-India Hub Network</h3>
        <p style="color:#cbd5e1;font-size:0.94rem;margin:0 0 20px;">
          Pick up or drop off at major city centers and airports across Bengaluru, Mumbai, New Delhi, Hyderabad, and Pune.
        </p>
        <div class="grid-2" style="gap:12px;">
          <div style="background:rgba(255,255,255,0.08);padding:14px;border-radius:10px;">
            <strong style="font-size:1.3rem;">16+</strong><br><small style="color:#cbd5e1;">Regular Indian Cars</small>
          </div>
          <div style="background:rgba(255,255,255,0.08);padding:14px;border-radius:10px;">
            <strong style="font-size:1.3rem;color:#fbbf24;">5+</strong><br><small style="color:#cbd5e1;">Luxury &amp; Premium</small>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Customer Testimonials -->
<section class="section">
  <div class="container">
    <div class="section-header">
      <span class="section-badge">Verified Renters</span>
      <h2 class="section-title">What Our Customers Say</h2>
    </div>
    <div class="grid-3">
      <?php foreach ($testimonials as $t): ?>
        <div class="card" style="padding:24px;">
          <div style="color:#f59e0b;font-weight:800;margin-bottom:8px;">
            <?= str_repeat('★', (int)$t['rating']) . str_repeat('☆', 5 - (int)$t['rating']) ?>
          </div>
          <h4 style="margin:0 0 8px;"><?= e($t['title']) ?></h4>
          <p style="margin:0 0 16px;color:var(--text-muted);font-size:0.92rem;">"<?= e($t['comment']) ?>"</p>
          <div style="font-size:0.84rem;font-weight:700;color:var(--navy);">
            <?= e($t['full_name']) ?> · <span style="color:var(--blue);"><?= e($t['brand_name'] . ' ' . $t['car_name']) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- FAQ Section -->
<section class="section section-alt" id="faq">
  <div class="container" style="max-width:860px;">
    <div class="section-header">
      <span class="section-badge">Need Help?</span>
      <h2 class="section-title">Frequently Asked Questions</h2>
    </div>
    <div class="faq-item open">
      <button type="button" class="faq-q">What documents are required to rent a car? <span>+</span></button>
      <div class="faq-a">You need a valid Indian Driving Licence uploaded and verified in your Customer Dashboard, along with a government photo ID at pickup.</div>
    </div>
    <div class="faq-item">
      <button type="button" class="faq-q">How is the security deposit handled? <span>+</span></button>
      <div class="faq-a">Each vehicle has a refundable security deposit (e.g., ₹2,000 for hatchbacks) shown clearly in the price breakdown before checkout and refunded after vehicle return inspection.</div>
    </div>
    <div class="faq-item">
      <button type="button" class="faq-q">Can I book by the hour, day, or week? <span>+</span></button>
      <div class="faq-a">Yes! DRIVEZY dynamically calculates hourly, daily, and weekly rates based on your exact pickup and return timestamps.</div>
    </div>
    <div class="faq-item">
      <button type="button" class="faq-q">How does double-booking prevention work? <span>+</span></button>
      <div class="faq-a">Our server verifies overlapping confirmed/active bookings and scheduled maintenance windows inside a database transaction before confirming any reservation.</div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
