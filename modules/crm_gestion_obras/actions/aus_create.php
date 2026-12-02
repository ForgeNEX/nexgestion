<?php
/** CORECONS · Alta de una ausencia nueva (go_ausencias). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ausencias.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}

if ((int)($_POST['id'] ?? 0) !== 0) {
    return ['ok' => false, 'msg' => 'La acción de alta no admite una ausencia existente.', 'type' => 'error'];
}

return require __DIR__ . '/_aus_save_handler.php';
