<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec((string) file_get_contents($root . '/src/Fichador/db/install.sqlite.sql'));
require_once $root . '/src/Fichador/actions/_schema.php';
require_once $root . '/src/Fichador/actions/_channel_policy.php';
require_once $root . '/src/Fichador/actions/_kiosk_auth.php';
require_once $root . '/src/Fichador/actions/_clock_persistence.php';
fichador_ensure_schema($pdo);

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$check(fichador_clock_channel_enabled($pdo, 'crm'), 'CRM debe estar habilitado por defecto.');
$check(!fichador_clock_channel_enabled($pdo, 'kiosk'), 'El kiosco debe estar cerrado por defecto.');

$pdo->exec("UPDATE time_clock_settings SET kiosk_clock_enabled = 1");
$pin = '12345678';
$stmt = $pdo->prepare("INSERT INTO time_clock_staff (user_id, employee_code, employment_status, legal_identity_locked_at, kiosk_pin_hash) VALUES (101, 'EMP101', 'active', CURRENT_TIMESTAMP, :hash)");
$stmt->execute([':hash' => password_hash($pin, PASSWORD_DEFAULT)]);
for ($attempt = 0; $attempt < 5; $attempt++) {
    $check(fichador_kiosk_worker($pdo, 'EMP101', '00000000') === null, 'Un PIN incorrecto no puede fichar.');
}
$check(fichador_kiosk_worker($pdo, 'EMP101', $pin) === null, 'El PIN correcto debe bloquearse tras cinco fallos.');
$pdo->exec("UPDATE time_clock_staff SET kiosk_pin_locked_until = NULL WHERE user_id = 101");
$check(fichador_kiosk_worker($pdo, 'EMP101', $pin) === 101, 'El PIN correcto debe identificar solo al empleado activo.');

$entry = fichador_record_clock_entry($pdo, 101, 'in', [
    'entry_source' => 'kiosk',
    'legal_name_snapshot' => 'Prueba Empleado',
    'legal_document_snapshot' => 'DNI:00000000T',
]);
$check(($entry['ok'] ?? false) === true, 'El kiosco autorizado debe registrar entrada.');
$stored = $pdo->query('SELECT * FROM time_clock_entries WHERE user_id = 101 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$check(is_array($stored) && $stored['entry_source'] === 'kiosk' && $stored['kiosk_device_id'] === null && (int) $stored['hash_version'] === 3, 'El kiosco público debe conservar el origen sin requerir alta de tablet.');
$check(fichador_chain_hash_from_row($stored, null) === $stored['chain_hash'], 'La cadena debe proteger el origen del kiosco.');

$pdo->exec('UPDATE time_clock_settings SET crm_clock_enabled = 0');
$webDenied = fichador_record_clock_entry($pdo, 101, 'out', ['entry_source' => 'web']);
$mobileDenied = fichador_record_clock_entry($pdo, 101, 'out', ['entry_source' => 'mobile']);
$check(($webDenied['ok'] ?? true) === false && ($mobileDenied['ok'] ?? true) === false, 'Desactivar CRM debe cerrar web y móvil en la persistencia.');
$pdo->exec('UPDATE time_clock_settings SET crm_clock_enabled = 1');

$pdo->exec('UPDATE time_clock_settings SET kiosk_clock_enabled = 0');
$denied = fichador_record_clock_entry($pdo, 101, 'out', ['entry_source' => 'kiosk']);
$check(($denied['ok'] ?? true) === false, 'Desactivar el kiosco debe bloquear el servidor.');
$pdo->exec('UPDATE time_clock_settings SET kiosk_clock_enabled = 1');
$publicClock = fichador_record_clock_entry($pdo, 101, 'out', ['entry_source' => 'kiosk']);
$check(($publicClock['ok'] ?? false) === true, 'La URL pública debe fichar sin registrar una tablet cuando el canal está activo.');

fwrite(STDOUT, "Fichador kiosk assertions passed.\n");
