<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · seguimiento_save — programa un seguimiento
 * (cv_seguimientos) de una captación desde la pestaña Contactos y llamadas.
 * La creación real (INSERT + auditoría + cv_touch) la hace
 * cv_seguimiento_crear() de includes/dominio.php.
 *
 * Convención de ids del módulo: `id`/`captacion_id` es SIEMPRE la captación;
 * el subrecurso viaja como contacto_id.
 *
 * POST: captacion_id (o id), fecha_prevista (datetime-local), motivo,
 *       [prioridad], [contacto_id].
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$captId = (int)($_POST['captacion_id'] ?? $_POST['id'] ?? 0);
$c      = $captId > 0 ? cv_captacion($captId) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$fechaRaw = trim((string)($_POST['fecha_prevista'] ?? ''));
$motivo   = trim((string)($_POST['motivo'] ?? ''));
$prioridad = trim((string)($_POST['prioridad'] ?? 'media'));
$contactoId = (int)($_POST['contacto_id'] ?? 0);

$errors = [];
$fecha  = null;
if ($fechaRaw === '') {
    $errors['fecha_prevista'] = 'Indica la fecha del seguimiento.';
} else {
    $t = strtotime(str_replace('T', ' ', $fechaRaw));
    if (!$t) $errors['fecha_prevista'] = 'La fecha del seguimiento no es válida.';
    else $fecha = date('Y-m-d H:i:s', $t);
}
if ($motivo === '') {
    $errors['motivo'] = 'Indica el motivo del seguimiento.';
}
if (!isset(cv_opciones('prioridad', true)[$prioridad])) {
    $prioridad = 'media';
}
if ($contactoId > 0) {
    $ct = cv_fetch('cv_contactos', $contactoId);
    if (!$ct || (int)$ct['captacion_id'] !== $captId) $contactoId = 0;
}
if ($errors) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
        'msg' => 'Revisa el seguimiento: ' . implode(' ', $errors)]);
}

$segId = cv_seguimiento_crear($captId, (string)$fecha, $motivo, $prioridad, $contactoId > 0 ? $contactoId : null);
if ($segId <= 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo programar el seguimiento.']);
}

return cv_action_respond(['ok' => true, 'type' => 'success', 'seguimiento_id' => $segId,
    'msg' => 'Seguimiento programado para el ' . cv_datetime_es((string)$fecha) . '.']);
