<?php

declare(strict_types=1);

define('HOSPITALITY_OPS_TESTING', true);
if (!defined('APP_CRYPTO_KEY')) {
    define('APP_CRYPTO_KEY', str_repeat('hospitality-test-key-', 2));
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$executeSql = static function (PDO $pdo, string $path): void {
    $sql = (string) file_get_contents($path);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
};

$tableColumns = static function (PDO $pdo, string $table): array {
    $rows = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return array_column($rows, 'name');
};

$moduleRoot = dirname(__DIR__);
$fresh = new PDO('sqlite::memory:');
$fresh->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$fresh->exec('PRAGMA foreign_keys = ON');
$GLOBALS['pdo'] = $fresh;
$GLOBALS['nexgestion_db_bootstrapped'] = true;

$executeSql($fresh, $moduleRoot . '/db/install.sqlite.sql');
$executeSql($fresh, $moduleRoot . '/db/migrations/sqlite/20260812_000004_compliance_records.sql');
$executeSql($fresh, $moduleRoot . '/db/migrations/sqlite/20260813_000005_reservation_guests.sql');
require_once $moduleRoot . '/lib.php';

$expectedTables = [
    'res_hospitality_operators',
    'res_hospitality_establishments',
    'res_stay_records',
    'res_travelers',
    'res_entry_forms',
    'res_compliance_snapshots',
    'res_compliance_audit_log',
];
foreach ($expectedTables as $table) {
    $stmt = $fresh->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
    $stmt->execute([$table]);
    $assert((int) $stmt->fetchColumn() === 1, 'Falta la tabla contractual ' . $table . '.');
}
$travelerColumns = $tableColumns($fresh, 'res_travelers');
foreach (['sex_code', 'document_type', 'nationality_code', 'residence_country_code'] as $plaintextIdentityColumn) {
    $assert(!in_array($plaintextIdentityColumn, $travelerColumns, true), 'El viajero expone en claro ' . $plaintextIdentityColumn . '.');
    $assert(in_array($plaintextIdentityColumn . '_enc', $travelerColumns, true), 'Falta la columna cifrada ' . $plaintextIdentityColumn . '_enc.');
}
$auditColumns = $tableColumns($fresh, 'res_compliance_audit_log');
$assert(in_array('metadata_safe_json', $auditColumns, true) && !in_array('metadata_json', $auditColumns, true), 'La auditoría no distingue metadata técnica libre de PII.');

foreach (['res_entry_forms', 'res_compliance_snapshots', 'res_compliance_audit_log'] as $appendOnlyTable) {
    $assert(!in_array('updated_at', $tableColumns($fresh, $appendOnlyTable), true), $appendOnlyTable . ' no debe exponer updated_at.');
}

foreach ($expectedTables as $table) {
    $columns = $tableColumns($fresh, $table);
    foreach (['cvv', 'pan', 'iban', 'card_number', 'card_expiry', 'document_image', 'document_copy'] as $forbiddenColumn) {
        $assert(!in_array($forbiddenColumn, $columns, true), $table . ' contiene el campo prohibido ' . $forbiddenColumn . '.');
    }
}

$plainDocument = '12345678Z';
$encryptedDocument = hos_sensitive_encrypt_string($plainDocument);
$assert(str_starts_with($encryptedDocument, 'enc:v1:'), 'La PII no usa el formato cifrado del framework.');
$assert(!str_contains($encryptedDocument, $plainDocument), 'El documento aparece en el ciphertext.');
$assert(hos_sensitive_decrypt_string($encryptedDocument) === $plainDocument, 'La PII cifrada no se recupera con la clave vigente.');

$plaintextRejected = false;
try {
    hos_sensitive_decrypt_string($plainDocument);
} catch (RuntimeException $e) {
    $plaintextRejected = true;
}
$assert($plaintextRejected, 'El wrapper aceptó PII en texto plano.');

$unsupportedCipherVersionRejected = false;
try {
    hos_sensitive_decrypt_string('enc:v2:dGVzdA==');
} catch (RuntimeException $e) {
    $unsupportedCipherVersionRejected = true;
}
$assert($unsupportedCipherVersionRejected, 'El wrapper aceptó una versión criptográfica que el core no descifra.');

$snapshotA = hos_compliance_snapshot_payload(['traveler' => ['surname' => 'López', 'name' => 'Ana'], 'count' => 2]);
$snapshotB = hos_compliance_snapshot_payload(['count' => 2, 'traveler' => ['name' => 'Ana', 'surname' => 'López']]);
$assert($snapshotA['payload_hash'] === $snapshotB['payload_hash'], 'El hash cambia con el orden de claves del mismo payload.');
$assert(hos_sensitive_decrypt_string($snapshotA['payload_snapshot_enc']) === '{"count":2,"traveler":{"name":"Ana","surname":"López"}}', 'El snapshot canónico no conserva el payload esperado.');

$fresh->exec("INSERT INTO res_properties (name, code, timezone) VALUES ('Hotel prueba', 'LEGAL', 'Europe/Madrid')");
$propertyId = (int) $fresh->lastInsertId();
$stmt = $fresh->prepare("INSERT INTO res_units (property_id, unit_code, name) VALUES (?, '101', 'Habitación 101')");
$stmt->execute([$propertyId]);
$unitId = (int) $fresh->lastInsertId();
$stmt = $fresh->prepare("INSERT INTO res_reservations (property_id, unit_id, guest_name, checkin_date, checkout_date, status, stay_status, payment_status) VALUES (?, ?, 'Huésped legado', '2030-05-10', '2030-05-12', 'confirmed', 'booked', 'pending')");
$stmt->execute([$propertyId, $unitId]);
$reservationId = (int) $fresh->lastInsertId();

$stmt = $fresh->prepare('INSERT INTO res_hospitality_operators (property_id, legal_name_enc, tax_id_enc, municipality, province, contact_email_enc) VALUES (?, ?, ?, ?, ?, ?)');
$stmt->execute([
    $propertyId,
    hos_sensitive_encrypt_string('Hotel Ejemplo SL'),
    hos_sensitive_encrypt_string('B12345678'),
    'Madrid',
    'Madrid',
    hos_sensitive_encrypt_string('legal@example.test'),
]);
$operatorId = (int) $fresh->lastInsertId();

$stmt = $fresh->prepare('INSERT INTO res_hospitality_establishments (property_id, operator_id, establishment_type, display_name, address_line, postal_code, city, province, room_count, has_internet, valid_from) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([$propertyId, $operatorId, 'hotel', 'Hotel prueba', 'Calle Prueba 1', '28001', 'Madrid', 'Madrid', 1, 1, '2030-01-01']);

$stmt = $fresh->prepare('INSERT INTO res_stay_records (reservation_id, property_id, contract_reference, contract_date, planned_checkin_at, planned_checkout_at, traveler_count, retention_until) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([$reservationId, $propertyId, 'HOS-2030-0001', '2030-05-01', '2030-05-10 08:00:00', '2030-05-12 19:00:00', 2, '2033-05-12 19:00:00']);
$stayRecordId = (int) $fresh->lastInsertId();

$stmt = $fresh->prepare('INSERT INTO res_travelers (stay_record_id, is_primary, given_name_enc, first_surname_enc, document_type_enc, document_number_enc, nationality_code_enc, birth_date_enc, is_minor, signature_required, verification_status, verification_method, verified_at) VALUES (?, 1, ?, ?, ?, ?, ?, ?, 0, 1, ?, ?, ?)');
$stmt->execute([
    $stayRecordId,
    hos_sensitive_encrypt_string('Ana'),
    hos_sensitive_encrypt_string('López'),
    hos_sensitive_encrypt_string('dni'),
    $encryptedDocument,
    hos_sensitive_encrypt_string('ES'),
    hos_sensitive_encrypt_string('1990-01-02'),
    'verified',
    'visual_document',
    '2030-05-10 08:05:00',
]);
$adultTravelerId = (int) $fresh->lastInsertId();

$stmt = $fresh->prepare('INSERT INTO res_travelers (stay_record_id, given_name_enc, first_surname_enc, birth_date_enc, is_minor, signature_required, responsible_traveler_id, relationship_to_responsible_enc) VALUES (?, ?, ?, ?, 1, 0, ?, ?)');
$stmt->execute([
    $stayRecordId,
    hos_sensitive_encrypt_string('Leo'),
    hos_sensitive_encrypt_string('López'),
    hos_sensitive_encrypt_string('2020-03-04'),
    $adultTravelerId,
    hos_sensitive_encrypt_string('progenitor'),
]);

$formPayload = hos_compliance_snapshot_payload(['traveler_id' => $adultTravelerId, 'contract_reference' => 'HOS-2030-0001']);
$signatureEvidence = hos_sensitive_encrypt_string('{"stroke_count":3,"format":"signature_pad_v1"}');
$stmt = $fresh->prepare('INSERT INTO res_entry_forms (stay_record_id, traveler_id, form_reference, content_snapshot_enc, content_hash, signature_method, signature_evidence_enc, signature_hash, signed_at, retention_until) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([
    $stayRecordId,
    $adultTravelerId,
    'PART-2030-0001-01',
    $formPayload['payload_snapshot_enc'],
    $formPayload['payload_hash'],
    'signature_pad',
    $signatureEvidence,
    hash('sha256', hos_sensitive_decrypt_string($signatureEvidence)),
    '2030-05-10 08:10:00',
    '2033-05-12 19:00:00',
]);

$stmt = $fresh->prepare('INSERT INTO res_compliance_snapshots (stay_record_id, property_id, reservation_id, event_type, event_key, schema_version, payload_snapshot_enc, payload_hash, occurred_at, deadline_at, retention_until) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([
    $stayRecordId,
    $propertyId,
    $reservationId,
    'reservation',
    'reservation:' . $reservationId . ':v1',
    'internal_rd933_v1',
    $snapshotA['payload_snapshot_enc'],
    $snapshotA['payload_hash'],
    '2030-05-01 12:00:00',
    '2030-05-02 12:00:00',
    '2033-05-12 19:00:00',
]);

$stmt = $fresh->prepare('INSERT INTO res_compliance_audit_log (property_id, reservation_id, actor_user_id, action_key, entity_type, entity_id, reason_code, metadata_safe_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$stmt->execute([$propertyId, $reservationId, 7, 'traveler_verified', 'traveler', $adultTravelerId, 'checkin', '{"method":"visual_document"}']);

$storedDocument = (string) $fresh->query('SELECT document_number_enc FROM res_travelers WHERE id = ' . $adultTravelerId)->fetchColumn();
$assert($storedDocument !== $plainDocument && hos_sensitive_decrypt_string($storedDocument) === $plainDocument, 'El viajero no conserva su documento exclusivamente cifrado.');
$assert((int) $fresh->query('SELECT COUNT(*) FROM res_travelers WHERE stay_record_id = ' . $stayRecordId)->fetchColumn() === 2, 'La estancia no conserva todos sus viajeros.');

$deleteBlocked = false;
try {
    $fresh->exec('DELETE FROM res_reservations WHERE id = ' . $reservationId);
} catch (PDOException $e) {
    $deleteBlocked = true;
}
$assert($deleteBlocked, 'Se pudo borrar una reserva con expediente legal relacionado.');
$assert(($fresh->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC) ?: []) === [], 'La instalación nueva deja relaciones inválidas.');

$legacy = new PDO('sqlite::memory:');
$legacy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacy->exec('PRAGMA foreign_keys = ON');
$legacy->exec('CREATE TABLE res_properties (id INTEGER PRIMARY KEY AUTOINCREMENT)');
$legacy->exec('CREATE TABLE res_reservations (id INTEGER PRIMARY KEY AUTOINCREMENT, property_id INTEGER NOT NULL, guest_name TEXT NOT NULL)');
$legacy->exec("INSERT INTO res_properties DEFAULT VALUES");
$legacy->exec("INSERT INTO res_reservations (property_id, guest_name) VALUES (1, 'Reserva existente')");
$executeSql($legacy, $moduleRoot . '/db/migrations/sqlite/20260812_000004_compliance_records.sql');
$executeSql($legacy, $moduleRoot . '/db/migrations/sqlite/20260812_000004_compliance_records.sql');
$executeSql($legacy, $moduleRoot . '/db/migrations/sqlite/20260813_000005_reservation_guests.sql');
$executeSql($legacy, $moduleRoot . '/db/migrations/sqlite/20260813_000005_reservation_guests.sql');
$assert((string) $legacy->query('SELECT guest_name FROM res_reservations WHERE id = 1')->fetchColumn() === 'Reserva existente', 'La migración alteró una reserva existente.');
foreach ($expectedTables as $table) {
    $stmt = $legacy->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
    $stmt->execute([$table]);
    $assert((int) $stmt->fetchColumn() === 1, 'La migración incremental no creó ' . $table . '.');
}
$stmt = $legacy->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'res_reservation_guests'");
$stmt->execute();
$assert((int) $stmt->fetchColumn() === 1, 'La migración incremental no creó res_reservation_guests.');
$assert(($legacy->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC) ?: []) === [], 'La migración incremental deja relaciones inválidas.');

echo "hospitality_ops_compliance_schema_contract_test: OK\n";
