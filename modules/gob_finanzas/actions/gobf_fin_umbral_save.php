<?php
/**
 * gobf_fin_umbral_save · Edición inline del umbral de desviación (%) de una obra
 * (gob_obras.umbral_desviacion_pct). Devuelve flash array (la vista re-renderiza
 * la fila con el nuevo estado ok/riesgo/desviada calculado por gob_desviacion_obra).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_finanzas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
// Motor de desviación = módulo Obras (suggests): degradar si falta.
if (!gob_module_active('gob_obras') || !is_file(__DIR__ . '/../../gob_obras/lib.php')) {
    return ['ok' => false, 'msg' => 'Instala el módulo Obras y proyectos para usar las desviaciones.', 'type' => 'warning'];
}
require_once __DIR__ . '/../../gob_obras/lib.php';

$id     = (int)($_POST['id'] ?? 0);
$obra   = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'Obra no encontrada.', 'type' => 'error'];

$umbral = gob_dec($_POST['umbral'] ?? '');
if ($umbral === null || $umbral <= 0 || $umbral > 100) {
    return ['ok' => false, 'msg' => 'El umbral debe ser un porcentaje entre 0 y 100.', 'type' => 'error'];
}

try {
    $pdo->prepare("UPDATE gob_obras SET umbral_desviacion_pct=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$umbral, $id]);
    gob_audit('finanzas', 'gob_obras', $id, 'umbral', 'umbral_desviacion_pct', $obra['umbral_desviacion_pct'], $umbral);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el umbral: ' . $e->getMessage(), 'type' => 'error'];
}

// Estado recalculado con el nuevo umbral (para que el cliente pinte el badge)
$obra['umbral_desviacion_pct'] = $umbral;
$d = gobo_desviacion_obra($pdo, $obra);

return [
    'ok'     => true,
    'msg'    => 'Umbral de ' . $obra['numero'] . ' actualizado a ' . gob_pct($umbral, 1) . '.',
    'type'   => 'success',
    'estado' => $d['estado'],
    'pct'    => $d['pct'],
];
