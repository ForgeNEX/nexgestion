<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = [];

$assertSame = static function (mixed $expected, mixed $actual, string $message) use (&$failures): void {
    if ($expected !== $actual) {
        $failures[] = $message . ' (esperado: ' . var_export($expected, true) . ', obtenido: ' . var_export($actual, true) . ')';
    }
};

$assertTrue = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

define('DB_DRIVER', 'sqlite');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec((string) file_get_contents($root . '/src/Fichador/db/install.sqlite.sql'));

require_once $root . '/src/Fichador/actions/_daily_close.php';
fichador_ensure_schema($pdo);

$pdo->exec('DELETE FROM time_clock_staff');
$pdo->exec('DELETE FROM time_clock_schedules');
$pdo->exec('DELETE FROM time_clock_entries');
$pdo->exec('DELETE FROM time_clock_daily_summary');

$schedule = $pdo->prepare(
    'INSERT INTO time_clock_schedules
     (id, name, start_time, end_time, split_start_time, split_end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 1)'
);
$schedule->execute([1, 'Nocturno', '22:00', '06:00', null, null, 0, 1]);
$schedule->execute([2, 'Partido', '09:00', '14:00', '15:00', '18:00', 0, 0]);
$schedule->execute([3, 'Continuo con descanso', '08:00', '15:00', null, null, 15, 0]);

$pdo->exec(
    "INSERT INTO time_clock_staff
     (user_id, legal_first_name, legal_surnames, legal_document_type, legal_document_number,
      legal_identity_locked_at, contact_email, address_line1, address_postal_code, address_locality,
      address_country_code, employment_status, schedule_id)
     VALUES
     (101, 'Noche', 'Auditada', 'dni', '00000000T', CURRENT_TIMESTAMP, 'noche@example.invalid', 'Uno', '00000', 'Audit', 'ES', 'active', 1),
     (102, 'Partida', 'Auditada', 'dni', '00000001R', CURRENT_TIMESTAMP, 'partida@example.invalid', 'Dos', '00000', 'Audit', 'ES', 'active', 2),
     (103, 'Abierta', 'Auditada', 'dni', '00000002W', CURRENT_TIMESTAMP, 'abierta@example.invalid', 'Tres', '00000', 'Audit', 'ES', 'active', 2),
     (104, 'Ausente', 'Auditada', 'dni', '00000003A', CURRENT_TIMESTAMP, 'ausente@example.invalid', 'Cuatro', '00000', 'Audit', 'ES', 'active', 3)"
);

$entry = $pdo->prepare(
    "INSERT INTO time_clock_entries
     (user_id, legal_name_snapshot, legal_document_snapshot, clock_type, clocked_at, timezone, hash_version)
     VALUES (?, ?, ?, ?, ?, 'UTC', 2)"
);
foreach ([
    [101, 'Noche Auditada', 'DNI:00000000T', 'in', '2026-07-30 22:00:00'],
    [101, 'Noche Auditada', 'DNI:00000000T', 'out', '2026-07-31 06:00:00'],
    [102, 'Partida Auditada', 'DNI:00000001R', 'in', '2026-07-30 09:00:00'],
    [102, 'Partida Auditada', 'DNI:00000001R', 'out', '2026-07-30 14:00:00'],
    [102, 'Partida Auditada', 'DNI:00000001R', 'in', '2026-07-30 15:00:00'],
    [102, 'Partida Auditada', 'DNI:00000001R', 'out', '2026-07-30 18:00:00'],
    [103, 'Abierta Auditada', 'DNI:00000002W', 'in', '2026-07-30 09:00:00'],
] as $row) {
    $entry->execute($row);
}

$pdo->exec(
    "INSERT INTO time_clock_absences (user_id, absence_type, start_date, end_date, status)
     VALUES (104, 'vacaciones', '2026-07-30', '2026-07-30', 'approved')"
);

$closeResult = fichador_close_day($pdo, '2026-07-30', null);
$assertTrue(($closeResult['ok'] ?? false) === true, 'El cierre diario debe completarse correctamente.');

$summaries = [];
foreach ($pdo->query('SELECT * FROM time_clock_daily_summary ORDER BY user_id')->fetchAll() as $row) {
    $summaries[(int) $row['user_id']] = $row;
}

$assertSame(480, (int) ($summaries[101]['planned_minutes'] ?? -1), 'El turno nocturno debe planificar ocho horas.');
$assertSame(480, (int) ($summaries[101]['worked_minutes'] ?? -1), 'El turno nocturno debe incluir la salida del día siguiente.');
$assertSame(480, (int) ($summaries[101]['night_minutes'] ?? -1), 'El turno 22:00-06:00 debe computar sus minutos nocturnos.');
$assertSame(480, (int) ($summaries[102]['planned_minutes'] ?? -1), 'La jornada partida debe sumar ambos tramos.');
$assertSame(0, (int) ($summaries[102]['extra_minutes'] ?? -1), 'La jornada partida completa no debe producir horas extra ficticias.');
$assertSame(405, (int) ($summaries[104]['planned_minutes'] ?? -1), 'Una jornada continua debe descontar el descanso planificado.');
$assertSame('absent', (string) ($summaries[104]['shift_status'] ?? ''), 'Una ausencia aprobada debe reflejarse en el resumen diario.');

$openState = $pdo->query('SELECT clock_type FROM time_clock_entries WHERE user_id = 103 ORDER BY clocked_at DESC, id DESC LIMIT 1')->fetchColumn();
$assertSame('in', (string) $openState, 'El cierre no debe inventar una salida.');
$assertSame(0, (int) ($summaries[103]['worked_minutes'] ?? -1), 'Una jornada sin salida no acredita minutos posteriores a la entrada.');
$assertSame(1, (int) ($summaries[103]['is_incomplete'] ?? -1), 'La jornada sin salida debe quedar marcada como incompleta.');

$autoHashBefore = (string) $pdo->query("SELECT chain_hash FROM time_clock_entries WHERE user_id = 103 ORDER BY id DESC LIMIT 1")->fetchColumn();
$missingHashesBefore = (int) $pdo->query("SELECT COUNT(*) FROM time_clock_entries WHERE chain_hash IS NULL OR chain_hash = ''")->fetchColumn();
fichador_ensure_schema($pdo);
$autoHashAfter = (string) $pdo->query("SELECT chain_hash FROM time_clock_entries WHERE user_id = 103 ORDER BY id DESC LIMIT 1")->fetchColumn();
$missingHashesAfter = (int) $pdo->query("SELECT COUNT(*) FROM time_clock_entries WHERE chain_hash IS NULL OR chain_hash = ''")->fetchColumn();
$assertSame($autoHashBefore, $autoHashAfter, 'El mantenimiento de esquema no debe reescribir una cadena hash parcial.');
$assertSame($missingHashesBefore, $missingHashesAfter, 'Una cadena parcial debe requerir revisión manual, no autorrepararse.');

$newEntry = fichador_record_clock_entry($pdo, 103, 'in', [
    'clocked_at' => '2026-07-31 09:00:00',
    'new_shift' => 1,
    'legal_name_snapshot' => 'Abierta Auditada',
    'legal_document_snapshot' => 'DNI:00000002W',
    'timezone' => 'UTC',
]);
$duplicateEntry = fichador_record_clock_entry($pdo, 103, 'in', [
    'clocked_at' => '2026-07-31 09:00:01',
    'legal_name_snapshot' => 'Abierta Auditada',
    'legal_document_snapshot' => 'DNI:00000002W',
    'timezone' => 'UTC',
]);
$assertTrue(($newEntry['ok'] ?? false) === true, 'Debe permitir una nueva jornada explícita sin falsear la salida anterior.');
$assertTrue(($duplicateEntry['ok'] ?? true) === false, 'Debe rechazar una segunda entrada mientras la jornada está activa.');

$pdo->exec("UPDATE time_clock_staff SET employment_status = 'inactive' WHERE user_id = 103");

$correction = fichador_record_clock_entry($pdo, 103, 'out', [
    'entry_source' => 'correction', 'recorded_by' => 900,
    'clocked_at' => '2026-07-30 18:00:00', 'notes' => 'Salida acreditada por revisión de RRHH',
]);
$assertTrue(($correction['ok'] ?? false) === true, 'Una salida omitida debe añadirse como corrección auditada aunque el empleado ya esté inactivo.');
$invalidCorrection = fichador_record_clock_entry($pdo, 103, 'out', [
    'entry_source' => 'correction', 'recorded_by' => 900,
    'clocked_at' => '2026-07-30 18:01:00', 'notes' => 'Duplicado intencionado para probar secuencia',
]);
$assertTrue(($invalidCorrection['ok'] ?? true) === false, 'Una corrección incompatible debe rechazarse.');
$corrected = $pdo->query("SELECT * FROM time_clock_entries WHERE user_id = 103 AND entry_source = 'correction' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$assertTrue(is_array($corrected) && (int) $corrected['recorded_by'] === 900 && fichador_chain_hash_from_row($corrected, (string) $corrected['chain_prev_hash']) === $corrected['chain_hash'], 'El autor y motivo de la corrección deben quedar protegidos por hash.');
fichador_close_day($pdo, '2026-07-30', 900);
$assertSame(540, (int) $pdo->query("SELECT worked_minutes FROM time_clock_daily_summary WHERE user_id = 103 AND work_date = '2026-07-30'")->fetchColumn(), 'La corrección de salida debe recalcular minutos observados.');
$assertSame(0, (int) $pdo->query("SELECT is_incomplete FROM time_clock_daily_summary WHERE user_id = 103 AND work_date = '2026-07-30'")->fetchColumn(), 'La jornada corregida deja de estar incompleta.');

$paid = fichador_work_segments([
    ['clock_type' => 'in', 'clocked_at' => '2026-07-30 09:00:00'],
    ['clock_type' => 'break_start', 'clocked_at' => '2026-07-30 10:00:00'],
    ['clock_type' => 'break_end', 'clocked_at' => '2026-07-30 10:15:00'],
    ['clock_type' => 'out', 'clocked_at' => '2026-07-30 11:00:00'],
], '2026-07-30', true);
$assertSame(3, count($paid['segments']), 'La pausa retribuida debe computar como tramo observado.');
$customIntervals = fichador_parse_schedule_intervals("09:00-11:00\n11:30-14:00\n16:00-19:00");
$assertSame(3, count($customIntervals ?? []), 'Una plantilla debe admitir tres tramos horarios.');
$assertSame(null, fichador_parse_schedule_intervals("09:00-20:00\n08:00-21:00"), 'Un plan de más de 24 horas debe rechazarse.');
$plannedCustom = fichador_planned_intervals('2026-07-30', ['intervals_json' => json_encode($customIntervals)], '09:00', '18:00');
$assertSame(3, count($plannedCustom), 'El cierre debe usar todos los tramos personalizados.');
$assertSame(450, array_sum(array_map(static fn (array $span): int => (int) (($span[1] - $span[0]) / 60), $plannedCustom)), 'La suma de tramos personalizados debe ser exacta.');
require_once $root . '/src/Fichador/actions/_monthly.php';
$basis = fichador_month_basis($pdo, 102, '2026-07');
$assertSame(480, $basis['total'], 'La base mensual suma minutos observados de jornadas cerradas.');
$assertSame(0, $basis['incomplete'], 'La base mensual completa no debe bloquear revisión.');
$openBasis = fichador_month_basis($pdo, 103, '2026-07');
$assertTrue($openBasis['incomplete'] > 0, 'Una entrada sin cierre diario debe bloquear la clasificación mensual.');

$validationPath = $root . '/src/Fichador/actions/_validation.php';
if (!is_file($validationPath)) {
    $failures[] = 'Falta el validador compartido del módulo.';
} else {
    require_once $validationPath;
    $assertTrue(fichador_valid_date('2026-02-28'), 'Debe aceptar una fecha real.');
    $assertTrue(!fichador_valid_date('2026-02-31'), 'Debe rechazar fechas inexistentes.');
    $assertTrue(fichador_valid_time('23:59'), 'Debe aceptar una hora real.');
    $assertTrue(!fichador_valid_time('99:99'), 'Debe rechazar horas fuera de rango.');
    $assertTrue(fichador_valid_geo_point(37.3, -5.9, 12.0), 'Debe aceptar coordenadas y precisión válidas.');
    $assertTrue(!fichador_valid_geo_point(999.0, -5.9, 12.0), 'Debe rechazar latitudes fuera de rango.');
    $assertTrue(!fichador_valid_geo_point(37.3, -5.9, -1.0), 'Debe rechazar precisiones negativas.');
    $assertTrue(fichador_valid_absence_range('2026-07-30', '2026-07-30', '10:00', '12:00'), 'Debe admitir una ausencia por horas.');
    $assertTrue(!fichador_valid_absence_range('2026-07-30', '2026-07-30', '12:00', '10:00'), 'Debe rechazar un rango horario invertido.');
}

$csvPath = $root . '/src/Fichador/actions/_csv.php';
if (!is_file($csvPath)) {
    $failures[] = 'Falta la protección de celdas CSV.';
} else {
    require_once $csvPath;
    $assertSame("'=HYPERLINK(\"https://invalid\")", fichador_csv_safe_text('=HYPERLINK("https://invalid")'), 'Debe neutralizar fórmulas CSV.');
    $assertSame('Texto normal', fichador_csv_safe_text('Texto normal'), 'No debe alterar texto CSV normal.');
}

$adminView = (string) file_get_contents($root . '/src/Fichador/views/admin.php');
$assertTrue(
    str_contains($adminView, 'action="router.php?view=fichador_admin&amp;action=export_report_admin"'),
    'La exportación administrativa debe invocar su propia acción con permiso de gestión.'
);

$manifest = json_decode((string) file_get_contents($root . '/src/Fichador/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$menuViews = array_values(array_filter($manifest['views'] ?? [], static fn (array $view): bool => ($view['menu'] ?? false) === true));
$assertSame(
    ['fichador_panel', 'fichador_turnos', 'fichador_reportes', 'fichador_exportar', 'fichador_admin'],
    array_column($menuViews, 'id'),
    'El sidebar de Fichador debe tener cinco destinos directos en orden.'
);
$actionsById = array_column($manifest['actions'] ?? [], null, 'id');
foreach ([
    'create_absence' => 'fichador_reportes.solicitar',
    'create_absence_report' => 'fichador_reportes.solicitar',
    'export_report' => 'fichador_exportar.ver',
    'export_report_section' => 'fichador_exportar.ver',
    'export_report_admin' => 'fichador_admin.gestionar',
    'monthly_ack' => 'fichador_reportes.ver',
    'monthly_ack_report' => 'fichador_reportes.ver',
] as $actionId => $permission) {
    $assertSame($permission, $actionsById[$actionId]['permission'] ?? null, 'Permiso de la acción ' . $actionId . '.');
}

require_once $root . '/config.php';
require_once $root . '/src/Modulos/GestorModulos.php';
$corePdo = new PDO('sqlite::memory:');
$corePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$corePdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NOT NULL)');
$corePdo->exec('CREATE TABLE module_group_permissions (module_slug TEXT, group_id INTEGER, permission_key TEXT, is_allowed INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id, permission_key))');
$manager = new App\Modulos\GestorModulos($corePdo, $root);
try {
    $saveSetting = new ReflectionMethod($manager, 'guardarSetting');
    $saveSetting->invoke($manager, 'fichador.audit', 'ok');
    $saveSetting->invoke($manager, 'fichador.audit', 'updated');
    $assertSame('updated', (string) $corePdo->query("SELECT value FROM settings WHERE key = 'fichador.audit'")->fetchColumn(), 'El upsert de settings debe funcionar en SQLite.');
} catch (Throwable $exception) {
    $failures[] = 'El upsert de settings falla en SQLite: ' . $exception->getMessage();
}

try {
    $setPermissions = new ReflectionMethod($manager, 'setPermisos');
    $setPermissions->invoke($manager, 1, 'fichador', ['fichador_panel.ver'], true);
    $setPermissions->invoke($manager, 1, 'fichador', ['fichador_panel.ver'], false);
    $assertSame(0, (int) $corePdo->query("SELECT is_allowed FROM module_group_permissions WHERE module_slug = 'fichador'")->fetchColumn(), 'El upsert de permisos debe funcionar en SQLite.');
} catch (Throwable $exception) {
    $failures[] = 'El upsert de permisos falla en SQLite: ' . $exception->getMessage();
}

if ($failures !== []) {
    fwrite(STDERR, "Fichador regression failures:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "Fichador regression assertions passed.\n");
