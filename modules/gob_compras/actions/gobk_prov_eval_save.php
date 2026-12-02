<?php
/**
 * prov_eval_save · Registra una nueva evaluación del proveedor (puntualidad,
 * calidad y precio 1-5 + comentario libre) en gob_proveedor_evaluaciones.
 * Recalcula la puntuación media visible en el listado/ficha
 * (gob_proveedores.puntualidad/calidad) a partir del histórico completo.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_proveedor_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$provId = (int)($_POST['proveedor_id'] ?? 0);
if ($provId <= 0 || !gob_fetch('gob_proveedores', $provId)) {
    return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];
}

$punt = min(5, max(1, (int)($_POST['puntualidad'] ?? 3)));
$cal  = min(5, max(1, (int)($_POST['calidad'] ?? 3)));
$pre  = min(5, max(1, (int)($_POST['precio'] ?? 3)));
$com  = trim((string)($_POST['comentario'] ?? ''));

try {
    gobk_proveedor_evaluaciones_ensure_schema($pdo);
    $pdo->prepare('INSERT INTO gob_proveedor_evaluaciones (proveedor_id, puntualidad, calidad, precio, comentario, fecha, user_id) VALUES (?,?,?,?,?,?,?)')
        ->execute([$provId, $punt, $cal, $pre, $com !== '' ? $com : null, date('Y-m-d H:i:s'), gob_current_user_id()]);
    $evalId = (int)$pdo->lastInsertId();
    gob_audit('compras', 'gob_proveedor_evaluaciones', $evalId, 'crear', null, null, "puntualidad=$punt calidad=$cal precio=$pre");
    gobk_proveedor_recalcular_score($pdo, $provId);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Evaluación registrada.', 'type' => 'success'];
