<?php
/**
 * PROYECTOS · actions/revision_save.php — Programa una revisión de estado
 * (fecha + responsable): INSERT pj_revisiones 'programada', actualiza
 * proxima_revision del proyecto si la nueva fecha es la más próxima pendiente
 * y proyecta el evento en el calendario del core si pj_core_event_create
 * detecta tabla (honesto: si no hay, solo queda en el módulo).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.crear']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$pid   = (int)($_POST['proyecto_id'] ?? 0);
$fecha = trim((string)($_POST['fecha'] ?? ''));
$resp  = (int)($_POST['responsable_user_id'] ?? 0) ?: null;

$p = pj_fetch('pj_proyectos', $pid);
if (!$p) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

$errors = [];
if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['rev_fecha'] = 'Indica una fecha válida.';
if ($resp !== null && !isset(pj_users_options()[$resp])) $errors['rev_responsable'] = 'Responsable no válido.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    $pdo->prepare("INSERT INTO pj_revisiones (proyecto_id, fecha, responsable_user_id, estado) VALUES (?,?,?,'programada')")
        ->execute([$pid, $fecha, $resp]);
    $revId = (int)$pdo->lastInsertId();
    pj_audit($pid, 'pj_revisiones', $revId, 'crear', 'fecha', null, $fecha);

    // proxima_revision del proyecto = la programada pendiente más próxima
    $st = $pdo->prepare("SELECT MIN(fecha) FROM pj_revisiones WHERE proyecto_id = ? AND estado = 'programada' AND fecha >= ?");
    $st->execute([$pid, date('Y-m-d')]);
    $proxima = (string)($st->fetchColumn() ?: $fecha);
    if ((string)($p['proxima_revision'] ?? '') !== $proxima) {
        $pdo->prepare('UPDATE pj_proyectos SET proxima_revision = ?, updated_at = ? WHERE id = ?')
            ->execute([$proxima, date('Y-m-d H:i:s'), $pid]);
        pj_audit($pid, 'pj_proyectos', $pid, 'fecha', 'proxima_revision', $p['proxima_revision'] ?? null, $proxima);
    }

    // Evento en el calendario del core (si el core expone tabla candidata)
    $tablaEvento = pj_core_event_create([
        'titulo'      => 'Revisión de estado · ' . (string)$p['nombre'],
        'inicio'      => $fecha,
        'descripcion' => 'Revisión periódica del proyecto «' . (string)$p['nombre'] . '» (módulo Proyectos).',
        'user_id'     => $resp ?? ($p['decisor_user_id'] ?? $p['responsable_user_id'] ?? null),
        'client_id'   => $p['client_id'] ?? null,
    ]);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al programar la revisión: ' . $e->getMessage()];
}

$msg = 'Revisión programada para el ' . pj_date_es($fecha) . '.';
$msg .= $tablaEvento !== null
    ? ' Se ha creado el evento en el calendario del CRM.'
    : ' (El core no expone calendario: la cita queda registrada solo en el módulo.)';
return ['ok' => true, 'type' => 'success', 'msg' => $msg];
