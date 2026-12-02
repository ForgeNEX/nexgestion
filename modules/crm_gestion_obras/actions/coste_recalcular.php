<?php
/** CORECONS · Recalcular el coste/hora real de cada categoría desde los fichajes
 *  (go_recalcular_coste_hora): media ponderada por horas de los últimos 90 días. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_costes_mo.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

try {
    $n = go_recalcular_coste_hora($pdo);
    go_audit('rrhh', 'go_categorias', 0, 'recalcular_coste', null, null, $n . ' categoría(s)');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al recalcular: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $n . ' categoría(s) actualizadas desde fichajes.', 'type' => 'success'];
