<?php
$adminPageTitle = 'Rental Locations Management';
require_once __DIR__ . '/../../includes/admin_header.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_location') {
        $id = (int)($_POST['location_id'] ?? 0);
        $data = [
            trim($_POST['name']), trim($_POST['address']), trim($_POST['city']),
            trim($_POST['state']), trim($_POST['pin_code']), trim($_POST['contact_number']),
            trim($_POST['opening_hours'] ?: '06:00 AM - 11:00 PM'),
            isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($id > 0) {
            mongoUpdate($pdo, 'rental_locations', ['id' => $id], array_combine(['name', 'address', 'city', 'state', 'pin_code', 'contact_number', 'opening_hours', 'is_active'], $data));
            setFlash('success', 'Location updated.');
        } else {
            mongoInsert($pdo, 'rental_locations', array_combine(['name', 'address', 'city', 'state', 'pin_code', 'contact_number', 'opening_hours', 'is_active'], $data));
            setFlash('success', 'New rental hub added.');
        }
    } elseif ($action === 'toggle') {
        $id = (int)$_POST['location_id'];
        $location = mongoOne($pdo, 'rental_locations', ['id' => $id]);
        if ($location) mongoUpdate($pdo, 'rental_locations', ['id' => $id], ['is_active' => empty($location['is_active']) ? 1 : 0]);
        setFlash('info', 'Location status toggled.');
    }
    redirect('admin/locations/index.php');
}

$editLoc = null;
if (isset($_GET['edit'])) {
    $editLoc = mongoOne($pdo, 'rental_locations', ['id' => (int)$_GET['edit']]);
}
$locations = mongoFind($pdo, 'rental_locations', [], ['sort' => ['city' => 1, 'name' => 1]]);
?>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title"><?= $editLoc ? 'Edit Rental Hub #' . (int)$editLoc['id'] : 'Add Rental Hub' ?></h3>
    <?php if ($editLoc): ?><a href="<?= e(url('admin/locations/index.php')) ?>" class="btn btn-outline btn-sm">Cancel Edit</a><?php endif; ?>
  </div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_location">
    <input type="hidden" name="location_id" value="<?= (int)($editLoc['id'] ?? 0) ?>">
    <div class="form-grid-3">
      <div class="form-group"><label>Hub Name</label><input type="text" name="name" class="form-control" value="<?= e($editLoc['name'] ?? '') ?>" placeholder="Chennai - T. Nagar Hub" required></div>
      <div class="form-group"><label>City</label><input type="text" name="city" class="form-control" value="<?= e($editLoc['city'] ?? '') ?>" required></div>
      <div class="form-group"><label>State</label><input type="text" name="state" class="form-control" value="<?= e($editLoc['state'] ?? '') ?>" required></div>
      <div class="form-group"><label>PIN Code</label><input type="text" name="pin_code" class="form-control" value="<?= e($editLoc['pin_code'] ?? '') ?>" required></div>
      <div class="form-group"><label>Contact Number</label><input type="text" name="contact_number" class="form-control" value="<?= e($editLoc['contact_number'] ?? '') ?>" required></div>
      <div class="form-group"><label>Opening Hours</label><input type="text" name="opening_hours" class="form-control" value="<?= e($editLoc['opening_hours'] ?? '06:00 AM - 11:00 PM') ?>"></div>
    </div>
    <div class="form-group"><label>Full Address</label><input type="text" name="address" class="form-control" value="<?= e($editLoc['address'] ?? '') ?>" required></div>
    <div style="display:flex;justify-content:space-between;align-items:center;">
      <label><input type="checkbox" name="is_active" <?= !isset($editLoc) || !empty($editLoc['is_active']) ? 'checked' : '' ?>> Active (Visible to Customers)</label>
      <button type="submit" class="btn btn-primary"><?= $editLoc ? 'Update Location' : 'Save Location' ?></button>
    </div>
  </form>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">All Locations (<?= count($locations) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>ID</th><th>Hub Name</th><th>Address</th><th>City / State / PIN</th><th>Contact</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($locations as $l): ?>
          <tr>
            <td><?= (int)$l['id'] ?></td>
            <td><strong><?= e($l['name']) ?></strong><br><small><?= e($l['opening_hours']) ?></small></td>
            <td><?= e($l['address']) ?></td>
            <td><?= e($l['city'] . ', ' . $l['state'] . ' - ' . $l['pin_code']) ?></td>
            <td><?= e($l['contact_number']) ?></td>
            <td><span class="status-badge status-<?= $l['is_active'] ? 'active' : 'inactive' ?>"><?= $l['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td>
              <div style="display:flex;gap:6px;">
                <a href="<?= e(url('admin/locations/index.php?edit=' . (int)$l['id'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                <form method="POST">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="location_id" value="<?= (int)$l['id'] ?>">
                  <button type="submit" class="btn btn-outline btn-sm"><?= $l['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
