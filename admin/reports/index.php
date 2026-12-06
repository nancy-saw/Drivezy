<?php
require_once __DIR__ . '/../../includes/functions.php';
requireAdminAuth();

$pdo = getDB();
$reportType = $_GET['type'] ?? 'monthly';

$queries = [
    'daily' => ['title' => 'Daily Revenue Report', 'cols' => ['Date', 'Total Bookings', 'Paid Bookings', 'Revenue (INR)']],
    'monthly' => ['title' => 'Monthly Revenue Report', 'cols' => ['Month', 'Total Bookings', 'Paid Bookings', 'Revenue (INR)']],
    'yearly' => ['title' => 'Yearly Revenue Report', 'cols' => ['Year', 'Total Bookings', 'Completed', 'Revenue (INR)']],
    'bookings' => ['title' => 'Complete Booking Report', 'cols' => ['Reference', 'Customer', 'Vehicle', 'Plan', 'Pickup', 'Return', 'Total (INR)', 'Status']],
    'payments' => ['title' => 'Payment & Method Report', 'cols' => ['Method', 'Transactions', 'Successful', 'Failed', 'Refunded', 'Total Collected (INR)']],
    'utilization' => ['title' => 'Vehicle Utilization & Popularity Report', 'cols' => ['Vehicle', 'Reg No', 'Category', 'Total Bookings', 'Total Revenue (INR)']],
    'cancelled' => ['title' => 'Cancelled & Rejected Bookings Report', 'cols' => ['Reference', 'Customer', 'Vehicle', 'Status', 'Reason', 'Amount (INR)']],
    'customers' => ['title' => 'Customer Spend Report', 'cols' => ['Customer', 'Email', 'Phone', 'Total Bookings', 'Total Paid (INR)']],
];

if (!isset($queries[$reportType])) $reportType = 'monthly';
$current = $queries[$reportType];
$bookings = mongoFind($pdo, 'bookings', [], ['sort' => ['created_at' => -1]]);
$rows = [];
if (in_array($reportType, ['daily', 'monthly', 'yearly'], true)) {
    $groups = [];
    foreach ($bookings as $booking) {
        $timestamp = strtotime($booking['created_at']);
        $key = $reportType === 'daily' ? date('Y-m-d', $timestamp) : ($reportType === 'monthly' ? date('Y-m', $timestamp) : date('Y', $timestamp));
        if (!isset($groups[$key])) $groups[$key] = ['count' => 0, 'paid' => 0, 'completed' => 0, 'revenue' => 0];
        $groups[$key]['count']++;
        if ($booking['payment_status'] === 'paid') {
            $groups[$key]['paid']++;
            $groups[$key]['revenue'] += (float)$booking['total_payable_amount'];
        }
        if ($booking['booking_status'] === 'completed') $groups[$key]['completed']++;
    }
    krsort($groups);
    if ($reportType === 'daily') $groups = array_slice($groups, 0, 30, true);
    foreach ($groups as $key => $group) $rows[] = [$key, $group['count'], $reportType === 'yearly' ? $group['completed'] : $group['paid'], $group['revenue']];
} elseif ($reportType === 'bookings' || $reportType === 'cancelled') {
    foreach ($bookings as $booking) {
        if ($reportType === 'cancelled' && !in_array($booking['booking_status'], ['cancelled', 'rejected'], true)) continue;
        $user = mongoOne($pdo, 'users', ['id' => (int)$booking['user_id']]) ?? [];
        $car = getCarDocument($pdo, (int)$booking['car_id'], false) ?? [];
        $rows[] = $reportType === 'bookings'
            ? [$booking['booking_reference'], $user['full_name'] ?? '', trim(($car['brand_name'] ?? '') . ' ' . ($car['name'] ?? '')), $booking['rental_type'], $booking['pickup_datetime'], $booking['return_datetime'], $booking['total_payable_amount'], $booking['booking_status']]
            : [$booking['booking_reference'], $user['full_name'] ?? '', $car['name'] ?? '', $booking['booking_status'], $booking['cancellation_reason'] ?? 'N/A', $booking['total_payable_amount']];
    }
} elseif ($reportType === 'payments') {
    $groups = [];
    foreach (mongoFind($pdo, 'payments') as $payment) {
        $method = $payment['payment_method'];
        if (!isset($groups[$method])) $groups[$method] = ['total' => 0, 'success' => 0, 'failed' => 0, 'refunded' => 0, 'amount' => 0];
        $groups[$method]['total']++;
        if (isset($groups[$payment['payment_status']])) $groups[$method][$payment['payment_status']]++;
        if ($payment['payment_status'] === 'success') $groups[$method]['amount'] += (float)$payment['amount'];
    }
    foreach ($groups as $method => $group) $rows[] = [strtoupper($method), $group['total'], $group['success'], $group['failed'], $group['refunded'], $group['amount']];
    usort($rows, static fn(array $a, array $b): int => $b[5] <=> $a[5]);
} elseif ($reportType === 'utilization') {
    foreach (mongoFind($pdo, 'cars') as $car) {
        $related = array_values(array_filter($bookings, static fn(array $booking): bool => (int)$booking['car_id'] === (int)$car['id']));
        $category = mongoOne($pdo, 'car_categories', ['id' => (int)$car['category_id']]) ?? [];
        $revenue = array_sum(array_map(static fn(array $booking): float => $booking['payment_status'] === 'paid' ? (float)$booking['total_payable_amount'] : 0, $related));
        $rows[] = [$car['name'], $car['registration_number'], $category['name'] ?? '', count($related), $revenue];
    }
    usort($rows, static fn(array $a, array $b): int => ($b[3] <=> $a[3]) ?: ($b[4] <=> $a[4]));
} elseif ($reportType === 'customers') {
    foreach (mongoFind($pdo, 'users') as $user) {
        $related = array_values(array_filter($bookings, static fn(array $booking): bool => (int)$booking['user_id'] === (int)$user['id']));
        $paid = array_sum(array_map(static fn(array $booking): float => $booking['payment_status'] === 'paid' ? (float)$booking['total_payable_amount'] : 0, $related));
        $rows[] = [$user['full_name'], $user['email'], $user['phone'], count($related), $paid];
    }
    usort($rows, static fn(array $a, array $b): int => $b[4] <=> $a[4]);
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="drivezy_report_' . $reportType . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $current['cols']);
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}

$adminPageTitle = 'Reports & Analytics';
require_once __DIR__ . '/../../includes/admin_header.php';
?>

<div class="panel">
  <div class="panel-header">
    <h3 class="panel-title">Select Report</h3>
    <a href="<?= e(url('admin/reports/index.php?type=' . $reportType . '&export=csv')) ?>" class="btn btn-success btn-sm">Export Current Report (CSV)</a>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <?php foreach ($queries as $k => $q): ?>
      <a href="<?= e(url('admin/reports/index.php?type=' . $k)) ?>" class="btn <?= $reportType === $k ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= e($q['title']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-header"><h3 class="panel-title"><?= e($current['title']) ?> (<?= count($rows) ?> rows)</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><?php foreach ($current['cols'] as $col): ?><th><?= e($col) ?></th><?php endforeach; ?></tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="<?= count($current['cols']) ?>" style="text-align:center;padding:24px;">No data available for this report.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr><?php foreach ($r as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/admin_footer.php'; ?>
