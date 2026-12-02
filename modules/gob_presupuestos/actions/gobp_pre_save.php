<?php
/** Actualiza un presupuesto existente. Las altas usan gobp_pre_create. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}

if ((int)($_POST['id'] ?? 0) <= 0) {
    return ['ok' => false, 'msg' => 'Se requiere un presupuesto existente para actualizar.', 'type' => 'error'];
}

return require __DIR__ . '/_pre_save_handler.php';
