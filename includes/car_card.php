<?php
/**
 * Reusable Vehicle Card Partial
 * Expects $car array with brand_name, category_name, collection_type, hourly_rate, daily_rate, discount_percentage, image_path, etc.
 */
$isPremium = ($car['collection_type'] ?? 'regular') === 'premium';
$discPct = (float)($car['discount_percentage'] ?? 0);
$dailyOrig = (float)$car['daily_rate'];
$dailyFinal = round($dailyOrig * (1 - $discPct / 100), 2);
$hourlyFinal = round((float)$car['hourly_rate'] * (1 - $discPct / 100), 2);
$imgPath = !empty($car['image_path']) ? $car['image_path'] : 'assets/images/cars/default-car.svg';
$carUrlQuery = isset($searchQueryStr) && $searchQueryStr !== '' ? '&' . $searchQueryStr : '';
?>
<article class="card car-card <?= $isPremium ? 'premium-card' : '' ?>">
  <div class="car-card-img">
    <img src="<?= e(asset($imgPath)) ?>" alt="<?= e($car['brand_name'] . ' ' . $car['name']) ?>">
    <span class="badge-float"><?= e($car['category_name']) ?></span>
    <?php if ($discPct > 0): ?>
      <span class="badge-discount"><?= (int)$discPct ?>% OFF</span>
    <?php endif; ?>
  </div>
  <div class="car-card-body">
    <div class="car-meta-top">
      <span><?= e($car['brand_name']) ?> · <?= e((string)$car['model_year']) ?></span>
      <span class="status-badge status-<?= e($car['status']) ?>"><?= e($car['status']) ?></span>
    </div>
    <h3 class="car-title"><?= e($car['name']) ?></h3>
    <div class="car-specs">
      <span class="spec-pill"><?= e($car['fuel_type']) ?></span>
      <span class="spec-pill"><?= e($car['transmission']) ?></span>
      <span class="spec-pill"><?= e((string)$car['seating_capacity']) ?> Seats</span>
      <span class="spec-pill"><?= e($car['city'] ?? '') ?></span>
    </div>
    <div class="car-pricing-box">
      <div>
        <?php if ($discPct > 0): ?>
          <span class="price-old"><?= formatINRCompact($dailyOrig) ?></span>
        <?php endif; ?>
        <span class="price-main"><?= formatINRCompact($dailyFinal) ?></span>
        <span class="price-unit">/day</span>
      </div>
      <div style="text-align:right;">
        <span class="price-unit"><?= formatINRCompact($hourlyFinal) ?>/hr</span>
      </div>
    </div>
    <div class="car-card-actions">
      <a href="<?= e(url('car_details.php?id=' . (int)$car['id'] . $carUrlQuery)) ?>" class="btn btn-outline btn-sm" style="<?= $isPremium ? 'color:#f8fafc;border-color:rgba(255,255,255,0.25);' : '' ?>">View Details</a>
      <?php if ($car['status'] === 'available'): ?>
        <a href="<?= e(url('booking.php?car_id=' . (int)$car['id'] . $carUrlQuery)) ?>" class="btn <?= $isPremium ? 'btn-gold' : 'btn-primary' ?> btn-sm">Book Now</a>
      <?php else: ?>
        <a href="<?= e(url('car_details.php?id=' . (int)$car['id'])) ?>" class="btn btn-outline btn-sm" style="opacity:0.65;">Check Dates</a>
      <?php endif; ?>
    </div>
  </div>
</article>
