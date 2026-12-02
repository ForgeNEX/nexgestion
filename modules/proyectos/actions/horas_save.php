<?php
/**
 * PROYECTOS · actions/horas_save.php — Alta de registro de horas (timesheet
 * manual o cronómetro). Valida tarea del proyecto (o NULL), usuario, fecha y
 * horas>0; tras insertar recalcula la caché horas_reales de la tarea
 * (pj_recalc_avance_tarea). Registro INTERNO: no se envía a Facturas.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.crear']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$pid     = (int)($_POST['proyecto_id'] ?? 0);
$tareaId = (int)($_POST['tarea_id'] ?? 0) ?: null;
$userId  = (int)($_POST['user_id'] ?? 0) ?: pj_current_user_id();
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$horas   = pj_dec($_POST['horas'] ?? '');
$nota    = trim((string)($_POST['nota'] ?? '')) ?: null;
$origen  = trim((string)($_POST['origen'] ?? 'manual'));

if (!pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

$errors = [];
if ($tareaId !== null) {
    $t = pj_fetch('pj_tareas', $tareaId);
    if (!$t || (int)$t['proyecto_id'] !== $pid) $errors['horas_tarea'] = 'La tarea no pertenece a este proyecto.';
}
if (!isset(pj_users_options()[$userId])) $errors['horas_user'] = 'Usuario no válido.';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['horas_fecha'] = 'Fecha no válida.';
if ($horas === null || $horas <= 0) $errors['horas_horas'] = 'Indica las horas (mayor que 0).';
if (!isset(pj_origenes_horas()[$origen])) $origen = 'manual';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    $pdo->prepare('INSERT INTO pj_horas (proyecto_id, tarea_id, user_id, fecha, horas, nota, origen) VALUES (?,?,?,?,?,?,?)')
        ->execute([$pid, $tareaId, $userId, $fecha, $horas, $nota, $origen]);
    $regId = (int)$pdo->lastInsertId();
    if ($tareaId !== null) {
        pj_recalc_avance_tarea($pdo, $tareaId); // refresca horas_reales (y avance si procede)
    }
    pj_audit($pid, 'pj_horas', $regId, 'crear', 'horas', null, $horas);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al registrar las horas: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => pj_horas_fmt($horas) . ' registradas (' . pj_origenes_horas()[$origen]['label'] . ') el ' . pj_date_es($fecha) . '.'];
