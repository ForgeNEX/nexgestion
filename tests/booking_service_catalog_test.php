<?php

declare(strict_types=1);

/**
 * Crear, editar y borrar un servicio de Agenda, ejecutado de verdad.
 *
 * ---------------------------------------------------------------------------
 * LOS DOS FALLOS QUE FIJA
 * ---------------------------------------------------------------------------
 * 1. SE BORRABA POR NUMERO. El catalogo de servicios vive en dos tablas que
 *    numeran por su cuenta: `mod_booking_services` (legacy) y
 *    `booking_services` (la nueva), unidas por `legacy_service_id`. Cuando un
 *    servicio de la nueva no tenia pareja -los crea asi el perfil de
 *    restaurante, una migracion o la API-, el borrado ejecutaba
 *    `DELETE FROM mod_booking_services WHERE id = <id de la nueva>`: casi
 *    siempre habia una fila legacy con ese numero, se borraba OTRO servicio,
 *    se respondia «eliminado» y el que se queria borrar seguia en la lista.
 *    Reportado tal cual: «dice que la ha borrado pero sigue ahi».
 *
 * 2. CUALQUIER CITA BLOQUEABA PARA SIEMPRE. Una sola reserva cancelada de
 *    hace un año dejaba el servicio imposible de borrar. Lo que impide
 *    borrar es una cita VIVA -pendiente o confirmada- o futura.
 *
 * Todo se ejerce contra sqlite en memoria con el esquema real: no se
 * comprueban cadenas de texto del codigo, se miran las filas que quedan.
 */

$root = dirname(__DIR__);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "booking_service_catalog_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

require_once $root . '/config.php';
require_once $root . '/helpers.php';
require_once $root . '/src/Booking/BookingReservationProjector.php';
require_once $root . '/src/Application/Service/BookingService.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$banco = static function (): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, value TEXT)');
    $pdo->exec('CREATE TABLE mod_booking_settings (id INTEGER PRIMARY KEY, work_days TEXT, start_time TEXT, end_time TEXT, timezone TEXT)');
    $pdo->exec('CREATE TABLE booking_schedules (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, work_days TEXT, start_time TEXT, end_time TEXT, timezone TEXT, is_default INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');
    $pdo->exec("INSERT INTO booking_schedules (id, name, is_default, is_active) VALUES (1, 'Horario general', 1, 1)");
    $pdo->exec('CREATE TABLE mod_booking_services (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, description TEXT, duration_minutes INTEGER, price REAL, is_active INTEGER, sort_order INTEGER, schedule_id INTEGER, meeting_channel TEXT, meeting_link TEXT, created_at TEXT)');
    $pdo->exec('CREATE TABLE booking_services (id INTEGER PRIMARY KEY AUTOINCREMENT, legacy_service_id INTEGER, profile_code TEXT, schedule_id INTEGER, name TEXT, description TEXT, duration_minutes INTEGER, price REAL, is_active INTEGER, sort_order INTEGER, meeting_channel TEXT, meeting_link TEXT, created_at TEXT, updated_at TEXT)');
    $pdo->exec('CREATE TABLE mod_booking_appointments (id INTEGER PRIMARY KEY)');
    $pdo->exec('CREATE TABLE booking_reservations (id INTEGER PRIMARY KEY, legacy_appointment_id INTEGER, profile_code TEXT, service_id INTEGER, client_id INTEGER, prospect_id INTEGER, guest_name TEXT, guest_email TEXT, guest_phone TEXT, meeting_channel TEXT, meeting_link TEXT, reminder_windows TEXT, reminder_targets TEXT, party_size INTEGER, starts_at TEXT, ends_at TEXT, status TEXT, notes TEXT, created_at TEXT, updated_at TEXT, calendar_event_id INTEGER)');
    $pdo->exec('CREATE TABLE booking_reservation_meta (id INTEGER PRIMARY KEY, reservation_id INTEGER, meta_key TEXT, meta_value TEXT)');
    $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
    $pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)');
    $pdo->exec('CREATE TABLE core_calendar_events (id INTEGER PRIMARY KEY, event_type TEXT, context TEXT, context_id INTEGER)');

    return $pdo;
};

$nombres = static fn(PDO $pdo, string $tabla): array => array_values(
    $pdo->query("SELECT name FROM {$tabla} ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) ?: []
);

/* -------------------------------------------------------------------------
 * 1. El camino normal: crear y borrar lo que se acaba de crear
 * ---------------------------------------------------------------------- */

$pdo = $banco();
$servicio = new \App\Application\Service\BookingService($pdo);
$alta = $servicio->saveService(0, [
    'name' => 'Consulta inicial',
    'schedule_id' => '1',
    'duration_minutes' => '30',
    'price' => '0',
    'is_active' => '1',
    'sort_order' => '100',
]);
$assert(($alta['ok'] ?? false) === true, 'Crear un servicio desde el modal funciona.');
$creado = (int) ($alta['data']['id'] ?? 0);
$assert($creado > 0 && $nombres($pdo, 'booking_services') === ['Consulta inicial'], 'El servicio creado aparece en el catalogo.');

$baja = $servicio->deleteService($creado);
$assert(($baja['ok'] ?? false) === true, 'Borrar el servicio recien creado funciona.');
$assert($nombres($pdo, 'booking_services') === [] && $nombres($pdo, 'mod_booking_services') === [], 'Y desaparece de las dos tablas.');

/* -------------------------------------------------------------------------
 * 2. El servicio sin pareja legacy: borrar el suyo, no el del vecino
 * ---------------------------------------------------------------------- */

$pdo = $banco();
$pdo->exec("INSERT INTO mod_booking_services (id, name, duration_minutes, price, is_active, sort_order, schedule_id) VALUES (1,'Corte',30,10,1,100,1),(2,'Tinte',60,40,1,100,1),(3,'Barba',20,8,1,100,1)");
$pdo->exec("INSERT INTO booking_services (id, legacy_service_id, profile_code, schedule_id, name, duration_minutes, price, is_active, sort_order) VALUES (1,1,'generic',1,'Corte',30,10,1,100),(2,2,'generic',1,'Tinte',60,40,1,100)");
$pdo->exec("INSERT INTO booking_services (id, legacy_service_id, profile_code, schedule_id, name, duration_minutes, price, is_active, sort_order) VALUES (3,NULL,'restaurant',1,'Mesa VIP',90,0,1,100)");

$servicio = new \App\Application\Service\BookingService($pdo);
$baja = $servicio->deleteService(3);
$assert(($baja['ok'] ?? false) === true, 'Un servicio sin pareja legacy se puede borrar.');
$assert(!in_array('Mesa VIP', $nombres($pdo, 'booking_services'), true), 'Y se borra DE VERDAD: ya no esta en el catalogo.');
$assert(in_array('Barba', $nombres($pdo, 'mod_booking_services'), true), 'El servicio del vecino con el mismo numero sigue vivo.');
$assert($nombres($pdo, 'mod_booking_services') === ['Corte', 'Tinte', 'Barba'], 'Ninguna fila legacy se pierde por el camino.');

/* -------------------------------------------------------------------------
 * 3. Editarlo tampoco lo duplica
 * ---------------------------------------------------------------------- */

$pdo = $banco();
$pdo->exec("INSERT INTO booking_services (id, legacy_service_id, profile_code, schedule_id, name, duration_minutes, price, is_active, sort_order) VALUES (1,NULL,'restaurant',1,'Mesa VIP',90,0,1,100)");
$servicio = new \App\Application\Service\BookingService($pdo);
$edicion = $servicio->saveService(1, [
    'name' => 'Mesa VIP terraza',
    'schedule_id' => '1',
    'duration_minutes' => '90',
    'price' => '0',
    'is_active' => '1',
    'sort_order' => '100',
]);
$assert(($edicion['ok'] ?? false) === true, 'Editar un servicio sin pareja legacy funciona.');
$assert($nombres($pdo, 'booking_services') === ['Mesa VIP terraza'], 'Se edita en su sitio en vez de duplicarse.');
$assert($nombres($pdo, 'mod_booking_services') === [], 'Y no se inventa una fila legacy que nadie pidio.');

/* -------------------------------------------------------------------------
 * 4. Que bloquea el borrado y que no
 * ---------------------------------------------------------------------- */

$conReserva = static function (PDO $pdo, string $estado, string $cuando): void {
    $pdo->exec("INSERT INTO mod_booking_services (id, name, duration_minutes, price, is_active, sort_order, schedule_id) VALUES (1,'Corte',30,10,1,100,1)");
    $pdo->exec("INSERT INTO booking_services (id, legacy_service_id, profile_code, schedule_id, name, duration_minutes, price, is_active, sort_order) VALUES (1,1,'generic',1,'Corte',30,10,1,100)");
    $pdo->prepare('INSERT INTO booking_reservations (id, service_id, status, starts_at, ends_at) VALUES (1, 1, :estado, :cuando, :cuando)')
        ->execute([':estado' => $estado, ':cuando' => $cuando]);
};

$pasado = date('Y-m-d H:i:s', strtotime('-1 year'));
$futuro = date('Y-m-d H:i:s', strtotime('+1 month'));

$pdo = $banco();
$conReserva($pdo, 'cancelled', $pasado);
$servicio = new \App\Application\Service\BookingService($pdo);
$baja = $servicio->deleteService(1);
$assert(($baja['ok'] ?? false) === true, 'Una cita cancelada y pasada ya no bloquea el borrado.');
$assert($nombres($pdo, 'booking_services') === [], 'El servicio se va.');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM booking_reservations WHERE service_id IS NULL')->fetchColumn() === 1,
    'Y la cita pasada se queda, sin servicio: la historia no se borra con el catalogo.'
);

$pdo = $banco();
$conReserva($pdo, 'confirmed', $futuro);
$servicio = new \App\Application\Service\BookingService($pdo);
$baja = $servicio->deleteService(1);
$assert(($baja['ok'] ?? false) === false, 'Una cita confirmada y futura SI bloquea el borrado.');
$assert(str_contains((string) ($baja['error'] ?? ''), 'Disponible al público'), 'Y el aviso dice que hacer en su lugar.');
$assert(str_contains((string) ($baja['error'] ?? ''), 'La próxima es el'), 'Y tambien cuando cae la cita que lo impide.');
$assert($nombres($pdo, 'booking_services') === ['Corte'], 'El servicio bloqueado no se toca.');

// La agenda arranca filtrada desde hace siete dias: una cita vieja que
// bloqueara el borrado seria invisible para el usuario -«no hay nada en
// agenda» y aun asi no deja borrar-. Solo bloquea lo que esta POR DELANTE.
$pdo = $banco();
$conReserva($pdo, 'pending', $pasado);
$servicio = new \App\Application\Service\BookingService($pdo);
$baja = $servicio->deleteService(1);
$assert(($baja['ok'] ?? false) === true, 'Una solicitud pendiente de una fecha ya pasada no bloquea: no hay nada que cancelar.');
$assert($nombres($pdo, 'booking_services') === [], 'Y el servicio se va.');

$pdo = $banco();
$conReserva($pdo, 'confirmed', $pasado);
$servicio = new \App\Application\Service\BookingService($pdo);
$assert(($servicio->deleteService(1)['ok'] ?? false) === true, 'Una cita confirmada que ya ocurrio tampoco bloquea.');

$pdo = $banco();
$conReserva($pdo, 'pending', $futuro);
$servicio = new \App\Application\Service\BookingService($pdo);
$baja = $servicio->deleteService(1);
$assert(($baja['ok'] ?? false) === false, 'Una solicitud pendiente para una fecha futura SI bloquea.');
$assert(
    str_contains((string) ($baja['error'] ?? ''), date('d/m/Y', strtotime($futuro))),
    'El aviso dice CUANDO es la cita que bloquea, para poder encontrarla.'
);

/* -------------------------------------------------------------------------
 * 5. Lo que no existe sigue sin existir
 * ---------------------------------------------------------------------- */

$pdo = $banco();
$servicio = new \App\Application\Service\BookingService($pdo);
$assert(($servicio->deleteService(999)['ok'] ?? true) === false, 'Borrar un servicio inexistente sigue devolviendo error.');

echo $failures === 0
    ? PHP_EOL . 'OK: el catalogo de servicios borra lo que dice que borra.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
