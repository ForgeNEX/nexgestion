<?php
/** Grupo Huerta · Alta de una ausencia nueva (hue_ausencias). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_ausencias.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}

if ((int)($_POST['id'] ?? 0) !== 0) {
    return ['ok' => false, 'msg' => 'La acción de alta no admite una ausencia existente.', 'type' => 'error'];
}

return require __DIR__ . '/_aus_save_handler.php';
