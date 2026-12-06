<?php
/**
 * DRIVEZY - Cars & Availability REST Endpoint
 */
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDB();
$action = $_GET['action'] ?? 'list';

if ($action === 'check_availability') {
    $carId  = (int)($_GET['car_id'] ?? 0);
    $pickup = trim($_GET['pickup'] ?? '');
    $return = trim($_GET['return'] ?? '');

    if ($carId <= 0 || $pickup === '' || $return === '') {
        jsonResponse(['success' => false, 'available' => false, 'message' => 'Missing car_id, pickup, or return timestamp.'], 400);
    }

    $res = isCarAvailableForWindow($pdo, $carId, $pickup, $return);
    jsonResponse([
        'success'   => true,
        'available' => $res['available'],
        'message'   => $res['reason'],
    ]);
}

// Default: list active cars
$cars = [];
foreach (mongoFind($pdo, 'cars', ['status' => ['$ne' => 'inactive']], ['sort' => ['popularity_score' => -1]]) as $car) {
    $document = getCarDocument($pdo, (int)$car['id'], false);
    if ($document) {
        $cars[] = array_intersect_key($document, array_flip([
            'id', 'name', 'brand_name', 'category_name', 'collection_type', 'fuel_type',
            'transmission', 'seating_capacity', 'status', 'hourly_rate', 'daily_rate',
            'weekly_rate', 'discount_percentage', 'security_deposit',
        ]));
    }
}
jsonResponse(['success' => true, 'data' => $cars]);
