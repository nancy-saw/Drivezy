<?php
$adminPageTitle = 'Dashboard & Analytics';
require_once __DIR__ . '/../includes/admin_header.php';

$pdo = getDB();

$totalCustomers = $pdo->selectCollection('users')->countDocuments();
$cars = mongoFind($pdo, 'cars', ['status' => ['$ne' => 'inactive']]);
$carStats = ['total_cars' => count($cars), 'available_cars' => 0, 'rented_cars' => 0, 'maintenance_cars' => 0];
foreach ($cars as $car) {
    if ($car['status'] === 'available') $carStats['available_cars']++;
    if ($car['status'] === 'rented') $carStats['rented_cars']++;
    if ($car['status'] === 'maintenance') $carStats['maintenance_cars']++;
}
$bookings = mongoFind($pdo, 'bookings');
$bookStats = ['total_bookings' => count($bookings), 'pending_bookings' => 0, 'confirmed_bookings' => 0, 'completed_bookings' => 0, 'cancelled_bookings' => 0, 'total_revenue' => 0, 'pending_payments' => 0];
$monthly = [];
foreach ($bookings as $booking) {
    $status = $booking['booking_status'];
    if (isset($bookStats[$status . '_bookings'])) $bookStats[$status . '_bookings']++;
    if ($booking['payment_status'] === 'paid') $bookStats['total_revenue'] += (float)$booking['total_payable_amount'];
    elseif (in_array($booking['payment_status'], ['unpaid', 'pending'], true) && $status !== 'cancelled') $bookStats['pending_payments'] += (float)$booking['total_payable_amount'];
    $month = date('Y-m', strtotime($booking['created_at']));
    if (!isset($monthly[$month])) $monthly[$month] = ['m_sort' => $month, 'm_label' => date('M Y', strtotime($month . '-01')), 'booking_count' => 0, 'revenue' => 0];
    $monthly[$month]['booking_count']++;
    if ($booking['payment_status'] === 'paid') $monthly[$month]['revenue'] += (float)$booking['total_payable_amount'];
}
ksort($monthly);
$monthlyRows = array_slice(array_values($monthly), 0, 12);
$catRows = [];
foreach (mongoFind($pdo, 'car_categories') as $category) {
    $catRows[] = ['name' => $category['name'], 'cnt' => $pdo->selectCollection('cars')->countDocuments(['category_id' => (int)$category['id'], 'status' => ['$ne' => 'inactive']])];
}
$rentalCounts = [];
foreach ($bookings as $booking) $rentalCounts[(int)$booking['car_id']] = ($rentalCounts[(int)$booking['car_id']] ?? 0) + 1;
$topCarsRows = [];
foreach (mongoFind($pdo, 'cars', [], ['sort' => ['popularity_score' => -1]]) as $car) $topCarsRows[] = ['name' => $car['name'], 'rentals' => $rentalCounts[(int)$car['id']] ?? 0];
usort($topCarsRows, static fn(array $a, array $b): int => $b['rentals'] <=> $a['rentals']);
$topCarsRows = array_slice($topCarsRows, 0, 6);
$payMethods = [];
foreach (mongoFind($pdo, 'payments') as $payment) $payMethods[$payment['payment_method']] = ($payMethods[$payment['payment_method']] ?? 0) + 1;
$payMethodRows = [];
foreach ($payMethods as $method => $count) $payMethodRows[] = ['payment_method' => $method, 'cnt' => $count];
$customerMonths = [];
foreach (mongoFind($pdo, 'users') as $customer) {
    $month = date('Y-m', strtotime($customer['created_at']));
    $customerMonths[$month] = ($customerMonths[$month] ?? 0) + 1;
}
ksort($customerMonths);
$custGrowthRows = [];
foreach (array_slice($customerMonths, 0, 12, true) as $month => $count) $custGrowthRows[] = ['m_sort' => $month, 'm_label' => date('M Y', strtotime($month . '-01')), 'cnt' => $count];
?>

<div class="kpi-grid">
  <div class="kpi-card"><div class="kpi-label">Total Revenue (Paid)</div><div class="kpi-value" style="color:#16a34a;"><?= formatINRCompact($bookStats['total_revenue']) ?></div><div class="kpi-sub">Pending: <?= formatINRCompact($bookStats['pending_payments']) ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Total Bookings</div><div class="kpi-value"><?= (int)$bookStats['total_bookings'] ?></div><div class="kpi-sub">Pending: <?= (int)$bookStats['pending_bookings'] ?> · Confirmed: <?= (int)$bookStats['confirmed_bookings'] ?></div></div>
  <div class="kpi-card"><div class="kpi-label">Completed / Cancelled</div><div class="kpi-value"><?= (int)$bookStats['completed_bookings'] ?> / <span style="color:#dc2626;"><?= (int)$bookStats['cancelled_bookings'] ?></span></div><div class="kpi-sub">All-time trip outcomes</div></div>
  <div class="kpi-card"><div class="kpi-label">Registered Customers</div><div class="kpi-value"><?= $totalCustomers ?></div><div class="kpi-sub">Active &amp; onboarding</div></div>
  <div class="kpi-card"><div class="kpi-label">Total Active Fleet</div><div class="kpi-value"><?= (int)$carStats['total_cars'] ?></div><div class="kpi-sub">Regular + Luxury</div></div>
  <div class="kpi-card"><div class="kpi-label">Available Cars</div><div class="kpi-value" style="color:#2563eb;"><?= (int)$carStats['available_cars'] ?></div><div class="kpi-sub">Ready for dispatch</div></div>
  <div class="kpi-card"><div class="kpi-label">Currently Rented</div><div class="kpi-value" style="color:#d97706;"><?= (int)$carStats['rented_cars'] ?></div><div class="kpi-sub">On active trips</div></div>
  <div class="kpi-card"><div class="kpi-label">In Maintenance</div><div class="kpi-value" style="color:#dc2626;"><?= (int)$carStats['maintenance_cars'] ?></div><div class="kpi-sub">Blocked from new bookings</div></div>
</div>

<div class="charts-grid">
  <div class="panel"><div class="panel-header"><h3 class="panel-title">Monthly Revenue (₹)</h3></div><canvas id="chartRevenue" height="140"></canvas></div>
  <div class="panel"><div class="panel-header"><h3 class="panel-title">Booking Trends</h3></div><canvas id="chartBookings" height="140"></canvas></div>
  <div class="panel"><div class="panel-header"><h3 class="panel-title">Vehicle Category Distribution</h3></div><canvas id="chartCategories" height="140"></canvas></div>
  <div class="panel"><div class="panel-header"><h3 class="panel-title">Most Rented Cars</h3></div><canvas id="chartTopCars" height="140"></canvas></div>
  <div class="panel"><div class="panel-header"><h3 class="panel-title">Payment Method Distribution</h3></div><canvas id="chartPayMethods" height="140"></canvas></div>
  <div class="panel"><div class="panel-header"><h3 class="panel-title">Customer Growth</h3></div><canvas id="chartCustomers" height="140"></canvas></div>
</div>

<script>
(function() {
  const monthly = <?= json_encode($monthlyRows) ?>;
  const cats = <?= json_encode($catRows) ?>;
  const topCars = <?= json_encode($topCarsRows) ?>;
  const payMethods = <?= json_encode($payMethodRows) ?>;
  const custGrowth = <?= json_encode($custGrowthRows) ?>;

  new Chart(document.getElementById('chartRevenue'), {
    type: 'bar',
    data: { labels: monthly.map(r => r.m_label), datasets: [{ label: 'Revenue (₹)', data: monthly.map(r => Number(r.revenue)), backgroundColor: '#2563eb', borderRadius: 6 }] }
  });

  new Chart(document.getElementById('chartBookings'), {
    type: 'line',
    data: { labels: monthly.map(r => r.m_label), datasets: [{ label: 'Bookings', data: monthly.map(r => Number(r.booking_count)), borderColor: '#f97316', backgroundColor: 'rgba(249,115,22,0.15)', fill: true, tension: 0.35 }] }
  });

  new Chart(document.getElementById('chartCategories'), {
    type: 'doughnut',
    data: { labels: cats.map(r => r.name), datasets: [{ data: cats.map(r => Number(r.cnt)), backgroundColor: ['#2563eb','#0ea5e9','#10b981','#f59e0b','#8b5cf6','#d97706'] }] }
  });

  new Chart(document.getElementById('chartTopCars'), {
    type: 'bar',
    data: { labels: topCars.map(r => r.name), datasets: [{ label: 'Total Rentals', data: topCars.map(r => Number(r.rentals)), backgroundColor: '#0f172a', borderRadius: 6 }] },
    options: { indexAxis: 'y' }
  });

  new Chart(document.getElementById('chartPayMethods'), {
    type: 'pie',
    data: { labels: payMethods.map(r => r.payment_method.toUpperCase()), datasets: [{ data: payMethods.map(r => Number(r.cnt)), backgroundColor: ['#2563eb','#16a34a','#f59e0b','#8b5cf6'] }] }
  });

  new Chart(document.getElementById('chartCustomers'), {
    type: 'line',
    data: { labels: custGrowth.map(r => r.m_label), datasets: [{ label: 'New Customers', data: custGrowth.map(r => Number(r.cnt)), borderColor: '#16a34a', tension: 0.3 }] }
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
