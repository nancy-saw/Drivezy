<?php
require_once __DIR__ . '/../includes/functions.php';
unset($_SESSION['admin']);
setFlash('info', 'Admin signed out.');
redirect('admin/index.php');
