<?php
require_once __DIR__ . '/functions.php';
requireAdminAuth();
$admin = currentAdmin();
$flash = getFlash();
$adminPageTitle = $adminPageTitle ?? 'Admin Console – DRIVEZY';
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($adminPageTitle) ?></title>
  <link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body>
<?php if ($flash): ?>
  <div id="php-flash-toast" data-type="<?= e($flash['type']) ?>" data-message="<?= e($flash['message']) ?>"></div>
<?php endif; ?>
<div class="admin-layout">
  <aside class="admin-sidebar">
    <div class="admin-brand">
      <span>DRIVEZY</span>
      <span class="tag">ADMIN</span>
    </div>
    <nav class="admin-nav">
      <div class="admin-nav-label">Overview</div>
      <a href="<?= e(url('admin/dashboard.php')) ?>" class="<?= str_contains($currentUri, '/admin/dashboard.php') ? 'active' : '' ?>">Dashboard &amp; Charts</a>

      <div class="admin-nav-label">Operations</div>
      <a href="<?= e(url('admin/cars/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/cars/') ? 'active' : '' ?>">Vehicles &amp; Pricing</a>
      <a href="<?= e(url('admin/bookings/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/bookings/') ? 'active' : '' ?>">Bookings</a>
      <a href="<?= e(url('admin/customers/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/customers/') ? 'active' : '' ?>">Customers &amp; KYC</a>
      <a href="<?= e(url('admin/payments/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/payments/') ? 'active' : '' ?>">Payments &amp; Refunds</a>

      <div class="admin-nav-label">Fleet &amp; Promos</div>
      <a href="<?= e(url('admin/locations/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/locations/') ? 'active' : '' ?>">Locations</a>
      <a href="<?= e(url('admin/coupons/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/coupons/') ? 'active' : '' ?>">Offers &amp; Coupons</a>
      <a href="<?= e(url('admin/maintenance/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/maintenance/') ? 'active' : '' ?>">Maintenance</a>

      <div class="admin-nav-label">Intelligence</div>
      <a href="<?= e(url('admin/reports/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/reports/') ? 'active' : '' ?>">Reports &amp; CSV</a>
      <a href="<?= e(url('admin/database/index.php')) ?>" class="<?= str_contains($currentUri, '/admin/database/') ? 'active' : '' ?>">Database Overview</a>

      <div class="admin-nav-label">Links</div>
      <a href="<?= e(url('index.php')) ?>" target="_blank">View Customer Site &nearr;</a>
      <a href="<?= e(url('admin/logout.php')) ?>" style="color:#fca5a5;">Logout</a>
    </nav>
  </aside>

  <div class="admin-main">
    <header class="admin-topbar">
      <div style="font-weight:700;font-size:1.05rem;"><?= e($adminPageTitle) ?></div>
      <div style="font-size:0.86rem;color:var(--admin-muted);">
        Signed in as <strong style="color:var(--admin-text);"><?= e($admin['full_name']) ?></strong> (<?= e($admin['role']) ?>)
      </div>
    </header>
    <main class="admin-content">
