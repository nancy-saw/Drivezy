<?php
/**
 * DRIVEZY - Dynamic Price Breakdown & Booking Creation API
 */
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDB();
$action = $_REQUEST['action'] ?? 'calculate';

if ($action === 'calculate') {
    $carId      = (int)($_REQUEST['car_id'] ?? 0);
    $rentalType = $_REQUEST['rental_type'] ?? 'daily';
    $pickup     = str_replace('T', ' ', trim($_REQUEST['pickup_datetime'] ?? ''));
    $return     = str_replace('T', ' ', trim($_REQUEST['return_datetime'] ?? ''));
    $couponCode = trim($_REQUEST['coupon_code'] ?? '');

    if (strlen($pickup) === 16) $pickup .= ':00';
    if (strlen($return) === 16) $return .= ':00';

    $pricing = calculateRentalPricing($pdo, $carId, $rentalType, $pickup, $return, $couponCode ?: null, currentCustomerId());
    if (!$pricing['success']) {
        jsonResponse($pricing, 400);
    }

    $avail = isCarAvailableForWindow($pdo, $carId, $pickup, $return);
    $pricing['available'] = $avail['available'];
    $pricing['availability_reason'] = $avail['reason'];

    jsonResponse($pricing);
}

if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCustomerAuth();
    requireCsrfOrAbort();

    $userId     = currentCustomerId();
    $carId      = (int)($_POST['car_id'] ?? 0);
    $pickupLoc  = (int)($_POST['pickup_location_id'] ?? 0);
    $dropoffLoc = (int)($_POST['dropoff_location_id'] ?? 0);
    $rentalType = $_POST['rental_type'] ?? 'daily';
    $pickup     = str_replace('T', ' ', trim($_POST['pickup_datetime'] ?? ''));
    $return     = str_replace('T', ' ', trim($_POST['return_datetime'] ?? ''));
    $couponCode = trim($_POST['coupon_code'] ?? '');
    $notes      = trim($_POST['notes'] ?? '');

    if (strlen($pickup) === 16) $pickup .= ':00';
    if (strlen($return) === 16) $return .= ':00';

    if ($carId <= 0 || $pickupLoc <= 0 || $dropoffLoc <= 0) {
        jsonResponse(['success' => false, 'message' => 'Please select vehicle, pickup, and drop-off locations.'], 400);
    }

    $lockToken = null;
    $couponReserved = false;
    $createdBookingId = null;
    try {
        if (!mongoOne($pdo, 'cars', ['id' => $carId])) {
            jsonResponse(['success' => false, 'message' => 'Vehicle not found.'], 404);
        }
        $lockToken = acquireVehicleLock($pdo, $carId);
        if ($lockToken === null) {
            jsonResponse(['success' => false, 'message' => 'Vehicle is currently being reserved. Please retry shortly.'], 409);
        }
        register_shutdown_function(static function () use ($pdo, $carId, $lockToken): void {
            releaseVehicleLock($pdo, $carId, $lockToken);
        });
        $avail = isCarAvailableForWindow($pdo, $carId, $pickup, $return);
        if (!$avail['available']) {
            jsonResponse(['success' => false, 'message' => $avail['reason']], 409);
        }

        // Verify locations are active
        $activeLocations = $pdo->selectCollection('rental_locations')->countDocuments([
            'id' => ['$in' => array_values(array_unique([$pickupLoc, $dropoffLoc]))],
            'is_active' => 1,
        ]);
        if ($activeLocations < count(array_unique([$pickupLoc, $dropoffLoc]))) {
            jsonResponse(['success' => false, 'message' => 'Selected location is not active.'], 400);
        }

        // Authoritative server-side price calculation
        $pricing = calculateRentalPricing($pdo, $carId, $rentalType, $pickup, $return, $couponCode ?: null, $userId);
        if (!$pricing['success']) {
            jsonResponse($pricing, 400);
        }

        $bookingRef = 'DRZ-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        if ($pricing['coupon_id'] !== null && $pricing['coupon_discount_amount'] > 0) {
            $coupon = mongoOne($pdo, 'coupons', ['id' => (int)$pricing['coupon_id']]);
            $reservation = $pdo->selectCollection('coupons')->updateOne(
                [
                    'id' => (int)$pricing['coupon_id'],
                    'current_usage_count' => ['$lt' => (int)($coupon['max_usage_total'] ?? 0)],
                ],
                ['$inc' => ['current_usage_count' => 1], '$set' => ['updated_at' => date('Y-m-d H:i:s')]]
            );
            if ($reservation->getMatchedCount() === 0) {
                jsonResponse(['success' => false, 'message' => 'This coupon has reached its redemption limit.'], 409);
            }
            $couponReserved = true;
        }

        $booking = mongoInsert($pdo, 'bookings', [
            'booking_reference' => $bookingRef, 'user_id' => $userId, 'car_id' => $carId,
            'pickup_location_id' => $pickupLoc, 'dropoff_location_id' => $dropoffLoc,
            'rental_type' => $pricing['rental_type'], 'pickup_datetime' => $pickup, 'return_datetime' => $return,
            'duration_units' => $pricing['duration_units'], 'base_amount' => $pricing['base_amount'],
            'discount_amount' => $pricing['discount_amount'], 'coupon_id' => $pricing['coupon_id'],
            'coupon_discount_amount' => $pricing['coupon_discount_amount'], 'tax_amount' => $pricing['tax_amount'],
            'additional_charges' => $pricing['additional_charges'], 'security_deposit' => $pricing['security_deposit'],
            'total_payable_amount' => $pricing['total_payable_amount'], 'booking_status' => 'pending',
            'payment_status' => 'unpaid', 'notes' => $notes ?: null,
        ]);
        $bookingId = (int)$booking['id'];
        $createdBookingId = $bookingId;

        if ($pricing['coupon_id'] !== null && $pricing['coupon_discount_amount'] > 0) {
            mongoInsert($pdo, 'coupon_usage', [
                'coupon_id' => $pricing['coupon_id'], 'user_id' => $userId,
                'booking_id' => $bookingId, 'discount_applied' => $pricing['coupon_discount_amount'],
            ]);
        }

        mongoInsert($pdo, 'booking_status_history', [
            'booking_id' => $bookingId, 'old_status' => null, 'new_status' => 'pending',
            'changed_by_type' => 'customer', 'changed_by_id' => $userId,
            'remarks' => 'Booking created; awaiting payment',
        ]);

        jsonResponse([
            'success'           => true,
            'booking_id'        => $bookingId,
            'booking_reference' => $bookingRef,
            'redirect_url'      => url('payment.php?booking_id=' . $bookingId),
        ]);
    } catch (Throwable $e) {
        if ($createdBookingId !== null) {
            $pdo->selectCollection('coupon_usage')->deleteOne(['booking_id' => $createdBookingId]);
            $pdo->selectCollection('booking_status_history')->deleteMany(['booking_id' => $createdBookingId]);
            $pdo->selectCollection('bookings')->deleteOne(['id' => $createdBookingId]);
        }
        if ($couponReserved && isset($pricing['coupon_id'])) {
            $pdo->selectCollection('coupons')->updateOne(
                ['id' => (int)$pricing['coupon_id']],
                ['$inc' => ['current_usage_count' => -1], '$set' => ['updated_at' => date('Y-m-d H:i:s')]]
            );
        }
        error_log('Booking error: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Could not create booking. Please try again.'], 500);
    } finally {
        if ($lockToken !== null) releaseVehicleLock($pdo, $carId, $lockToken);
    }
}

jsonResponse(['success' => false, 'message' => 'Invalid request.'], 400);
