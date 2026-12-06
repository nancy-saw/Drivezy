<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$customer = currentCustomer();
?>
<nav class="navbar">
  <div class="container navbar-inner">
    <a href="<?= e(url('index.php')) ?>" class="brand-logo">
      <span class="logo-mark">D</span>
      <span>DRIVEZY</span>
    </a>

    <ul class="nav-links" id="nav-links">
      <li><a href="<?= e(url('index.php')) ?>" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Home</a></li>
      <li><a href="<?= e(url('cars.php')) ?>" class="<?= $currentPage === 'cars.php' ? 'active' : '' ?>">Explore Cars</a></li>
      <li><a href="<?= e(url('index.php#categories')) ?>">Categories</a></li>
      <li><a href="<?= e(url('cars.php?collection=premium')) ?>">Luxury Collection</a></li>
      <li><a href="<?= e(url('index.php#offers')) ?>">Offers</a></li>
      <li><a href="<?= e(url('index.php#how-it-works')) ?>">How It Works</a></li>
      <li><a href="<?= e(url('index.php#about')) ?>">About Us</a></li>
      <li><a href="<?= e(url('index.php#contact')) ?>">Contact</a></li>
    </ul>

    <div class="nav-actions" id="nav-actions">
      <?php if ($customer): ?>
        <a href="<?= e(url('customer/dashboard.php')) ?>" class="btn btn-outline btn-sm">My Dashboard (<?= e(explode(' ', $customer['full_name'])[0]) ?>)</a>
        <a href="<?= e(url('auth/logout.php')) ?>" class="btn btn-primary btn-sm">Logout</a>
      <?php else: ?>
        <a href="<?= e(url('auth/login.php')) ?>" class="btn btn-outline btn-sm">Login</a>
        <a href="<?= e(url('auth/register.php')) ?>" class="btn btn-primary btn-sm">Register</a>
      <?php endif; ?>
    </div>

    <button class="nav-toggle" type="button" aria-label="Toggle menu" onclick="toggleMobileNav()">&#9776;</button>
  </div>
</nav>
