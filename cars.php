<?php
$pageTitle = 'Explore Cars – DRIVEZY';
require_once __DIR__ . '/includes/header.php';

$pdo = getDB();

// Filter inputs
$collection   = $_GET['collection'] ?? '';
$categoryId   = (int)($_GET['category_id'] ?? 0);
$brandId      = (int)($_GET['brand_id'] ?? 0);
$locationId   = (int)($_GET['location_id'] ?? 0);
$fuelType     = $_GET['fuel_type'] ?? '';
$transmission = $_GET['transmission'] ?? '';
$seats        = (int)($_GET['seats'] ?? 0);
$maxPrice     = (float)($_GET['max_price'] ?? 0);
$availability = $_GET['availability'] ?? '';
$sort         = $_GET['sort'] ?? 'popular';
$pickupDate   = $_GET['pickup_date'] ?? '';
$pickupTime   = $_GET['pickup_time'] ?? '09:00';
$returnDate   = $_GET['return_date'] ?? '';
$returnTime   = $_GET['return_time'] ?? '09:00';

// Preserve search dates across links
$searchParams = array_filter([
    'location_id' => $locationId ?: null,
    'pickup_date' => $pickupDate ?: null,
    'pickup_time' => $pickupDate ? $pickupTime : null,
    'return_date' => $returnDate ?: null,
    'return_time' => $returnDate ? $returnTime : null,
]);
$searchQueryStr = http_build_query($searchParams);

// Join the related documents in the application and filter the resulting car cards.
$cars = [];
$pickupWindow = $pickupDate !== '' && $returnDate !== '';
$pickupStamp = $pickupWindow ? $pickupDate . ' ' . $pickupTime . ':00' : '';
$returnStamp = $pickupWindow ? $returnDate . ' ' . $returnTime . ':00' : '';
foreach (mongoFind($pdo, 'cars', ['status' => ['$ne' => 'inactive']]) as $rawCar) {
    $car = getCarDocument($pdo, (int)$rawCar['id']);
    if (!$car || !mongoOne($pdo, 'rental_pricing', ['car_id' => (int)$rawCar['id']])) {
        continue;
    }
    if (in_array($collection, ['regular', 'premium'], true) && $car['collection_type'] !== $collection) continue;
    if ($categoryId > 0 && (int)$car['category_id'] !== $categoryId) continue;
    if ($brandId > 0 && (int)$car['brand_id'] !== $brandId) continue;
    if ($locationId > 0 && (int)$car['location_id'] !== $locationId) continue;
    if (in_array($fuelType, ['Petrol', 'Diesel', 'CNG', 'Electric', 'Hybrid'], true) && $car['fuel_type'] !== $fuelType) continue;
    if (in_array($transmission, ['Manual', 'Automatic'], true) && $car['transmission'] !== $transmission) continue;
    if ($seats > 0 && (int)$car['seating_capacity'] < $seats) continue;
    $discountedDaily = round((float)$car['daily_rate'] * (1 - (float)$car['discount_percentage'] / 100), 2);
    if ($maxPrice > 0 && $discountedDaily > $maxPrice) continue;
    if ($availability === 'available' && $car['status'] !== 'available') continue;
    if ($pickupWindow && ($car['status'] === 'maintenance' || !isCarAvailableForWindow($pdo, (int)$car['id'], $pickupStamp, $returnStamp)['available'])) continue;
    $cars[] = $car;
}
usort($cars, static function (array $a, array $b) use ($sort): int {
    if ($sort === 'price_asc' || $sort === 'price_desc') {
        $aPrice = (float)$a['daily_rate'] * (1 - (float)$a['discount_percentage'] / 100);
        $bPrice = (float)$b['daily_rate'] * (1 - (float)$b['discount_percentage'] / 100);
        return $sort === 'price_asc' ? $aPrice <=> $bPrice : $bPrice <=> $aPrice;
    }
    return $sort === 'newest'
        ? strcmp((string)$b['created_at'], (string)$a['created_at'])
        : (int)$b['popularity_score'] <=> (int)$a['popularity_score'];
});

$categories = mongoFind($pdo, 'car_categories', ['is_active' => 1], ['sort' => ['sort_order' => 1]]);
$brands = mongoFind($pdo, 'car_brands', ['is_active' => 1], ['sort' => ['name' => 1]]);
$locations = mongoFind($pdo, 'rental_locations', ['is_active' => 1], ['sort' => ['city' => 1, 'name' => 1]]);
?>

<section class="section" style="padding-top:36px;">
  <div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;margin-bottom:26px;">
      <div>
        <span class="section-badge <?= $collection === 'premium' ? 'gold' : '' ?>">
          <?= $collection === 'premium' ? 'Luxury & Premium Collection' : ($collection === 'regular' ? 'Regular Indian Fleet' : 'All Vehicles') ?>
        </span>
        <h1 class="section-title" style="margin:0;">Explore Our Fleet (<?= count($cars) ?>)</h1>
      </div>
      <div style="display:flex;gap:10px;align-items:center;">
        <a href="<?= e(url('cars.php?collection=regular')) ?>" class="btn <?= $collection === 'regular' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Regular Fleet</a>
        <a href="<?= e(url('cars.php?collection=premium')) ?>" class="btn <?= $collection === 'premium' ? 'btn-gold' : 'btn-outline' ?> btn-sm">Luxury &amp; Premium</a>
        <a href="<?= e(url('cars.php')) ?>" class="btn <?= $collection === '' ? 'btn-primary' : 'btn-outline' ?> btn-sm">All</a>
      </div>
    </div>

    <div class="explore-layout">
      <aside class="filter-sidebar">
        <h3 style="margin:0 0 16px;font-size:1.05rem;">Filter Vehicles</h3>
        <form method="GET" action="<?= e(url('cars.php')) ?>">
          <div class="form-group">
            <label>Collection</label>
            <select name="collection" class="form-control">
              <option value="">All Collections</option>
              <option value="regular" <?= $collection === 'regular' ? 'selected' : '' ?>>Regular Fleet</option>
              <option value="premium" <?= $collection === 'premium' ? 'selected' : '' ?>>Luxury &amp; Premium</option>
            </select>
          </div>
          <div class="form-group">
            <label>Category</label>
            <select name="category_id" class="form-control">
              <option value="0">All Categories</option>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Brand</label>
            <select name="brand_id" class="form-control">
              <option value="0">All Brands</option>
              <?php foreach ($brands as $br): ?>
                <option value="<?= (int)$br['id'] ?>" <?= $brandId === (int)$br['id'] ? 'selected' : '' ?>><?= e($br['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Location</label>
            <select name="location_id" class="form-control">
              <option value="0">All Hubs</option>
              <?php foreach ($locations as $loc): ?>
                <option value="<?= (int)$loc['id'] ?>" <?= $locationId === (int)$loc['id'] ? 'selected' : '' ?>><?= e($loc['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-grid-2">
            <div class="form-group">
              <label>Fuel</label>
              <select name="fuel_type" class="form-control">
                <option value="">Any</option>
                <?php foreach (['Petrol', 'Diesel', 'CNG', 'Electric', 'Hybrid'] as $f): ?>
                  <option value="<?= $f ?>" <?= $fuelType === $f ? 'selected' : '' ?>><?= $f ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label>Gearbox</label>
              <select name="transmission" class="form-control">
                <option value="">Any</option>
                <option value="Manual" <?= $transmission === 'Manual' ? 'selected' : '' ?>>Manual</option>
                <option value="Automatic" <?= $transmission === 'Automatic' ? 'selected' : '' ?>>Automatic</option>
              </select>
            </div>
          </div>
          <div class="form-grid-2">
            <div class="form-group">
              <label>Min Seats</label>
              <select name="seats" class="form-control">
                <option value="0">Any</option>
                <option value="5" <?= $seats === 5 ? 'selected' : '' ?>>5+ Seats</option>
                <option value="7" <?= $seats === 7 ? 'selected' : '' ?>>7+ Seats</option>
              </select>
            </div>
            <div class="form-group">
              <label>Max Daily ₹</label>
              <input type="number" name="max_price" class="form-control" placeholder="e.g. 4000" value="<?= $maxPrice > 0 ? (int)$maxPrice : '' ?>">
            </div>
          </div>
          <div class="form-group">
            <label>Sort By</label>
            <select name="sort" class="form-control">
              <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Popularity</option>
              <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
              <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
              <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newly Added</option>
            </select>
          </div>
          <div class="form-group">
            <label><input type="checkbox" name="availability" value="available" <?= $availability === 'available' ? 'checked' : '' ?>> Available Now Only</label>
          </div>
          <button type="submit" class="btn btn-primary btn-block">Apply Filters</button>
          <a href="<?= e(url('cars.php')) ?>" class="btn btn-outline btn-block" style="margin-top:8px;">Reset All</a>
        </form>
      </aside>

      <div>
        <?php if (empty($cars)): ?>
          <div class="card" style="padding:48px;text-align:center;">
            <h3>No vehicles match your filters</h3>
            <p style="color:var(--text-muted);">Try clearing some filters or selecting different dates.</p>
            <a href="<?= e(url('cars.php')) ?>" class="btn btn-primary">Show All Vehicles</a>
          </div>
        <?php else: ?>
          <div class="grid-3">
            <?php foreach ($cars as $car): ?>
              <?php require __DIR__ . '/includes/car_card.php'; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
