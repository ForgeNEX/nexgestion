<?php
/**
 * ia_recalcular · Reevaluación bajo demanda de los riesgos por reglas sobre
 * datos reales (go_riesgos_calcular: tareas vencidas, desviación de coste,
 * incidencias repetidas). El job diario ya lo hace automáticamente; este botón
 * fuerza el recálculo ahora. Flash array con el nº de riesgos activos.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

try {
    $n = go_riesgos_calcular($pdo);
    go_audit('ia', 'go_riesgos', 0, 'recalcular', null, null, $n . ' riesgo(s) activos');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al recalcular riesgos: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Recálculo completado: ' . $n . ' riesgo(s) activos tras evaluar las reglas.', 'type' => 'success', 'activos' => $n];
