<?php
/**
 * DRIVEZY - Core Helper Functions, Pricing Engine & Availability Validator
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth_guard.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return BASE_URL . ($path === '' ? '/' : '/' . $path);
}

function asset(string $path): string
{
    return url($path);
}

function redirect(string $path): void
{
    header('Location: ' . (str_starts_with($path, 'http') || str_starts_with($path, '/') ? $path : url($path)));
    exit;
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash_toast'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash_toast'])) {
        $flash = $_SESSION['flash_toast'];
        unset($_SESSION['flash_toast']);
        return $flash;
    }
    return null;
}

function formatINR(float|int|string $amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function formatINRCompact(float|int|string $amount): string
{
    $num = (float)$amount;
    if (floor($num) == $num) {
        return '₹' . number_format($num, 0);
    }
    return '₹' . number_format($num, 2);
}

function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getSetting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (mongoFind(getDB(), 'settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            return $default;
        }
    }
    return $cache[$key] ?? $default;
}

function getCarDocument(MongoDB\Database $db, int $carId, bool $includeLocation = true): ?array
{
    $car = mongoOne($db, 'cars', ['id' => $carId]);
    if (!$car) {
        return null;
    }
    $brand = mongoOne($db, 'car_brands', ['id' => (int)$car['brand_id']]);
    $category = mongoOne($db, 'car_categories', ['id' => (int)$car['category_id']]);
    $pricing = mongoOne($db, 'rental_pricing', ['car_id' => $carId]);
    $image = mongoOne($db, 'car_images', ['car_id' => $carId, 'is_primary' => 1], ['sort' => ['sort_order' => 1]]);
    $car = array_merge($pricing ?? [], $car);
    $car['brand_name'] = $brand['name'] ?? '';
    $car['category_name'] = $category['name'] ?? '';
    $car['collection_type'] = $category['collection_type'] ?? 'regular';
    $car['image_path'] = $image['image_path'] ?? null;
    if ($includeLocation) {
        $location = mongoOne($db, 'rental_locations', ['id' => (int)$car['location_id']]);
        $car['location_name'] = $location['name'] ?? '';
        $car['city'] = $location['city'] ?? '';
        $car['location_address'] = $location['address'] ?? '';
    }
    return $car;
}

/**
 * Validate and store an uploaded image/document securely.
 */
function handleSecureUpload(array $file, string $subDir, array $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'], int $maxBytes = 3145728): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'File upload failed or no file selected.'];
    }
    if (($file['size'] ?? 0) > $maxBytes) {
        return ['success' => false, 'error' => 'File exceeds maximum allowed size (3 MB).'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowedMimes, true)) {
        return ['success' => false, 'error' => 'Invalid file type. Allowed: JPG, PNG, WEBP' . (in_array('application/pdf', $allowedMimes, true) ? ', PDF' : '') . '.'];
    }

    $extMap = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];
    $ext = $extMap[$mime] ?? 'bin';

    $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . trim($subDir, '/\\');
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['success' => false, 'error' => 'Failed to create upload directory.'];
    }

    $filename = bin2hex(random_bytes(12)) . '_' . time() . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'error' => 'Could not save uploaded file.'];
    }

    return [
        'success' => true,
        'path'    => 'assets/uploads/' . trim($subDir, '/\\') . '/' . $filename,
    ];
}

/**
 * Check if a vehicle is available for [pickupDatetime, returnDatetime]
 * Checks:
 *   1. Car exists and status is not 'inactive' or 'maintenance'
 *   2. No overlapping confirmed/active bookings (optionally excluding a booking ID)
 *   3. No overlapping scheduled/in_progress maintenance_records
 */
function isCarAvailableForWindow(MongoDB\Database $pdo, int $carId, string $pickupDatetime, string $returnDatetime, ?int $excludeBookingId = null): array
{
    $car = mongoOne($pdo, 'cars', ['id' => $carId]);

    if (!$car) {
        return ['available' => false, 'reason' => 'Vehicle not found.'];
    }
    if ($car['status'] === 'inactive') {
        return ['available' => false, 'reason' => 'This vehicle is currently inactive.'];
    }
    if ($car['status'] === 'maintenance') {
        return ['available' => false, 'reason' => 'This vehicle is currently under maintenance.'];
    }

    $bookingFilter = [
        'car_id' => $carId,
        'booking_status' => ['$in' => ['confirmed', 'active']],
        'pickup_datetime' => ['$lt' => $returnDatetime],
        'return_datetime' => ['$gt' => $pickupDatetime],
    ];
    if ($excludeBookingId !== null) {
        $bookingFilter['id'] = ['$ne' => $excludeBookingId];
    }
    if ($pdo->selectCollection('bookings')->countDocuments($bookingFilter) > 0) {
        return ['available' => false, 'reason' => 'Vehicle is already booked during the selected dates and times.'];
    }

    $pickupDate = substr($pickupDatetime, 0, 10);
    $returnDate = substr($returnDatetime, 0, 10);
    $maintenance = mongoFind($pdo, 'maintenance_records', [
        'car_id' => $carId,
        'status' => ['$in' => ['scheduled', 'in_progress']],
        'service_date' => ['$lte' => $returnDate],
    ]);
    foreach ($maintenance as $record) {
        if (($record['expected_completion_date'] ?? $record['service_date']) >= $pickupDate) {
            return ['available' => false, 'reason' => 'Vehicle has scheduled maintenance during the selected dates.'];
        }
    }

    return ['available' => true, 'reason' => 'Available'];
}

/**
 * Validate a coupon code for a given customer, category, and subtotal.
 */
function validateCouponCode(MongoDB\Database $pdo, string $code, int $userId, int $categoryId, float $subtotalAfterCarDiscount): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['valid' => false, 'message' => 'Please enter a coupon code.'];
    }

    $coupon = mongoOne($pdo, 'coupons', ['code' => $code]);

    if (!$coupon) {
        return ['valid' => false, 'message' => 'Invalid coupon code.'];
    }
    if (!(int)$coupon['is_active']) {
        return ['valid' => false, 'message' => 'This coupon is no longer active.'];
    }

    $today = date('Y-m-d');
    if ($today < $coupon['start_date'] || $today > $coupon['expiry_date']) {
        return ['valid' => false, 'message' => 'This coupon has expired or is not yet active.'];
    }
    if ((int)$coupon['current_usage_count'] >= (int)$coupon['max_usage_total']) {
        return ['valid' => false, 'message' => 'This coupon has reached its maximum redemption limit.'];
    }
    if ($coupon['applicable_category_id'] !== null && (int)$coupon['applicable_category_id'] !== $categoryId) {
        return ['valid' => false, 'message' => 'This coupon is not applicable to this vehicle category.'];
    }
    if ($subtotalAfterCarDiscount < (float)$coupon['min_booking_amount']) {
        return ['valid' => false, 'message' => 'Minimum booking amount of ' . formatINR($coupon['min_booking_amount']) . ' required for this coupon.'];
    }

    if ($pdo->selectCollection('coupon_usage')->countDocuments(['coupon_id' => (int)$coupon['id'], 'user_id' => $userId]) >= (int)$coupon['usage_per_customer']) {
        return ['valid' => false, 'message' => 'You have already used this coupon the maximum number of times.'];
    }

    if ($coupon['discount_type'] === 'percentage') {
        $discount = round($subtotalAfterCarDiscount * ((float)$coupon['discount_value'] / 100), 2);
        if ($coupon['max_discount_amount'] !== null && $discount > (float)$coupon['max_discount_amount']) {
            $discount = (float)$coupon['max_discount_amount'];
        }
    } else {
        $discount = min((float)$coupon['discount_value'], $subtotalAfterCarDiscount);
    }

    return [
        'valid'           => true,
        'coupon'          => $coupon,
        'discount_amount' => round($discount, 2),
        'message'         => 'Coupon "' . $coupon['code'] . '" applied! You save ' . formatINR($discount) . '.',
    ];
}

/**
 * Authoritative Server-Side Rental Price Breakdown Calculator.
 */
function calculateRentalPricing(
    MongoDB\Database $pdo,
    int $carId,
    string $rentalType,
    string $pickupDatetime,
    string $returnDatetime,
    ?string $couponCode = null,
    ?int $userId = null,
    float $additionalCharges = 0.00
): array {
    $car = mongoOne($pdo, 'cars', ['id' => $carId]);
    $pricing = mongoOne($pdo, 'rental_pricing', ['car_id' => $carId]);
    if ($car && $pricing) {
        $car = array_merge($car, $pricing);
    } else {
        $car = null;
    }

    if (!$car) {
        return ['success' => false, 'message' => 'Vehicle pricing not found.'];
    }

    $startTs = strtotime($pickupDatetime);
    $endTs   = strtotime($returnDatetime);
    if (!$startTs || !$endTs || $endTs <= $startTs) {
        return ['success' => false, 'message' => 'Return date & time must be after pickup date & time.'];
    }

    $diffHours = ($endTs - $startTs) / 3600;
    if ($diffHours < 1) {
        return ['success' => false, 'message' => 'Minimum rental duration is 1 hour.'];
    }

    if ($rentalType === 'hourly') {
        $units = (int)ceil($diffHours);
        $unitRate = (float)$car['hourly_rate'];
        $unitLabel = $units === 1 ? '1 Hour' : $units . ' Hours';
    } elseif ($rentalType === 'weekly') {
        $units = max(1, (int)ceil($diffHours / (24 * 7)));
        $unitRate = (float)$car['weekly_rate'];
        $unitLabel = $units === 1 ? '1 Week' : $units . ' Weeks';
    } else {
        $rentalType = 'daily';
        $units = max(1, (int)ceil($diffHours / 24));
        $unitRate = (float)$car['daily_rate'];
        $unitLabel = $units === 1 ? '1 Day' : $units . ' Days';
    }

    $baseAmount = round($units * $unitRate, 2);
    $discountPct = (float)$car['discount_percentage'];
    $carDiscount = round($baseAmount * ($discountPct / 100), 2);
    $afterCarDiscount = round($baseAmount - $carDiscount, 2);

    $couponId = null;
    $couponDiscount = 0.00;
    $couponMessage = null;

    if ($couponCode !== null && trim($couponCode) !== '') {
        if ($userId !== null) {
            $cRes = validateCouponCode($pdo, $couponCode, $userId, (int)$car['category_id'], $afterCarDiscount);
            if (!$cRes['valid']) {
                $couponMessage = $cRes['message'];
            } else {
                $couponId = (int)$cRes['coupon']['id'];
                $couponDiscount = (float)$cRes['discount_amount'];
                $couponMessage = $cRes['message'];
            }
        } else {
            // Guest preview estimation before login
            $today = date('Y-m-d');
            $coupon = mongoOne($pdo, 'coupons', [
                'code' => strtoupper(trim($couponCode)),
                'is_active' => 1,
                'start_date' => ['$lte' => $today],
                'expiry_date' => ['$gte' => $today],
            ]);
            if ($coupon && $afterCarDiscount >= (float)$coupon['min_booking_amount']) {
                $couponId = (int)$coupon['id'];
                if ($coupon['discount_type'] === 'percentage') {
                    $couponDiscount = round($afterCarDiscount * ((float)$coupon['discount_value'] / 100), 2);
                    if ($coupon['max_discount_amount'] !== null && $couponDiscount > (float)$coupon['max_discount_amount']) {
                        $couponDiscount = (float)$coupon['max_discount_amount'];
                    }
                } else {
                    $couponDiscount = min((float)$coupon['discount_value'], $afterCarDiscount);
                }
                $couponMessage = 'Estimated coupon savings: ' . formatINR($couponDiscount);
            } else {
                $couponMessage = 'Coupon not eligible for current subtotal or dates.';
            }
        }
    }

    $taxableAmount = max(0, round($afterCarDiscount - $couponDiscount + $additionalCharges, 2));
    $taxPct = (float)$car['tax_percentage'];
    $taxAmount = round($taxableAmount * ($taxPct / 100), 2);
    $securityDeposit = (float)$car['security_deposit'];
    $totalPayable = round($taxableAmount + $taxAmount + $securityDeposit, 2);

    return [
        'success'                => true,
        'rental_type'            => $rentalType,
        'duration_units'         => $units,
        'duration_label'         => $unitLabel,
        'unit_rate'              => $unitRate,
        'base_amount'            => $baseAmount,
        'discount_percentage'    => $discountPct,
        'discount_amount'        => $carDiscount,
        'after_car_discount'     => $afterCarDiscount,
        'coupon_id'              => $couponId,
        'coupon_discount_amount' => $couponDiscount,
        'coupon_message'         => $couponMessage,
        'additional_charges'     => round($additionalCharges, 2),
        'tax_percentage'         => $taxPct,
        'tax_amount'             => $taxAmount,
        'security_deposit'       => $securityDeposit,
        'total_payable_amount'   => $totalPayable,
    ];
}

function createNotification(MongoDB\Database $pdo, string $recipientType, int $recipientId, string $title, string $message, string $type = 'system', ?string $linkUrl = null): void
{
    mongoInsert($pdo, 'notifications', [
        'recipient_type' => $recipientType,
        'recipient_id' => $recipientId,
        'title' => $title,
        'message' => $message,
        'type' => $type,
        'link_url' => $linkUrl,
    ]);
}
