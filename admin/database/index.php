<?php
$adminPageTitle = 'Database Overview (MongoDB Collections)';
require_once __DIR__ . '/../../includes/admin_header.php';

$db = getDB();
$collections = [
    'users', 'admins', 'customer_profiles', 'car_brands', 'car_categories',
    'rental_locations', 'cars', 'car_images', 'rental_pricing', 'coupons',
    'bookings', 'booking_status_history', 'payments', 'coupon_usage',
    'reviews', 'maintenance_records', 'invoices', 'notifications', 'settings',
];
$collectionCounts = [];
foreach ($collections as $name) {
    $collectionCounts[$name] = $db->selectCollection($name)->countDocuments();
}

$selectedCollection = $_GET['collection'] ?? 'cars';
if (!in_array($selectedCollection, $collections, true)) $selectedCollection = 'cars';
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$documents = mongoFind($db, $selectedCollection, [], ['projection' => ['_id' => 0], 'sort' => ['id' => -1]]);
$fieldNames = [];
foreach ($documents as $document) $fieldNames = array_unique(array_merge($fieldNames, array_keys($document)));
$fieldNames = array_values($fieldNames);
$records = array_values(array_filter($documents, static function (array $document) use ($search): bool {
    return $search === '' || stripos(json_encode($document, JSON_UNESCAPED_UNICODE), $search) !== false;
}));
$totalRows = count($records);
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$records = array_slice($records, ($page - 1) * $perPage, $perPage);
$columnsMeta = [];
foreach ($fieldNames as $field) {
    $sample = null;
    foreach ($documents as $document) {
        if (array_key_exists($field, $document) && $document[$field] !== null) {
            $sample = $document[$field];
            break;
        }
    }
    $type = is_bool($sample) ? 'boolean' : (is_int($sample) ? 'integer' : (is_float($sample) ? 'number' : (is_array($sample) ? 'document/array' : (is_null($sample) ? 'null' : 'string'))));
    $columnsMeta[] = ['Field' => $field, 'Type' => $type, 'Null' => $sample === null ? 'YES' : 'NO'];
}
?>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title">MongoDB Collections in <code><?= e(DB_NAME) ?></code></h3>
    <span style="font-size:0.84rem;color:var(--admin-muted);">Live document counts</span>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px;">
    <?php foreach ($collectionCounts as $collection => $count): ?>
      <a href="<?= e(url('admin/database/index.php?collection=' . $collection)) ?>"
         style="padding:12px 14px;border-radius:10px;border:1px solid <?= $selectedCollection === $collection ? '#2563eb' : '#e2e8f0' ?>;background:<?= $selectedCollection === $collection ? '#eff6ff' : '#f8fafc' ?>;display:flex;justify-content:space-between;align-items:center;">
        <span style="font-weight:700;font-size:0.86rem;color:#0f172a;"><?= e($collection) ?></span>
        <span style="background:#0f172a;color:#fff;padding:2px 8px;border-radius:999px;font-size:0.75rem;font-weight:700;"><?= $count ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title">Collection: <code><?= e($selectedCollection) ?></code> — Documents (<?= $totalRows ?> total)</h3>
    <form method="GET" style="display:flex;gap:8px;">
      <input type="hidden" name="collection" value="<?= e($selectedCollection) ?>">
      <input type="text" name="q" class="form-control" placeholder="Search documents..." value="<?= e($search) ?>" style="width:220px;">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <?php if ($search !== ''): ?><a href="<?= e(url('admin/database/index.php?collection=' . $selectedCollection)) ?>" class="btn btn-outline btn-sm">Clear</a><?php endif; ?>
    </form>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><?php foreach ($fieldNames as $field): ?><th><?= e($field) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php if (!$records): ?>
          <tr><td colspan="<?= max(1, count($fieldNames)) ?>" style="text-align:center;padding:20px;">No matching documents.</td></tr>
        <?php else: foreach ($records as $row): ?>
          <tr><?php foreach ($fieldNames as $field): ?>
            <?php $value = $row[$field] ?? null; ?>
            <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e(is_scalar($value) ? (string)$value : json_encode($value)) ?>">
              <?= $field === 'password_hash' ? '<code>[BCRYPT_HASH]</code>' : e($value === null ? 'NULL' : (is_scalar($value) ? (string)$value : json_encode($value))) ?>
            </td>
          <?php endforeach; ?></tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalPages > 1): ?>
    <div style="display:flex;gap:6px;margin-top:14px;justify-content:flex-end;">
      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a href="<?= e(url('admin/database/index.php?collection=' . $selectedCollection . '&page=' . $p . '&q=' . urlencode($search))) ?>" class="btn <?= $p === $page ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title">Document Fields</h3></div>
  <p style="color:var(--admin-muted);">MongoDB documents are schema-flexible; fields below are inferred from the current collection contents.</p>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Field</th><th>Observed Type</th><th>Nullable</th></tr></thead>
      <tbody><?php foreach ($columnsMeta as $field): ?>
        <tr><td><strong><?= e($field['Field']) ?></strong></td><td><code><?= e($field['Type']) ?></code></td><td><?= e($field['Null']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
