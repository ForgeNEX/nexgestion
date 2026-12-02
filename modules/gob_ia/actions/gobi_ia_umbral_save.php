<?php
/**
 * gobi_ia_umbral_save · Edita el umbral de desviación (%) de una obra desde la
 * vista de riesgos IA (gob_obras.umbral_desviacion_pct). El umbral define
 * cuándo gob_riesgos_calcular dispara el riesgo de sobrecoste. Flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$obra = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'Obra no encontrada.', 'type' => 'error'];

$umbral = gob_dec($_POST['umbral'] ?? '');
if ($umbral === null || $umbral <= 0 || $umbral > 100) {
    return ['ok' => false, 'msg' => 'El umbral debe ser un porcentaje entre 0 y 100.', 'type' => 'error'];
}

try {
    $pdo->prepare("UPDATE gob_obras SET umbral_desviacion_pct=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([$umbral, $id]);
    gob_audit('ia', 'gob_obras', $id, 'umbral', 'umbral_desviacion_pct', $obra['umbral_desviacion_pct'], $umbral);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el umbral: ' . $e->getMessage(), 'type' => 'error'];
}

// Estado de desviación recalculado con el nuevo umbral
$obra['umbral_desviacion_pct'] = $umbral;
$d = gobo_desviacion_obra($pdo, $obra);

return [
    'ok'     => true,
    'msg'    => 'Umbral de ' . $obra['numero'] . ' actualizado a ' . gob_pct($umbral, 1) . ' (estado: ' . $d['estado'] . '). Pulsa «Recalcular ahora» para reevaluar los riesgos.',
    'type'   => 'success',
    'estado' => $d['estado'],
    'pct'    => $d['pct'],
];
