<?php
/**
 * DRIVEZY - DEMO MODE Payment Gateway API
 * Never stores real card numbers, CVVs, or banking credentials.
 */
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'POST required.'], 405);
}

requireCustomerAuth();
requireCsrfOrAbort();

$pdo        = getDB();
$userId     = currentCustomerId();
$bookingId  = (int)($_POST['booking_id'] ?? 0);
$method     = $_POST['payment_method'] ?? 'upi';
$outcome    = $_POST['simulate_outcome'] ?? 'success'; // 'success' or 'failed'

$allowedMethods = ['upi', 'card', 'netbanking', 'cash_on_pickup'];
if (!in_array($method, $allowedMethods, true)) {
    jsonResponse(['success' => false, 'message' => 'Invalid payment method.'], 400);
}

try {
    $booking = mongoOne($pdo, 'bookings', ['id' => $bookingId, 'user_id' => $userId]);

    if (!$booking) {
        jsonResponse(['success' => false, 'message' => 'Booking not found.'], 404);
    }
    $carId = (int)$booking['car_id'];
    $lockToken = acquireVehicleLock($pdo, $carId);
    if ($lockToken === null) {
        jsonResponse(['success' => false, 'message' => 'Vehicle reservation is being updated. Please retry shortly.'], 409);
    }
    register_shutdown_function(static function () use ($pdo, $carId, $lockToken): void {
        releaseVehicleLock($pdo, $carId, $lockToken);
    });
    $booking = mongoOne($pdo, 'bookings', ['id' => $bookingId, 'user_id' => $userId]);
    if ($booking['payment_status'] === 'paid') {
        jsonResponse(['success' => false, 'message' => 'This booking is already paid.'], 400);
    }

    // Re-verify availability before confirming payment
    if ($outcome === 'success') {
        $avail = isCarAvailableForWindow($pdo, (int)$booking['car_id'], $booking['pickup_datetime'], $booking['return_datetime'], $bookingId);
        if (!$avail['available']) {
            jsonResponse(['success' => false, 'message' => 'Sorry, this vehicle was just booked for overlapping dates: ' . $avail['reason']], 409);
        }
    }

    $txnId = 'TXN-DRZ-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $amount = (float)$booking['total_payable_amount'];

    if ($outcome === 'failed') {
        $paymentRecord = [
            'id' => mongoNextId($pdo, 'payments'),
            'transaction_id' => $txnId, 'booking_id' => $bookingId, 'user_id' => $userId,
            'amount' => $amount, 'payment_method' => $method, 'payment_status' => 'failed',
            'gateway_mode' => 'DEMO_MODE',
            'gateway_note' => 'Simulated payment failure triggered by user in DEMO MODE',
            'refund_status' => 'none', 'refund_amount' => 0,
        ];
        $claimed = $pdo->selectCollection('bookings')->updateOne(
            [
                'id' => $bookingId, 'user_id' => $userId,
                'booking_status' => ['$in' => ['pending', 'confirmed']],
                'payment_status' => ['$ne' => 'paid'],
            ],
            ['$set' => ['payment_status' => 'failed', 'last_payment' => $paymentRecord, 'updated_at' => date('Y-m-d H:i:s')]]
        );
        if ($claimed->getMatchedCount() === 0) {
            jsonResponse(['success' => false, 'message' => 'This booking is already paid or unavailable.'], 409);
        }
        mongoInsert($pdo, 'payments', $paymentRecord);

        jsonResponse([
            'success'        => false,
            'payment_status' => 'failed',
            'transaction_id' => $txnId,
            'message'        => 'DEMO MODE: Simulated payment failed. You can retry with another method.',
        ]);
    }

    // Success (or Cash on Pickup confirmed)
    $isCash = ($method === 'cash_on_pickup');
    $payStatus = $isCash ? 'pending' : 'success';
    $bookPayStatus = $isCash ? 'pending' : 'paid';
    $note = $isCash
        ? 'DEMO MODE: Cash on Pickup selected; payable at hub'
        : 'DEMO MODE: Simulated ' . strtoupper($method) . ' payment successful';

    $paymentRecord = [
        'id' => mongoNextId($pdo, 'payments'),
        'transaction_id' => $txnId, 'booking_id' => $bookingId, 'user_id' => $userId,
        'amount' => $amount, 'payment_method' => $method, 'payment_status' => $payStatus,
        'gateway_mode' => 'DEMO_MODE', 'gateway_note' => $note,
        'paid_at' => $isCash ? null : date('Y-m-d H:i:s'),
        'refund_status' => 'none', 'refund_amount' => 0,
    ];
    $paymentId = (int)$paymentRecord['id'];

    $claimed = $pdo->selectCollection('bookings')->updateOne(
        [
            'id' => $bookingId,
            'user_id' => $userId,
            'booking_status' => ['$in' => ['pending', 'confirmed']],
            'payment_status' => ['$in' => ['unpaid', 'failed', 'pending']],
        ],
        ['$set' => [
            'booking_status' => 'confirmed', 'payment_status' => $bookPayStatus,
            'last_payment' => $paymentRecord, 'updated_at' => date('Y-m-d H:i:s'),
        ]]
    );
    if ($claimed->getMatchedCount() === 0) {
        jsonResponse(['success' => false, 'message' => 'This booking is already paid or unavailable.'], 409);
    }
    mongoInsert($pdo, 'payments', $paymentRecord);

    mongoInsert($pdo, 'booking_status_history', [
        'booking_id' => $bookingId, 'old_status' => $booking['booking_status'],
        'new_status' => 'confirmed', 'changed_by_type' => 'system', 'changed_by_id' => $userId,
        'remarks' => $note,
    ]);

    // Generate Invoice
    $invNum = 'INV-DRZ-' . date('Y') . '-' . str_pad((string)$bookingId, 4, '0', STR_PAD_LEFT);
    $discountTotal = (float)$booking['discount_amount'] + (float)$booking['coupon_discount_amount'];
    $invoice = [
        'invoice_number' => $invNum, 'booking_id' => $bookingId, 'payment_id' => $paymentId,
        'user_id' => $userId, 'subtotal' => $booking['base_amount'],
        'discount_total' => $discountTotal, 'tax_total' => $booking['tax_amount'],
        'security_deposit' => $booking['security_deposit'], 'grand_total' => $booking['total_payable_amount'],
        'issued_at' => date('Y-m-d H:i:s'),
    ];
    $oldInvoice = mongoOne($pdo, 'invoices', ['booking_id' => $bookingId]);
    if ($oldInvoice) mongoUpdate($pdo, 'invoices', ['booking_id' => $bookingId], ['payment_id' => $paymentId]);
    else mongoInsert($pdo, 'invoices', $invoice);

    createNotification(
        $pdo,
        'customer',
        $userId,
        'Booking Confirmed: ' . $booking['booking_reference'],
        'Your reservation is confirmed! Transaction ID: ' . $txnId,
        'payment',
        'customer/bookings.php'
    );

    jsonResponse([
        'success'           => true,
        'payment_status'    => $payStatus,
        'transaction_id'    => $txnId,
        'invoice_number'    => $invNum,
        'booking_reference' => $booking['booking_reference'],
        'message'           => 'Payment processed in DEMO MODE! Booking confirmed.',
    ]);
} catch (Throwable $e) {
    error_log('Payment error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Payment processing error.'], 500);
}
