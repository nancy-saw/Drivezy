<?php
$adminPageTitle = 'Vehicle & Pricing Management';
require_once __DIR__ . '/../../includes/admin_header.php';

$pdo = getDB();

// Handle Add / Edit / Status / Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_car') {
        $editId   = (int)($_POST['car_id'] ?? 0);
        $brandId  = (int)$_POST['brand_id'];
        $catId    = (int)$_POST['category_id'];
        $locId    = (int)$_POST['location_id'];
        $name     = trim($_POST['name']);
        $year     = (int)$_POST['model_year'];
        $regNo    = strtoupper(trim($_POST['registration_number']));
        $color    = trim($_POST['color']);
        $fuel     = $_POST['fuel_type'];
        $trans    = $_POST['transmission'];
        $seats    = (int)$_POST['seating_capacity'];
        $status   = $_POST['status'];
        $featured = isset($_POST['is_featured']) ? 1 : 0;
        $desc     = trim($_POST['description'] ?? '');

        $hourly   = (float)$_POST['hourly_rate'];
        $daily    = (float)$_POST['daily_rate'];
        $weekly   = (float)$_POST['weekly_rate'];
        $discount = (float)$_POST['discount_percentage'];
        $deposit  = (float)$_POST['security_deposit'];

        try {
            $carChanges = [
                'brand_id' => $brandId, 'category_id' => $catId, 'location_id' => $locId,
                'name' => $name, 'model_year' => $year, 'registration_number' => $regNo,
                'color' => $color, 'fuel_type' => $fuel, 'transmission' => $trans,
                'seating_capacity' => $seats, 'status' => $status, 'is_featured' => $featured,
                'description' => $desc,
            ];
            $pricingChanges = [
                'hourly_rate' => $hourly, 'daily_rate' => $daily, 'weekly_rate' => $weekly,
                'discount_percentage' => $discount, 'security_deposit' => $deposit,
            ];
            if ($editId > 0) {
                mongoUpdate($pdo, 'cars', ['id' => $editId], $carChanges);
                mongoUpdate($pdo, 'rental_pricing', ['car_id' => $editId], $pricingChanges);
                $carId = $editId;
                $msg = 'Vehicle updated successfully.';
            } else {
                $newCar = mongoInsert($pdo, 'cars', $carChanges + ['popularity_score' => 0]);
                $carId = (int)$newCar['id'];
                mongoInsert($pdo, 'rental_pricing', ['car_id' => $carId] + $pricingChanges + ['tax_percentage' => 18, 'late_fee_per_hour' => 0]);
                $msg = 'New vehicle added to MongoDB!';
            }

            // Handle multiple image uploads
            if (!empty($_FILES['car_images']['name'][0])) {
                $hasPrimary = (bool)mongoOne($pdo, 'car_images', ['car_id' => $carId, 'is_primary' => 1]);
                foreach ($_FILES['car_images']['name'] as $idx => $origName) {
                    if (empty($origName)) continue;
                    $file = [
                        'name'     => $_FILES['car_images']['name'][$idx],
                        'type'     => $_FILES['car_images']['type'][$idx],
                        'tmp_name' => $_FILES['car_images']['tmp_name'][$idx],
                        'error'    => $_FILES['car_images']['error'][$idx],
                        'size'     => $_FILES['car_images']['size'][$idx],
                    ];
                    $up = handleSecureUpload($file, 'cars');
                    if ($up['success']) {
                        $isPrim = (!$hasPrimary && $idx === 0) ? 1 : 0;
                        mongoInsert($pdo, 'car_images', ['car_id' => $carId, 'image_path' => $up['path'], 'is_primary' => $isPrim, 'sort_order' => $idx + 1]);
                        if ($isPrim) $hasPrimary = true;
                    }
                }
            } elseif ($editId === 0) {
                mongoInsert($pdo, 'car_images', ['car_id' => $carId, 'image_path' => 'assets/images/cars/default-car.svg', 'is_primary' => 1, 'sort_order' => 1]);
            }

            setFlash('success', $msg);
        } catch (Throwable $e) {
            setFlash('error', 'Error saving vehicle: ' . $e->getMessage());
        }
        redirect('admin/cars/index.php');
    }

    if ($action === 'deactivate_car') {
        $cid = (int)$_POST['car_id'];
        mongoUpdate($pdo, 'cars', ['id' => $cid], ['status' => 'inactive']);
        setFlash('info', 'Vehicle deactivated.');
        redirect('admin/cars/index.php');
    }
}

$editCar = null;
if (isset($_GET['edit'])) {
    $editCar = getCarDocument($pdo, (int)$_GET['edit'], false);
}

$historyCar = null;
$carHistory = [];
if (isset($_GET['history'])) {
    $hId = (int)$_GET['history'];
    $historyCar = mongoOne($pdo, 'cars', ['id' => $hId]);
    $carHistory = mongoFind($pdo, 'bookings', ['car_id' => $hId], ['sort' => ['created_at' => -1]]);
    foreach ($carHistory as &$booking) $booking['full_name'] = mongoOne($pdo, 'users', ['id' => (int)$booking['user_id']])['full_name'] ?? '';
    unset($booking);
}

$brands     = mongoFind($pdo, 'car_brands', [], ['sort' => ['name' => 1]]);
$categories = mongoFind($pdo, 'car_categories', [], ['sort' => ['sort_order' => 1]]);
$locations  = mongoFind($pdo, 'rental_locations', [], ['sort' => ['city' => 1, 'name' => 1]]);

$cars = [];
foreach (mongoFind($pdo, 'cars', [], ['sort' => ['id' => -1]]) as $car) $cars[] = getCarDocument($pdo, (int)$car['id']);
?>

<?php if ($historyCar): ?>
  <div class="panel">
    <div class="panel-header">
      <h3 class="panel-title">Rental History: <?= e($historyCar['name']) ?> (<?= e($historyCar['registration_number']) ?>)</h3>
      <a href="<?= e(url('admin/cars/index.php')) ?>" class="btn btn-outline btn-sm">Close</a>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Ref</th><th>Customer</th><th>Pickup</th><th>Return</th><th>Total</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (!$carHistory): ?><tr><td colspan="6">No rentals yet for this vehicle.</td></tr><?php endif; ?>
          <?php foreach ($carHistory as $h): ?>
            <tr>
              <td><?= e($h['booking_reference']) ?></td><td><?= e($h['full_name']) ?></td>
              <td><?= e($h['pickup_datetime']) ?></td><td><?= e($h['return_datetime']) ?></td>
              <td><?= formatINR($h['total_payable_amount']) ?></td>
              <td><span class="status-badge status-<?= e($h['booking_status']) ?>"><?= e($h['booking_status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title"><?= $editCar ? 'Edit Vehicle #' . (int)$editCar['id'] : 'Add New Vehicle' ?></h3>
    <?php if ($editCar): ?><a href="<?= e(url('admin/cars/index.php')) ?>" class="btn btn-outline btn-sm">Cancel Edit</a><?php endif; ?>
  </div>
  <form method="POST" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_car">
    <input type="hidden" name="car_id" value="<?= (int)($editCar['id'] ?? 0) ?>">

    <div class="form-grid-3">
      <div class="form-group"><label>Brand</label>
        <select name="brand_id" class="form-control" required>
          <?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= ($editCar['brand_id'] ?? 0) == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Category</label>
        <select name="category_id" class="form-control" required>
          <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ($editCar['category_id'] ?? 0) == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['collection_type']) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Base Location</label>
        <select name="location_id" class="form-control" required>
          <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>" <?= ($editCar['location_id'] ?? 0) == $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Model Name</label><input type="text" name="name" class="form-control" value="<?= e($editCar['name'] ?? '') ?>" placeholder="e.g. Maruti Suzuki Swift" required></div>
      <div class="form-group"><label>Registration No.</label><input type="text" name="registration_number" class="form-control" value="<?= e($editCar['registration_number'] ?? '') ?>" placeholder="KA-03-DZ-1099" required></div>
      <div class="form-group"><label>Model Year</label><input type="number" name="model_year" class="form-control" value="<?= (int)($editCar['model_year'] ?? date('Y')) ?>" required></div>
      <div class="form-group"><label>Color</label><input type="text" name="color" class="form-control" value="<?= e($editCar['color'] ?? 'Pearl White') ?>" required></div>
      <div class="form-group"><label>Fuel Type</label>
        <select name="fuel_type" class="form-control">
          <?php foreach (['Petrol','Diesel','CNG','Electric','Hybrid'] as $f): ?><option value="<?= $f ?>" <?= ($editCar['fuel_type'] ?? '') === $f ? 'selected' : '' ?>><?= $f ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Transmission</label>
        <select name="transmission" class="form-control">
          <option value="Manual" <?= ($editCar['transmission'] ?? '') === 'Manual' ? 'selected' : '' ?>>Manual</option>
          <option value="Automatic" <?= ($editCar['transmission'] ?? '') === 'Automatic' ? 'selected' : '' ?>>Automatic</option>
        </select>
      </div>
      <div class="form-group"><label>Seats</label><input type="number" name="seating_capacity" class="form-control" value="<?= (int)($editCar['seating_capacity'] ?? 5) ?>" required></div>
      <div class="form-group"><label>Status</label>
        <select name="status" class="form-control">
          <?php foreach (['available','rented','maintenance','inactive'] as $st): ?><option value="<?= $st ?>" <?= ($editCar['status'] ?? 'available') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Upload Images (Multiple)</label><input type="file" name="car_images[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.webp"></div>
    </div>

    <div class="form-grid-3" style="grid-template-columns:repeat(5,1fr);">
      <div class="form-group"><label>Hourly ₹</label><input type="number" step="0.01" name="hourly_rate" class="form-control" value="<?= e((string)($editCar['hourly_rate'] ?? '120')) ?>" required></div>
      <div class="form-group"><label>Daily ₹</label><input type="number" step="0.01" name="daily_rate" class="form-control" value="<?= e((string)($editCar['daily_rate'] ?? '1800')) ?>" required></div>
      <div class="form-group"><label>Weekly ₹</label><input type="number" step="0.01" name="weekly_rate" class="form-control" value="<?= e((string)($editCar['weekly_rate'] ?? '10500')) ?>" required></div>
      <div class="form-group"><label>Discount %</label><input type="number" step="0.01" name="discount_percentage" class="form-control" value="<?= e((string)($editCar['discount_percentage'] ?? '0')) ?>"></div>
      <div class="form-group"><label>Security Deposit ₹</label><input type="number" step="0.01" name="security_deposit" class="form-control" value="<?= e((string)($editCar['security_deposit'] ?? '2500')) ?>" required></div>
    </div>

    <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="2"><?= e($editCar['description'] ?? '') ?></textarea></div>
    <div style="display:flex;justify-content:space-between;align-items:center;">
      <label><input type="checkbox" name="is_featured" <?= !empty($editCar['is_featured']) ? 'checked' : '' ?>> Feature on Homepage</label>
      <button type="submit" class="btn btn-primary"><?= $editCar ? 'Update Vehicle' : 'Add Vehicle to Fleet' ?></button>
    </div>
  </form>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">All Fleet Vehicles (<?= count($cars) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>ID</th><th>Vehicle</th><th>Category</th><th>Hub</th><th>Hourly / Daily / Weekly</th><th>Disc.</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($cars as $c): ?>
          <tr>
            <td><?= (int)$c['id'] ?></td>
            <td><strong><?= e($c['brand_name'] . ' ' . $c['name']) ?></strong><br><small><?= e($c['registration_number']) ?> · <?= e($c['fuel_type']) ?> · <?= e($c['transmission']) ?></small></td>
            <td><?= e($c['category_name']) ?><br><small><?= e(strtoupper($c['collection_type'])) ?></small></td>
            <td><?= e($c['city']) ?></td>
            <td><?= formatINRCompact($c['hourly_rate']) ?> / <?= formatINRCompact($c['daily_rate']) ?> / <?= formatINRCompact($c['weekly_rate']) ?></td>
            <td><?= (float)$c['discount_percentage'] ?>%</td>
            <td><span class="status-badge status-<?= e($c['status']) ?>"><?= e($c['status']) ?></span></td>
            <td>
              <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <a href="<?= e(url('admin/cars/index.php?edit=' . (int)$c['id'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                <a href="<?= e(url('admin/cars/index.php?history=' . (int)$c['id'])) ?>" class="btn btn-outline btn-sm">History</a>
                <?php if ($c['status'] !== 'inactive'): ?>
                  <form method="POST" style="display:inline;" onsubmit="return confirm('Deactivate this vehicle?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="deactivate_car">
                    <input type="hidden" name="car_id" value="<?= (int)$c['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Deactivate</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
