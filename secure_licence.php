<?php
require_once __DIR__ . '/includes/functions.php';

$filename = $_GET['file'] ?? '';
if (!is_string($filename) || !preg_match('/\A[a-f0-9]{24}_\d+\.(?:jpg|png|webp|pdf)\z/', $filename)) {
    http_response_code(404);
    exit;
}

$storedPath = 'assets/uploads/licences/' . $filename;
$isAdmin = isAdminLoggedIn();
if (!$isAdmin && !isCustomerLoggedIn()) {
    requireCustomerAuth();
}

$profileFilter = ['driving_licence_doc_path' => $storedPath];
if (!$isAdmin) {
    $profileFilter['user_id'] = currentCustomerId();
}

if (!mongoOne(getDB(), 'customer_profiles', $profileFilter)) {
    http_response_code(404);
    exit;
}

$filePath = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'licences' . DIRECTORY_SEPARATOR . $filename;
$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mimeTypes = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'pdf' => 'application/pdf',
];
if (!is_file($filePath) || !isset($mimeTypes[$extension])) {
    http_response_code(404);
    exit;
}

$mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($filePath);
if ($mimeType !== $mimeTypes[$extension]) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="licence.' . $extension . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
