<?php
declare(strict_types=1);

define('HOSPITALITY_OPS_TESTING', true);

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

hos_bootstrap($pdo);

$pdo->exec("CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL, phone TEXT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL, phone TEXT NULL, converted_client_id INTEGER NULL)");

$propertyId = hos_primary_property_id($pdo);
$pdo->prepare("UPDATE res_properties SET name = 'Hotel MVP', code = 'MVP', timezone = 'Europe/Madrid' WHERE id = ?")->execute([$propertyId]);
$primaryCount = (int) $pdo->query("SELECT COUNT(*) FROM res_properties WHERE is_active = 1")->fetchColumn();
if ($primaryCount !== 1 || hos_primary_property_id($pdo) !== $propertyId) {
    throw new RuntimeException('El bootstrap no garantiza un único alojamiento operativo estable.');
}
$stmt = $pdo->prepare("INSERT INTO res_units (property_id, unit_code, name) VALUES (?, '1', 'Habitación 1')");
$stmt->execute([$propertyId]);
$unitId = (int) $pdo->lastInsertId();

foreach ([
    ['property_entry', 'Puerta principal', '101'],
    ['property_intermediate', 'Puerta intermedia', '102'],
    ['unit', 'Habitación 1', '103'],
] as [$role, $label, $externalId]) {
    $stmt = $pdo->prepare("INSERT INTO res_access_devices (property_id, unit_id, provider_key, device_role, device_label, external_device_id) VALUES (?, ?, 'ttlock', ?, ?, ?)");
    $stmt->execute([$propertyId, $unitId, $role, $label, $externalId]);
}

$stmt = $pdo->prepare("INSERT INTO res_reservations (property_id, unit_id, guest_name, checkin_date, checkout_date, arrival_time_expected, departure_time_expected, status, stay_status, payment_status) VALUES (?, ?, 'Ana', '2030-05-10', '2030-05-12', '08:00', '19:00', 'confirmed', 'booked', 'pending')");
$stmt->execute([$propertyId, $unitId]);
$reservationId = (int) $pdo->lastInsertId();

$calendarPayload = hos_fetch_calendar_data($pdo, '2030-05-01', '2030-06-01', $propertyId);
$reservationEvent = array_values(array_filter($calendarPayload['events'] ?? [], static fn(array $event): bool => ($event['type'] ?? '') === 'reservation'))[0] ?? null;
if (!is_array($reservationEvent) || ($reservationEvent['start'] ?? '') !== '2030-05-10T08:00:00' || ($reservationEvent['end'] ?? '') !== '2030-05-12T19:00:00' || ($reservationEvent['allDay'] ?? true) !== false) {
    throw new RuntimeException('El planificador no proyecta la estancia con sus fechas y horas operativas.');
}
$stmt = $pdo->prepare("INSERT INTO res_maintenance_blocks (property_id, unit_id, block_type, title, start_date, end_date, status) VALUES (?, ?, 'maintenance', 'Reparación', '2030-05-20', '2030-05-21', 'active')");
$stmt->execute([$propertyId, $unitId]);
$stmt = $pdo->prepare("INSERT INTO res_maintenance_blocks (property_id, unit_id, block_type, title, start_date, end_date, status) VALUES (?, ?, 'maintenance', 'Bloqueo cerrado', '2030-05-22', '2030-05-22', 'done')");
$stmt->execute([$propertyId, $unitId]);
$calendarPayload = hos_fetch_calendar_data($pdo, '2030-05-01', '2030-06-01', $propertyId);
$blockEvent = array_values(array_filter($calendarPayload['events'] ?? [], static fn(array $event): bool => ($event['type'] ?? '') === 'block'))[0] ?? null;
if (!is_array($blockEvent) || ($blockEvent['start'] ?? '') !== '2030-05-20' || ($blockEvent['end'] ?? '') !== '2030-05-22' || ($blockEvent['backgroundColor'] ?? '') !== '#ef4444' || count(array_filter($calendarPayload['events'] ?? [], static fn(array $event): bool => ($event['type'] ?? '') === 'block')) !== 1) {
    throw new RuntimeException('El calendario debe mostrar en rojo solo los bloqueos operativos que dejan la habitación no disponible.');
}
if (!hos_has_reservation_datetime_overlap($pdo, $unitId, '2030-05-12', '2030-05-13', '18:00', '10:00')) {
    throw new RuntimeException('La disponibilidad debe rechazar un solape parcial de fecha y hora.');
}
if (hos_has_reservation_datetime_overlap($pdo, $unitId, '2030-05-12', '2030-05-13', '19:00', '10:00')) {
    throw new RuntimeException('La disponibilidad debe admitir una llegada justo tras la salida previa.');
}
$stmt = $pdo->prepare("INSERT INTO res_reservations (property_id, unit_id, guest_name, checkin_date, checkout_date, arrival_time_expected, departure_time_expected, status, stay_status, payment_status) VALUES (?, ?, 'Bruno', '2030-06-01', '2030-06-02', '08:00', '19:00', 'confirmed', 'booked', 'pending')");
$stmt->execute([$propertyId, $unitId]);
$delayedOps = hos_fetch_arrivals_departures($pdo, '2030-06-01', $propertyId, '2030-06-01 08:01:00');
if (count($delayedOps['delayed'] ?? []) !== 1) {
    throw new RuntimeException('Llegadas y salidas debe identificar una llegada retrasada al superar la hora prevista.');
}
$overdueCheckins = hos_process_overdue_checkins($pdo, '2030-06-01 08:01:00');
if ((int) ($overdueCheckins['processed'] ?? 0) !== 1) {
    throw new RuntimeException('El cron de Hospedaje debe procesar cada check-in retrasado.');
}

$GLOBALS['hospitality_ops_ttlock_api_mock'] = static function (string $path, array $params): array {
    if ($path === '/v3/lock/listKeyboardPwd') {
        return ['ok' => true, 'data' => ['list' => []]];
    }
    if ($path === '/v3/keyboardPwd/add') {
        return ['ok' => true, 'data' => ['keyboardPwdId' => (string) (9000 + (int) ($params['lockId'] ?? 0))]];
    }
    if ($path === '/v3/keyboardPwd/delete') {
        return ['ok' => true, 'data' => ['errcode' => 0]];
    }
    throw new RuntimeException('Ruta TTLock no simulada: ' . $path);
};

$provision = hos_provision_access_bundle($pdo, $reservationId);
if (($provision['ok'] ?? false) !== true) {
    throw new RuntimeException('No se pudo provisionar el paquete MVP: ' . (string) ($provision['error'] ?? 'sin detalle'));
}
$bundle = hos_fetch_access_bundle($pdo, $reservationId);
$items = hos_fetch_access_bundle_items($pdo, (int) ($bundle['id'] ?? 0));
$credentials = hos_fetch_access_credentials($pdo, ['reservation_id' => $reservationId, 'provider_key' => 'ttlock']);
if (($bundle['status'] ?? '') !== 'active' || count($items) !== 3 || count($credentials) !== 3) {
    throw new RuntimeException('El paquete no generó tres credenciales activas.');
}
if (count(array_filter($items, static fn(array $item): bool => (string) ($item['status'] ?? '') === 'active')) !== 3) {
    throw new RuntimeException('No quedaron activas las tres cerraduras del paquete.');
}
if ((string) ($bundle['valid_from'] ?? '') !== '2030-05-10 08:00:00' || (string) ($bundle['valid_until'] ?? '') !== '2030-05-12 19:00:00') {
    throw new RuntimeException('La ventana persistida del paquete no coincide con la reserva.');
}

$retry = hos_provision_access_bundle($pdo, $reservationId);
if (($retry['ok'] ?? false) !== true || count(hos_fetch_access_credentials($pdo, ['reservation_id' => $reservationId, 'provider_key' => 'ttlock'])) !== 3) {
    throw new RuntimeException('El reintento idempotente duplicó o perdió credenciales.');
}

$pdo->prepare("UPDATE res_reservations SET status = 'checked_in', stay_status = 'checked_in' WHERE id = ?")->execute([$reservationId]);
$pdo->prepare("UPDATE res_units SET status = 'occupied', clean_status = 'not_required' WHERE id = ?")->execute([$unitId]);
$checkedIn = hos_fetch_reservation($pdo, $reservationId);
$occupied = hos_fetch_unit($pdo, $unitId);
if (($checkedIn['status'] ?? '') !== 'checked_in' || ($checkedIn['stay_status'] ?? '') !== 'checked_in' || ($occupied['status'] ?? '') !== 'occupied') {
    throw new RuntimeException('El check-in no dejó la estancia y la habitación en estado operativo.');
}

$pdo->prepare("UPDATE res_reservations SET status = 'checked_out', stay_status = 'checked_out' WHERE id = ?")->execute([$reservationId]);
$pdo->prepare("UPDATE res_units SET status = 'pending_cleaning', clean_status = 'pending' WHERE id = ?")->execute([$unitId]);
$checkedOut = hos_fetch_reservation($pdo, $reservationId);
$pendingCleaning = hos_fetch_unit($pdo, $unitId);
if (($checkedOut['status'] ?? '') !== 'checked_out' || ($checkedOut['stay_status'] ?? '') !== 'checked_out' || ($pendingCleaning['status'] ?? '') !== 'pending_cleaning' || ($pendingCleaning['clean_status'] ?? '') !== 'pending') {
    throw new RuntimeException('El check-out no dejó la habitación pendiente de limpieza.');
}

$revoke = hos_revoke_access_bundle($pdo, $reservationId);
if (($revoke['ok'] ?? false) !== true) {
    throw new RuntimeException('No se pudo revocar el paquete MVP: ' . (string) ($revoke['error'] ?? 'sin detalle'));
}
$bundle = hos_fetch_access_bundle($pdo, $reservationId);
$items = hos_fetch_access_bundle_items($pdo, (int) ($bundle['id'] ?? 0));
$credentials = hos_fetch_access_credentials($pdo, ['reservation_id' => $reservationId, 'provider_key' => 'ttlock']);
if (($bundle['status'] ?? '') !== 'revoked' || count(array_filter($items, static fn(array $item): bool => (string) ($item['status'] ?? '') === 'revoked')) !== 3 || count(array_filter($credentials, static fn(array $credential): bool => (string) ($credential['status'] ?? '') === 'revoked')) !== 3) {
    throw new RuntimeException('El check-out lógico no dejó revocadas las tres credenciales.');
}

echo "hospitality_ops_mvp_flow_contract_test: OK\n";
