<?php
/** NEX Obras · gob_rrhh · Recalcular el coste/hora real de cada categoría desde los fichajes
 *  (gobh_recalcular_coste_hora): media ponderada por horas de los últimos 90 días. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_costes_mo.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

try {
    $n = gobh_recalcular_coste_hora($pdo);
    gob_audit('rrhh', 'gob_categorias', 0, 'recalcular_coste', null, null, $n . ' categoría(s)');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al recalcular: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $n . ' categoría(s) actualizadas desde fichajes.', 'type' => 'success'];
