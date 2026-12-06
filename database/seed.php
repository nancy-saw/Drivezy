<?php
/**
 * Import the bundled demo documents once and ensure application indexes.
 *
 * This is intentionally non-destructive: existing collections are not cleared
 * or overwritten, so rerunning setup preserves application data.
 */
require_once __DIR__ . '/../config/database.php';

$db = getDB();
$collections = [
    'users', 'admins', 'customer_profiles', 'car_brands', 'car_categories',
    'rental_locations', 'cars', 'car_images', 'rental_pricing', 'coupons',
    'bookings', 'booking_status_history', 'payments', 'coupon_usage',
    'reviews', 'maintenance_records', 'invoices', 'notifications', 'settings',
];

$indexes = [
    'users' => [['email' => 1], ['phone' => 1], ['status' => 1]],
    'admins' => [['username' => 1], ['email' => 1]],
    'customer_profiles' => [['user_id' => 1]],
    'car_brands' => [['name' => 1], ['slug' => 1]],
    'car_categories' => [['name' => 1], ['slug' => 1], ['collection_type' => 1]],
    'rental_locations' => [['city' => 1], ['is_active' => 1]],
    'cars' => [['registration_number' => 1], ['brand_id' => 1], ['category_id' => 1], ['location_id' => 1], ['status' => 1], ['is_featured' => 1], ['booking_lock_until' => 1]],
    'car_images' => [['car_id' => 1, 'is_primary' => -1, 'sort_order' => 1]],
    'rental_pricing' => [['car_id' => 1]],
    'coupons' => [['code' => 1], ['is_active' => 1, 'start_date' => 1, 'expiry_date' => 1]],
    'bookings' => [['booking_reference' => 1], ['user_id' => 1, 'created_at' => -1], ['car_id' => 1, 'booking_status' => 1, 'pickup_datetime' => 1, 'return_datetime' => 1]],
    'booking_status_history' => [['booking_id' => 1, 'created_at' => -1]],
    'payments' => [['transaction_id' => 1], ['booking_id' => 1], ['user_id' => 1, 'created_at' => -1]],
    'coupon_usage' => [['coupon_id' => 1, 'user_id' => 1], ['booking_id' => 1]],
    'reviews' => [['car_id' => 1, 'is_approved' => 1, 'created_at' => -1]],
    'maintenance_records' => [['car_id' => 1, 'status' => 1, 'service_date' => 1]],
    'invoices' => [['invoice_number' => 1], ['booking_id' => 1]],
    'notifications' => [['recipient_type' => 1, 'recipient_id' => 1, 'created_at' => -1]],
    'settings' => [['setting_key' => 1]],
];
$uniqueIndexes = [
    'users' => [['email' => 1]],
    'admins' => [['username' => 1], ['email' => 1]],
    'customer_profiles' => [['user_id' => 1]],
    'car_brands' => [['name' => 1], ['slug' => 1]],
    'car_categories' => [['name' => 1], ['slug' => 1]],
    'cars' => [['registration_number' => 1]],
    'rental_pricing' => [['car_id' => 1]],
    'coupons' => [['code' => 1]],
    'bookings' => [['booking_reference' => 1]],
    'payments' => [['transaction_id' => 1]],
    'coupon_usage' => [['booking_id' => 1]],
    'invoices' => [['invoice_number' => 1], ['booking_id' => 1]],
    'settings' => [['setting_key' => 1]],
];

foreach ($collections as $collection) {
    $collectionRef = $db->selectCollection($collection);
    $collectionRef->createIndex(['id' => 1], ['unique' => true, 'sparse' => true]);
    foreach ($indexes[$collection] ?? [] as $keys) {
        $unique = in_array($keys, $uniqueIndexes[$collection] ?? [], true);
        $collectionRef->createIndex($keys, $unique ? ['unique' => true, 'sparse' => true] : []);
    }
}

$seedMarker = $db->selectCollection('_setup')->findOne(['_id' => 'demo_seed_v1']);
if (!$seedMarker) {
    $adminPassword = getenv('DRIVEZY_ADMIN_PASSWORD') ?: '';
    if (APP_ENV === 'production' && strlen($adminPassword) < 16) {
        fwrite(STDERR, 'Set DRIVEZY_ADMIN_PASSWORD to a unique password of at least 16 characters before production seeding.' . PHP_EOL);
        exit(1);
    }

    $seedData = json_decode(file_get_contents(__DIR__ . '/demo_seed.json'), true, 512, JSON_THROW_ON_ERROR);
    if (APP_ENV === 'production') {
        foreach ($seedData['admins'] as &$admin) {
            $admin['password_hash'] = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $admin['status'] = 'inactive';
            if (($admin['username'] ?? '') === 'superadmin') {
                $admin['password_hash'] = password_hash($adminPassword, PASSWORD_DEFAULT);
                $admin['status'] = 'active';
            }
        }
        unset($admin);

        foreach ($seedData['users'] as &$user) {
            $user['password_hash'] = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $user['status'] = 'inactive';
        }
        unset($user);
    }

    $defaults = [
        'users' => ['status' => 'active', 'email_verified' => 0],
        'admins' => ['role' => 'manager', 'status' => 'active'],
        'customer_profiles' => ['licence_verification_status' => 'pending'],
        'car_brands' => ['country' => 'India', 'is_active' => 1],
        'car_categories' => ['collection_type' => 'regular', 'description' => null, 'icon' => 'car', 'sort_order' => 0, 'is_active' => 1],
        'rental_locations' => ['opening_hours' => '06:00 AM - 11:00 PM', 'is_active' => 1],
        'cars' => ['seating_capacity' => 5, 'status' => 'available', 'is_featured' => 0, 'popularity_score' => 0],
        'car_images' => ['is_primary' => 0, 'sort_order' => 0],
        'rental_pricing' => ['tax_percentage' => 18, 'late_fee_per_hour' => 0],
        'coupons' => ['max_discount_amount' => null, 'min_booking_amount' => 0, 'applicable_category_id' => null, 'max_usage_total' => 100, 'usage_per_customer' => 1, 'current_usage_count' => 0, 'is_active' => 1],
        'payments' => ['refund_status' => 'none', 'refund_amount' => 0, 'gateway_mode' => 'DEMO_MODE'],
        'reviews' => ['is_approved' => 0],
    ];
    foreach ($collections as $name) {
        if ($db->selectCollection($name)->countDocuments() > 0) continue;
        foreach ($seedData[$name] ?? [] as $document) {
            $document += $defaults[$name] ?? [];
            $document += ['created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')];
            if (!isset($document['id'])) $document['id'] = mongoNextId($db, $name);
            $db->selectCollection($name)->insertOne($document);
        }
    }
    $db->selectCollection('_setup')->insertOne([
        '_id' => 'demo_seed_v1',
        'seeded_at' => date('Y-m-d H:i:s'),
        'source' => 'bundled demo fixtures',
    ]);
}

foreach ($collections as $name) {
    $last = $db->selectCollection($name)->findOne([], ['sort' => ['id' => -1], 'projection' => ['id' => 1]]);
    if ($last && isset($last['id'])) {
        $db->selectCollection('_counters')->updateOne(
            ['_id' => $name],
            ['$max' => ['sequence' => (int)$last['id']]],
            ['upsert' => true]
        );
    }
}

echo 'MongoDB indexes are ready. Demo seed data is ' . ($seedMarker ? 'already present' : 'loaded') . '.' . PHP_EOL;
