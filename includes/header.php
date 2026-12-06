<?php
require_once __DIR__ . '/functions.php';
$pageTitle = $pageTitle ?? APP_NAME . ' – ' . APP_TAGLINE;
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('assets/css/customer.css')) ?>">
</head>
<body>
<?php if ($flash): ?>
  <div id="php-flash-toast" data-type="<?= e($flash['type']) ?>" data-message="<?= e($flash['message']) ?>"></div>
<?php endif; ?>
<?php require __DIR__ . '/navbar.php'; ?>
