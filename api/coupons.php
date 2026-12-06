<?php
/**
 * DRIVEZY - Coupon Validation Endpoint
 */
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDB();
$code   = strtoupper(trim($_REQUEST['code'] ?? ''));
$carId  = (int)($_REQUEST['car_id'] ?? 0);
$amount = (float)($_REQUEST['subtotal'] ?? 0);

if ($code === '' || $carId <= 0) {
    jsonResponse(['success' => false, 'valid' => false, 'message' => 'Coupon code and vehicle are required.'], 400);
}

$car = mongoOne($pdo, 'cars', ['id' => $carId]);

if (!$car) {
    jsonResponse(['success' => false, 'valid' => false, 'message' => 'Vehicle not found.'], 404);
}

$userId = currentCustomerId();
if ($userId !== null) {
    $res = validateCouponCode($pdo, $code, $userId, (int)$car['category_id'], $amount);
    jsonResponse(['success' => $res['valid']] + $res);
}

// Guest estimation
$today = date('Y-m-d');
$coupon = mongoOne($pdo, 'coupons', [
    'code' => $code, 'is_active' => 1,
    'start_date' => ['$lte' => $today], 'expiry_date' => ['$gte' => $today],
]);

if (!$coupon) {
    jsonResponse(['success' => false, 'valid' => false, 'message' => 'Invalid or expired coupon code.']);
}
if ($coupon['applicable_category_id'] !== null && (int)$coupon['applicable_category_id'] !== (int)$car['category_id']) {
    jsonResponse(['success' => false, 'valid' => false, 'message' => 'This coupon does not apply to this vehicle category.']);
}
if ($amount < (float)$coupon['min_booking_amount']) {
    jsonResponse(['success' => false, 'valid' => false, 'message' => 'Minimum rental amount of ' . formatINR($coupon['min_booking_amount']) . ' required.']);
}

$disc = $coupon['discount_type'] === 'percentage'
    ? round($amount * ((float)$coupon['discount_value'] / 100), 2)
    : min((float)$coupon['discount_value'], $amount);
if ($coupon['discount_type'] === 'percentage' && $coupon['max_discount_amount'] !== null) {
    $disc = min($disc, (float)$coupon['max_discount_amount']);
}

jsonResponse([
    'success'         => true,
    'valid'           => true,
    'discount_amount' => $disc,
    'message'         => 'Coupon "' . $coupon['code'] . '" will save ' . formatINR($disc) . '.',
]);
