<?php
/**
 * PROYECTOS · actions/ia_prediccion.php — Predicción de fecha de fin por
 * ritmo real de avance (pj_prediccion_fin). Respuesta JSON para el botón
 * «Recalcular» de la tarjeta de predicción del tab Resumen (fetch SIN
 * HX-Request). Honesto: si no hay datos suficientes lo dice, sin inventar.
 * Devuelve el array — NUNCA hace echo.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.ver']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$pid = (int)($_POST['pid'] ?? $_POST['proyecto_id'] ?? $_GET['id'] ?? 0);
if ($pid <= 0 || !pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

try {
    $pred = pj_prediccion_fin($pdo, $pid);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al calcular la predicción: ' . $e->getMessage()];
}

if ($pred === null) {
    return [
        'ok'         => true,
        'prediccion' => null,
        'texto'      => 'Sin datos suficientes para predecir el fin: hace falta fecha de inicio y algo de avance registrado.',
    ];
}

$texto = 'Al ritmo actual (' . str_replace('.', ',', (string)$pred['ritmo_semanal']) . ' puntos de avance/semana) el proyecto terminaría el '
       . pj_date_es($pred['fecha_estimada'])
       . ' (' . str_replace('.', ',', (string)$pred['semanas_restantes']) . ' semanas restantes).';
if (isset($pred['vs_objetivo_dias']) && $pred['vs_objetivo_dias'] !== null) {
    $d = (int)$pred['vs_objetivo_dias'];
    $texto .= $d > 0
        ? ' Eso son ' . $d . ' días MÁS TARDE que la fecha objetivo.'
        : ($d < 0 ? ' Eso son ' . abs($d) . ' días antes de la fecha objetivo.' : ' Justo en la fecha objetivo.');
}

return ['ok' => true, 'prediccion' => $pred, 'texto' => $texto];
