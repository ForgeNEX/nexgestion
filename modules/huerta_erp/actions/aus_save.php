<?php
/** Grupo Huerta · Actualización de una ausencia existente (hue_ausencias). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_ausencias.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Se requiere una ausencia existente para actualizar.', 'type' => 'error'];

return require __DIR__ . '/_aus_save_handler.php';
