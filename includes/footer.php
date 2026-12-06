<footer class="footer" id="contact">
  <div class="container">
    <div class="footer-grid">
      <div>
        <a href="<?= e(url('index.php')) ?>" class="brand-logo" style="color:#fff;margin-bottom:14px;">
          <span class="logo-mark">D</span>
          <span>DRIVEZY</span>
        </a>
        <p style="font-size:0.9rem;color:#94a3b8;max-width:300px;">
          Smart self-drive car rental &amp; fleet management across India. Transparent hourly, daily, and weekly pricing with zero hidden fees.
        </p>
      </div>
      <div>
        <h4>Quick Links</h4>
        <ul>
          <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
          <li><a href="<?= e(url('cars.php')) ?>">Regular Fleet</a></li>
          <li><a href="<?= e(url('cars.php?collection=premium')) ?>">Luxury &amp; Premium</a></li>
          <li><a href="<?= e(url('index.php#offers')) ?>">Offers &amp; Coupons</a></li>
          <li><a href="<?= e(url('admin/index.php')) ?>">Admin Portal</a></li>
        </ul>
      </div>
      <div>
        <h4>Policies</h4>
        <ul>
          <li><a href="<?= e(url('index.php#faq')) ?>">Cancellation Policy</a></li>
          <li><a href="<?= e(url('index.php#faq')) ?>">Security Deposit Terms</a></li>
          <li><a href="<?= e(url('index.php#faq')) ?>">Fuel &amp; Mileage Policy</a></li>
          <li><a href="<?= e(url('index.php#faq')) ?>">Privacy &amp; Data Protection</a></li>
        </ul>
      </div>
      <div>
        <h4>Contact Us</h4>
        <ul>
          <li>Email: <?= e(getSetting('support_email', 'support@drivezy.in')) ?></li>
          <li>Helpline: <?= e(getSetting('support_phone', '+91 1800 202 3456')) ?></li>
          <li>HQ: Indiranagar, Bengaluru 560038</li>
          <li style="margin-top:10px;color:#60a5fa;">24/7 Roadside Assistance Active</li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> DRIVEZY Smart Car Rental. All rights reserved.</span>
      <span>Built with Core PHP 8+, MongoDB &amp; Chart.js</span>
    </div>
  </div>
</footer>
<script src="<?= e(asset('assets/js/main.js')) ?>"></script>
</body>
</html>
