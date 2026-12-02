<?php
/**
 * fin_umbral_save · Edición inline del umbral de desviación (%) de una obra
 * (go_obras.umbral_desviacion_pct). Devuelve flash array (la vista re-renderiza
 * la fila con el nuevo estado ok/riesgo/desviada calculado por go_desviacion_obra).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_finanzas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$obra   = $id > 0 ? go_fetch('go_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'Obra no encontrada.', 'type' => 'error'];

$umbral = go_dec($_POST['umbral'] ?? '');
if ($umbral === null || $umbral <= 0 || $umbral > 100) {
    return ['ok' => false, 'msg' => 'El umbral debe ser un porcentaje entre 0 y 100.', 'type' => 'error'];
}

try {
    $pdo->prepare("UPDATE go_obras SET umbral_desviacion_pct=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([$umbral, $id]);
    go_audit('finanzas', 'go_obras', $id, 'umbral', 'umbral_desviacion_pct', $obra['umbral_desviacion_pct'], $umbral);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el umbral: ' . $e->getMessage(), 'type' => 'error'];
}

// Estado recalculado con el nuevo umbral (para que el cliente pinte el badge)
$obra['umbral_desviacion_pct'] = $umbral;
$d = go_desviacion_obra($pdo, $obra);

return [
    'ok'     => true,
    'msg'    => 'Umbral de ' . $obra['numero'] . ' actualizado a ' . go_pct($umbral, 1) . '.',
    'type'   => 'success',
    'estado' => $d['estado'],
    'pct'    => $d['pct'],
];
