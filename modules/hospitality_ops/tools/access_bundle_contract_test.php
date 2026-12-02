<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;

foreach (['db/install.sqlite.sql', 'db/migrations/sqlite/20260811_000001_access_bundles.sql'] as $relative) {
    $sql = (string) file_get_contents(__DIR__ . '/../' . $relative);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            try {
                $pdo->exec($statement);
            } catch (Throwable $e) {
                if (!str_contains(strtolower($e->getMessage()), 'duplicate column')) {
                    throw $e;
                }
            }
        }
    }
}

require_once __DIR__ . '/../lib.php';

$sqliteInsertSql = hos_access_bundle_item_insert_sql('sqlite');
$mysqlInsertSql = hos_access_bundle_item_insert_sql('mysql');
if (!str_starts_with($sqliteInsertSql, 'INSERT OR IGNORE ') || !str_starts_with($mysqlInsertSql, 'INSERT IGNORE ')) {
    throw new RuntimeException('La inserción idempotente de items no distingue SQLite de MySQL.');
}

$pdo->exec("INSERT INTO res_properties (name, code, timezone) VALUES ('Hotel prueba', 'TEST', 'Europe/Madrid')");
$propertyId = (int) $pdo->lastInsertId();
$stmt = $pdo->prepare("INSERT INTO res_units (property_id, unit_code, name) VALUES (?, '1', 'Habitación 1')");
$stmt->execute([$propertyId]);
$unitId = (int) $pdo->lastInsertId();

foreach ([
    ['property_entry', 'Puerta principal', '101'],
    ['property_intermediate', 'Puerta intermedia', '102'],
    ['property_intermediate', 'Segundo paso intermedio', '104'],
    ['unit', 'Habitación 1', '103'],
] as [$role, $label, $externalId]) {
    $stmt = $pdo->prepare("INSERT INTO res_access_devices (property_id, unit_id, provider_key, device_role, device_label, external_device_id) VALUES (?, ?, 'ttlock', ?, ?, ?)");
    $stmt->execute([$propertyId, $unitId, $role, $label, $externalId]);
}

$stmt = $pdo->prepare("INSERT INTO res_reservations (property_id, unit_id, guest_name, checkin_date, checkout_date, arrival_time_expected, departure_time_expected, status, stay_status, payment_status) VALUES (?, ?, 'Ana', '2030-05-10', '2030-05-12', '08:00', '19:00', 'confirmed', 'booked', 'pending')");
$stmt->execute([$propertyId, $unitId]);
$reservation = [
    'id' => (int) $pdo->lastInsertId(),
    'property_id' => $propertyId,
    'unit_id' => $unitId,
    'checkin_date' => '2030-05-10',
    'checkout_date' => '2030-05-12',
    'arrival_time_expected' => '08:00:00',
    'departure_time_expected' => '19:00:00',
];

$unit = hos_fetch_property_unit($pdo, $propertyId, $unitId);
if (!$unit || (int) $unit['property_id'] !== $propertyId) {
    throw new RuntimeException('No se resolvió la relación propiedad-habitación.');
}
if (hos_fetch_property_unit($pdo, $propertyId + 1, $unitId) !== null) {
    throw new RuntimeException('Se aceptó una habitación de otra propiedad.');
}

$targets = hos_fetch_access_bundle_targets($pdo, $propertyId, $unitId);
if (($targets['ok'] ?? false) !== true || count($targets['items'] ?? []) !== 4) {
    throw new RuntimeException('El conjunto TTLock no admite todos los tramos configurados hacia la habitación.');
}

$window = hos_reservation_access_window($pdo, $reservation);
if (($window['ok'] ?? false) !== true || $window['start']->format('Y-m-d H:i') !== '2030-05-10 08:00' || $window['end']->format('Y-m-d H:i') !== '2030-05-12 19:00') {
    throw new RuntimeException('La ventana horaria de acceso no normaliza el formato TIME de MySQL.');
}

if (hos_parse_time('08:00:00') !== '08:00' || hos_parse_time('19:00:59') !== '19:00' || hos_parse_time('24:00:00') !== null) {
    throw new RuntimeException('La normalización horaria no respeta el contrato HH:MM.');
}

echo "hospitality_ops_access_bundle_contract_test: OK\n";
