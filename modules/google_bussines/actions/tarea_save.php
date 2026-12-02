<?php
/**
 * GOOGLE BUSINESS · tarea_save — alta manual de una tarea "pendiente de aplicar
 * en Google" (checklist del modo manual/asistido). Desde el modal de gb_tareas.
 * La cuenta se deriva de la ficha si se elige ficha; si no, puede indicarse
 * cuenta directamente (o quedar ambas vacías: tarea general).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_tareas.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$titulo    = trim((string)($_POST['titulo'] ?? ''));
$detalle   = trim((string)($_POST['detalle'] ?? ''));
$listingId = (int)($_POST['listing_id'] ?? 0) ?: null;
$cuentaId  = (int)($_POST['cuenta_id'] ?? 0) ?: null;

$errors = [];
if ($titulo === '') {
    $errors['titulo'] = 'El título de la tarea es obligatorio.';
} elseif (mb_strlen($titulo) > 200) {
    $errors['titulo'] = 'Título demasiado largo (máx. 200 caracteres).';
}
if ($listingId !== null && !gb_listing($listingId)) {
    $errors['listing_id'] = 'La ficha seleccionada no existe.';
}
if ($cuentaId !== null && !gb_cuenta($cuentaId)) {
    $errors['cuenta_id'] = 'La conexión seleccionada no existe.';
}
if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados del formulario.', 'errors' => $errors, 'old' => $_POST]);
}

// gb_tarea_crear deriva la cuenta desde la ficha si no se pasa cuenta.
$id = gb_tarea_crear($listingId, $titulo, $detalle, 'manual', $cuentaId);

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => 'Tarea «' . $titulo . '» añadida a la lista de pendientes.']);
