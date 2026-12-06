<?php
$adminPageTitle = 'Fleet Maintenance Management';
require_once __DIR__ . '/../../includes/admin_header.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrAbort();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_maintenance') {
        $carId = (int)$_POST['car_id'];
        $status = $_POST['status'];
        mongoInsert($pdo, 'maintenance_records', [
            'car_id' => $carId, 'admin_id' => currentAdminId(),
            'maintenance_type' => trim($_POST['maintenance_type']), 'service_date' => $_POST['service_date'],
            'expected_completion_date' => $_POST['expected_completion_date'] ?: null,
            'service_cost' => (float)$_POST['service_cost'], 'status' => $status,
            'notes' => trim($_POST['notes'] ?? ''),
        ]);
        if (in_array($status, ['scheduled', 'in_progress'], true)) {
            mongoUpdate($pdo, 'cars', ['id' => $carId], ['status' => 'maintenance']);
        }
        setFlash('success', 'Maintenance record added. Vehicle availability synced.');
    } elseif ($action === 'update_status') {
        $mId = (int)$_POST['maint_id'];
        $newSt = $_POST['new_status'];
        $rec = mongoOne($pdo, 'maintenance_records', ['id' => $mId]);
        if ($rec) {
            mongoUpdate($pdo, 'maintenance_records', ['id' => $mId], ['status' => $newSt]);
            if (in_array($newSt, ['completed', 'cancelled'], true)) {
                mongoUpdate($pdo, 'cars', ['id' => (int)$rec['car_id'], 'status' => 'maintenance'], ['status' => 'available']);
            } elseif ($newSt === 'in_progress') {
                mongoUpdate($pdo, 'cars', ['id' => (int)$rec['car_id']], ['status' => 'maintenance']);
            }
            setFlash('success', 'Maintenance status updated.');
        }
    }
    redirect('admin/maintenance/index.php');
}

$cars = mongoFind($pdo, 'cars', ['status' => ['$ne' => 'inactive']], ['sort' => ['name' => 1]]);
$records = mongoFind($pdo, 'maintenance_records', [], ['sort' => ['service_date' => -1, 'id' => -1]]);
foreach ($records as &$record) {
    $car = mongoOne($pdo, 'cars', ['id' => (int)$record['car_id']]) ?? [];
    $admin = mongoOne($pdo, 'admins', ['id' => (int)$record['admin_id']]) ?? [];
    $record['car_name'] = $car['name'] ?? '';
    $record['registration_number'] = $car['registration_number'] ?? '';
    $record['admin_name'] = $admin['full_name'] ?? '';
}
unset($record);
?>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">Log Maintenance Record</h3></div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="add_maintenance">
    <div class="form-grid-3">
      <div class="form-group"><label>Vehicle</label>
        <select name="car_id" class="form-control" required>
          <?php foreach ($cars as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['registration_number']) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label>Maintenance Type</label><input type="text" name="maintenance_type" class="form-control" placeholder="Periodic Service / Tyre Change" required></div>
      <div class="form-group"><label>Status</label>
        <select name="status" class="form-control"><option value="in_progress">In Progress</option><option value="scheduled">Scheduled</option><option value="completed">Completed</option></select>
      </div>
      <div class="form-group"><label>Service Date</label><input type="date" name="service_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
      <div class="form-group"><label>Expected Completion</label><input type="date" name="expected_completion_date" class="form-control" value="<?= date('Y-m-d', strtotime('+2 days')) ?>"></div>
      <div class="form-group"><label>Service Cost (₹)</label><input type="number" step="0.01" name="service_cost" class="form-control" value="0"></div>
    </div>
    <div class="form-group"><label>Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
    <button type="submit" class="btn btn-primary">Add Maintenance Record</button>
  </form>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">Maintenance Log (<?= count($records) ?>)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Vehicle</th><th>Service Type</th><th>Dates</th><th>Cost</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($records as $r): ?>
          <tr>
            <td><strong><?= e($r['car_name']) ?></strong><br><small><?= e($r['registration_number']) ?></small></td>
            <td><?= e($r['maintenance_type']) ?><br><small style="color:var(--admin-muted);"><?= e($r['notes']) ?></small></td>
            <td><?= e($r['service_date']) ?> &rarr; <?= e($r['expected_completion_date'] ?? '-') ?></td>
            <td><?= formatINR($r['service_cost']) ?></td>
            <td><span class="status-badge status-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
            <td>
              <?php if (in_array($r['status'], ['scheduled', 'in_progress'], true)): ?>
                <form method="POST" style="display:flex;gap:5px;">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="update_status">
                  <input type="hidden" name="maint_id" value="<?= (int)$r['id'] ?>">
                  <button name="new_status" value="completed" class="btn btn-success btn-sm">Complete</button>
                </form>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
