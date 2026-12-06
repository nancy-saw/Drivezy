<?php
/**
 * DRIVEZY - Global Application Configuration
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'DRIVEZY');
define('APP_TAGLINE', 'Smart Car Rental & Fleet Management');
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads');

// Auto-detect BASE_URL for both XAMPP (/Drivzey-CarRental) and php -S (/)
if (!defined('BASE_URL')) {
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: '');
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $relative = trim(substr($appRoot, strlen($docRoot)), '/');
        define('BASE_URL', $relative === '' ? '' : '/' . $relative);
    } else {
        define('BASE_URL', '');
    }
}

// Local MongoDB configuration
define('MONGODB_URI', getenv('DRIVEZY_MONGODB_URI') ?: 'mongodb://127.0.0.1:27017');
define('DB_NAME', getenv('DRIVEZY_DB_NAME') ?: 'drivezy_db');
