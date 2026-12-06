<?php
/**
 * DRIVEZY - MongoDB connection and document helpers.
 */

require_once __DIR__ . '/config.php';

$autoload = ROOT_PATH . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

function getDB(): MongoDB\Database
{
    static $database = null;
    if ($database !== null) {
        return $database;
    }

    if (!class_exists(MongoDB\Client::class)) {
        http_response_code(500);
        die(
            '<div style="font-family:system-ui,sans-serif;max-width:600px;margin:60px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;border-radius:12px;color:#991b1b;">'
            . '<h2 style="margin-top:0;">MongoDB PHP Driver Not Ready</h2>'
            . '<p>Install the PHP MongoDB extension, then run <code>composer install</code> in the project directory.</p>'
            . '</div>'
        );
    }

    try {
        $client = new MongoDB\Client(MONGODB_URI);
        $database = $client->selectDatabase(DB_NAME);
        $database->command(['ping' => 1]);
    } catch (Throwable $e) {
        error_log('DRIVEZY MongoDB Connection Error: ' . $e->getMessage());
        http_response_code(500);
        die(
            '<div style="font-family:system-ui,sans-serif;max-width:600px;margin:60px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;border-radius:12px;color:#991b1b;">'
            . '<h2 style="margin-top:0;">Database Connection Error</h2>'
            . '<p>Could not connect to the local MongoDB database <strong>' . htmlspecialchars(DB_NAME) . '</strong>.</p>'
            . '<p style="font-size:14px;">Ensure MongoDB is running, install the PHP MongoDB extension and run <code>composer install</code>, then run <code>php database/seed.php</code>.</p>'
            . '</div>'
        );
    }

    return $database;
}

function mongoArray($document): ?array
{
    if ($document === null) {
        return null;
    }
    if ($document instanceof Traversable) {
        $document = iterator_to_array($document);
    } elseif (!is_array($document)) {
        $document = (array)$document;
    }
    foreach ($document as $key => $value) {
        if ($value instanceof Traversable) {
            $document[$key] = mongoArray($value);
        } elseif (is_array($value)) {
            $document[$key] = array_map(static function ($item) {
                return $item instanceof Traversable ? mongoArray($item) : $item;
            }, $value);
        }
    }
    return $document;
}

function mongoFind(MongoDB\Database $db, string $collection, array $filter = [], array $options = []): array
{
    $result = [];
    foreach ($db->selectCollection($collection)->find($filter, $options) as $document) {
        $result[] = mongoArray($document);
    }
    return $result;
}

function mongoOne(MongoDB\Database $db, string $collection, array $filter = [], array $options = []): ?array
{
    return mongoArray($db->selectCollection($collection)->findOne($filter, $options));
}

function mongoInsert(MongoDB\Database $db, string $collection, array $document): array
{
    $now = date('Y-m-d H:i:s');
    $document += ['created_at' => $now, 'updated_at' => $now];
    if (!isset($document['id'])) {
        $document['id'] = mongoNextId($db, $collection);
    }
    $db->selectCollection($collection)->insertOne($document);
    return $document;
}

function mongoNextId(MongoDB\Database $db, string $collection): int
{
    $counter = $db->selectCollection('_counters')->findOneAndUpdate(
        ['_id' => $collection],
        ['$inc' => ['sequence' => 1]],
        ['upsert' => true, 'returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
    );
    return (int)$counter['sequence'];
}

function mongoUpdate(MongoDB\Database $db, string $collection, array $filter, array $changes, array $options = []): int
{
    $changes['updated_at'] = date('Y-m-d H:i:s');
    return $db->selectCollection($collection)->updateOne($filter, ['$set' => $changes], $options)->getModifiedCount();
}

function mongoUpdateMany(MongoDB\Database $db, string $collection, array $filter, array $changes): int
{
    $changes['updated_at'] = date('Y-m-d H:i:s');
    return $db->selectCollection($collection)->updateMany($filter, ['$set' => $changes])->getModifiedCount();
}

function mongoDelete(MongoDB\Database $db, string $collection, array $filter): int
{
    return $db->selectCollection($collection)->deleteOne($filter)->getDeletedCount();
}

function acquireVehicleLock(MongoDB\Database $db, int $carId): ?string
{
    $now = date('Y-m-d H:i:s');
    $token = bin2hex(random_bytes(16));
    $locked = $db->selectCollection('cars')->findOneAndUpdate(
        [
            'id' => $carId,
            '$or' => [
                ['booking_lock_until' => ['$exists' => false]],
                ['booking_lock_until' => ['$lte' => $now]],
            ],
        ],
        ['$set' => ['booking_lock_token' => $token, 'booking_lock_until' => date('Y-m-d H:i:s', time() + 30)]],
        ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
    );
    return $locked ? $token : null;
}

function releaseVehicleLock(MongoDB\Database $db, int $carId, string $token): void
{
    $db->selectCollection('cars')->updateOne(
        ['id' => $carId, 'booking_lock_token' => $token],
        ['$unset' => ['booking_lock_token' => '', 'booking_lock_until' => '']]
    );
}
