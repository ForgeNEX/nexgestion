<?php
/**
 * gobi_ia_recalcular · Reevaluación bajo demanda de los riesgos por reglas sobre
 * datos reales (gob_riesgos_calcular: tareas vencidas, desviación de coste,
 * incidencias repetidas). El job diario ya lo hace automáticamente; este botón
 * fuerza el recálculo ahora. Flash array con el nº de riesgos activos.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

try {
    $n = gobi_riesgos_calcular($pdo);
    gob_audit('ia', 'gob_riesgos', 0, 'recalcular', null, null, $n . ' riesgo(s) activos');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al recalcular riesgos: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Recálculo completado: ' . $n . ' riesgo(s) activos tras evaluar las reglas.', 'type' => 'success', 'activos' => $n];
