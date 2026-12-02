<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_estados.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) { return ['ok'=>false,'error'=>'El modulo no esta instalado.']; }
$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$color = trim((string)($_POST['color'] ?? ''));
$orden = (int)($_POST['orden'] ?? 100);
$activo = (int) ($_POST['activo'] ?? 1) === 1 ? 1 : 0;
$transitionKind = strtolower(trim((string) ($_POST['transition_kind'] ?? 'normal')));
$requiresMotive = (int) ($_POST['requires_motive'] ?? 0) === 1 ? 1 : 0;
$requiresOperationalDate = (int) ($_POST['requires_operational_date'] ?? 0) === 1 ? 1 : 0;
$operationalDateField = trim((string) ($_POST['operational_date_field'] ?? ''));
$marksUrgent = (int) ($_POST['marks_urgent'] ?? 0) === 1 ? 1 : 0;
$allowedWhenPaid = (int) ($_POST['allowed_when_paid'] ?? 0) === 1 ? 1 : 0;
$automationEvent = trim((string) ($_POST['automation_event'] ?? ''));
if ($clave === '' || $nombre === '') { return ['ok'=>false,'error'=>'Clave y nombre son obligatorios.']; }
if (!preg_match('/^[a-z0-9_\-]+$/', $clave)) { return ['ok'=>false,'error'=>'Clave invalida.']; }
if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) { return ['ok'=>false,'error'=>'El color debe ser un hexadecimal valido, por ejemplo #22c55e.']; }
if (!in_array($transitionKind, ['normal', 'incident'], true)) { return ['ok'=>false,'error'=>'El tipo de transición no es válido.']; }
if (!in_array($operationalDateField, ['', 'fecha_alta', 'fecha_activacion', 'fecha_baja', 'fecha_cancelacion'], true)) { return ['ok'=>false,'error'=>'El campo de fecha operativa no es válido.']; }
if ($requiresOperationalDate === 1 && $operationalDateField === '') { return ['ok'=>false,'error'=>'Selecciona qué fecha operativa exige el estado.']; }
$allowedAutomationEvents = ['', 'contract.state_changed', 'contract.activated', 'contract.dropped', 'contract.expired'];
if (!in_array($automationEvent, $allowedAutomationEvents, true)) { return ['ok'=>false,'error'=>'La automatización seleccionada no es válida.']; }
try {
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $supportsPolicy = energia_table_has_column($pdo, 'mod_energia_estados', 'transition_kind');
    if ($supportsPolicy) {
        $columns = 'clave, nombre, color, orden, activo, transition_kind, requires_motive, requires_operational_date, operational_date_field, marks_urgent, allowed_when_paid, automation_event';
        $values = [$clave, $nombre, $color !== '' ? $color : null, $orden, $activo, $transitionKind, $requiresMotive, $requiresOperationalDate, $operationalDateField !== '' ? $operationalDateField : null, $marksUrgent, $allowedWhenPaid, $automationEvent !== '' ? $automationEvent : null];
        $updates = 'nombre=VALUES(nombre), color=VALUES(color), orden=VALUES(orden), activo=VALUES(activo), transition_kind=VALUES(transition_kind), requires_motive=VALUES(requires_motive), requires_operational_date=VALUES(requires_operational_date), operational_date_field=VALUES(operational_date_field), marks_urgent=VALUES(marks_urgent), allowed_when_paid=VALUES(allowed_when_paid), automation_event=VALUES(automation_event)';
        $stmt = $pdo->prepare('INSERT INTO mod_energia_estados (' . $columns . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE ' . $updates);
        if ($driver === 'sqlite') {
            $updates = 'nombre=excluded.nombre, color=excluded.color, orden=excluded.orden, activo=excluded.activo, transition_kind=excluded.transition_kind, requires_motive=excluded.requires_motive, requires_operational_date=excluded.requires_operational_date, operational_date_field=excluded.operational_date_field, marks_urgent=excluded.marks_urgent, allowed_when_paid=excluded.allowed_when_paid, automation_event=excluded.automation_event';
            $stmt = $pdo->prepare('INSERT INTO mod_energia_estados (' . $columns . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(clave) DO UPDATE SET ' . $updates);
        }
        $stmt->execute($values);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_estados (clave, nombre, color, orden, activo) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), color=VALUES(color), orden=VALUES(orden), activo=VALUES(activo)');
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare('INSERT INTO mod_energia_estados (clave, nombre, color, orden, activo) VALUES (?, ?, ?, ?, ?) ON CONFLICT(clave) DO UPDATE SET nombre=excluded.nombre, color=excluded.color, orden=excluded.orden, activo=excluded.activo');
        }
        $stmt->execute([$clave, $nombre, $color !== '' ? $color : null, $orden, $activo]);
    }
    return ['ok'=>true,'message'=>'Estado guardado.'];
} catch (Throwable $e) {
    error_log('[energia] upsert_estado: ' . $e->getMessage());
    return ['ok'=>false,'error'=>'No se pudo guardar estado.'];
}
