<?php

declare(strict_types=1);

define('HOSPITALITY_OPS_TESTING', true);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$executeSql = static function (PDO $pdo, string $path): void {
    foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) file_get_contents($path)) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
};

$moduleRoot = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL, phone TEXT NULL, dni TEXT NULL, document_type TEXT NULL)');
$executeSql($pdo, $moduleRoot . '/db/install.sqlite.sql');
$executeSql($pdo, $moduleRoot . '/db/migrations/sqlite/20260813_000005_reservation_guests.sql');
$pdo->exec("INSERT INTO res_properties (name, code, timezone) VALUES ('Hotel prueba', 'GUESTS', 'Europe/Madrid')");
$propertyId = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO res_units (property_id, unit_code, name, capacity_max) VALUES (?, '101', 'Habitación 101', 3)")->execute([$propertyId]);
$unitId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO clients (name, email, phone, dni, document_type) VALUES ('Ana Principal', 'ana@example.test', '600100200', '12345678Z', 'dni'), ('Leo Acompañante', NULL, NULL, 'Y1234567X', 'nie')");

$primaryId = 1;
$companionId = 2;
$pdo->prepare("INSERT INTO res_reservations (property_id, unit_id, client_id, guest_name, checkin_date, checkout_date) VALUES (?, ?, ?, 'Ana Principal', '2030-05-10', '2030-05-12')")->execute([$propertyId, $unitId, $primaryId]);
$reservationId = (int) $pdo->lastInsertId();
require_once $moduleRoot . '/lib.php';
$resolved = hos_resolve_reservation_guests($pdo, $primaryId, [$companionId, $primaryId]);
$assert($resolved !== null && count($resolved['companions']) === 1, 'La lista CRM elimina duplicados y no permite repetir al huésped principal.');
hos_sync_reservation_guests($pdo, $reservationId, $primaryId, [$companionId, $primaryId]);
$guests = hos_fetch_reservation_guests($pdo, $reservationId);
$assert(count($guests) === 2 && (int) $guests[0]['is_primary'] === 1 && (int) $guests[1]['client_id'] === $companionId, 'La reserva conserva huésped principal y acompañantes CRM ordenados.');
$assert(hos_resolve_reservation_guests($pdo, 999, []) === null, 'No se acepta un huésped CRM inexistente.');
$pdo->exec('DELETE FROM res_reservations WHERE id = ' . $reservationId);
$assert((int) $pdo->query('SELECT COUNT(*) FROM res_reservation_guests')->fetchColumn() === 0, 'Los huéspedes operativos se eliminan con la reserva.');
$assert(($pdo->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC) ?: []) === [], 'La relación de huéspedes mantiene integridad SQLite.');

echo "hospitality_ops_reservation_guests_contract_test: OK\n";
