<?php
require_once __DIR__ . '/../includes/functions.php';
unset($_SESSION['customer']);
setFlash('info', 'You have been logged out.');
redirect('index.php');
