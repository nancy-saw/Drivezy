<?php
$adminPageTitle = 'Offers & Coupon Management';
require_once __DIR__ . '/../../includes/admin_header.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $action = $_POST['action'] ?? '';
    if ($action === 'create_coupon') {
        $catId = (int)($_POST['applicable_category_id'] ?? 0) ?: null;
        $maxDisc = $_POST['max_discount_amount'] !== '' ? (float)$_POST['max_discount_amount'] : null;
        mongoInsert($pdo, 'coupons', [
            'code' => strtoupper(trim($_POST['code'])), 'title' => trim($_POST['title']),
            'description' => trim($_POST['description'] ?? ''), 'discount_type' => $_POST['discount_type'],
            'discount_value' => (float)$_POST['discount_value'], 'max_discount_amount' => $maxDisc,
            'min_booking_amount' => (float)($_POST['min_booking_amount'] ?? 0),
            'applicable_category_id' => $catId, 'start_date' => $_POST['start_date'],
            'expiry_date' => $_POST['expiry_date'], 'max_usage_total' => (int)($_POST['max_usage_total'] ?? 100),
            'usage_per_customer' => (int)($_POST['usage_per_customer'] ?? 1), 'current_usage_count' => 0, 'is_active' => 1,
        ]);
        setFlash('success', 'Promo coupon created!');
    } elseif ($action === 'toggle') {
        $id = (int)$_POST['coupon_id'];
        $coupon = mongoOne($pdo, 'coupons', ['id' => $id]);
        if ($coupon) mongoUpdate($pdo, 'coupons', ['id' => $id], ['is_active' => empty($coupon['is_active']) ? 1 : 0]);
        setFlash('info', 'Coupon status updated.');
    }
    redirect('admin/coupons/index.php');
}

$categories = mongoFind($pdo, 'car_categories', [], ['sort' => ['sort_order' => 1]]);
$coupons = mongoFind($pdo, 'coupons', [], ['sort' => ['id' => -1]]);
foreach ($coupons as &$coupon) {
    $coupon['category_name'] = isset($coupon['applicable_category_id'])
        ? (mongoOne($pdo, 'car_categories', ['id' => (int)$coupon['applicable_category_id']])['name'] ?? null)
        : null;
}
unset($coupon);
?>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">Create Promotional Coupon</h3></div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create_coupon">
    <div class="form-grid-3">
      <div class="form-group"><label>Coupon Code</label><input type="text" name="code" class="form-control" placeholder="SUMMER20" required></div>
      <div class="form-group"><label>Campaign Title</label><input type="text" name="title" class="form-control" placeholder="Summer Roadtrip 20% Off" required></div>
      <div class="form-group"><label>Applicable Category</label>
        <select name="applicable_category_id" class="form-control">
          <option value="0">All Categories</option>
          <?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Discount Type</label>
        <select name="discount_type" class="form-control"><option value="percentage">Percentage (%)</option><option value="fixed">Fixed Amount (₹)</option></select>
      </div>
      <div class="form-group"><label>Discount Value</label><input type="number" step="0.01" name="discount_value" class="form-control" required></div>
      <div class="form-group"><label>Max Discount (₹)</label><input type="number" step="0.01" name="max_discount_amount" class="form-control" placeholder="Optional"></div>
      <div class="form-group"><label>Min Booking Amount (₹)</label><input type="number" step="0.01" name="min_booking_amount" class="form-control" value="1000"></div>
      <div class="form-group"><label>Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
      <div class="form-group"><label>Expiry Date</label><input type="date" name="expiry_date" class="form-control" value="<?= date('Y-m-d', strtotime('+6 months')) ?>" required></div>
      <div class="form-group"><label>Max Total Uses</label><input type="number" name="max_usage_total" class="form-control" value="100" required></div>
      <div class="form-group"><label>Uses Per Customer</label><input type="number" name="usage_per_customer" class="form-control" value="1" required></div>
      <div class="form-group"><label>Description</label><input type="text" name="description" class="form-control"></div>
    </div>
    <button type="submit" class="btn btn-primary">Create Coupon</button>
  </form>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">All Coupons (<?= count($coupons) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Code</th><th>Title</th><th>Discount</th><th>Min Order</th><th>Category</th><th>Validity</th><th>Usage</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($coupons as $cp): ?>
          <tr>
            <td><code><strong><?= e($cp['code']) ?></strong></code></td>
            <td><?= e($cp['title']) ?></td>
            <td><?= $cp['discount_type'] === 'percentage' ? (int)$cp['discount_value'] . '%' : formatINRCompact($cp['discount_value']) ?></td>
            <td><?= formatINRCompact($cp['min_booking_amount']) ?></td>
            <td><?= e($cp['category_name'] ?? 'All') ?></td>
            <td><small><?= e($cp['start_date']) ?> to <?= e($cp['expiry_date']) ?></small></td>
            <td><?= (int)$cp['current_usage_count'] ?> / <?= (int)$cp['max_usage_total'] ?></td>
            <td><span class="status-badge status-<?= $cp['is_active'] ? 'active' : 'inactive' ?>"><?= $cp['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td>
              <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="coupon_id" value="<?= (int)$cp['id'] ?>">
                <button type="submit" class="btn btn-outline btn-sm"><?= $cp['is_active'] ? 'Disable' : 'Enable' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
