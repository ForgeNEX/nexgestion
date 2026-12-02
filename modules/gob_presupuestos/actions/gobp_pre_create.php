<?php
/** Crea un presupuesto nuevo sin conceder permiso de actualización. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}

if ((int)($_POST['id'] ?? 0) !== 0) {
    return ['ok' => false, 'msg' => 'La acción de alta no admite un presupuesto existente.', 'type' => 'error'];
}

return require __DIR__ . '/_pre_save_handler.php';
