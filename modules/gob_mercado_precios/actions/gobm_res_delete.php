<?php
/**
 * NEX Obras · gob_mercado_precios · Elimina un resultado web del estudio.
 * Los precios extraídos de él se conservan (quedan sin resultado_id) porque
 * pueden estar ya promocionados al banco; su fuente_url sigue apuntando al
 * original.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_estudio_detalle.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$r = $id > 0 ? gob_fetch('gob_mp_resultados', $id) : null;
if (!$r) return ['ok' => false, 'msg' => 'Ese resultado ya no existe.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE gob_mp_precios SET resultado_id = NULL, updated_at = ' . gob_sql_now($pdo) . ' WHERE resultado_id = ?')
        ->execute([$id]);
    $pdo->prepare('DELETE FROM gob_mp_resultados WHERE id = ?')->execute([$id]);
    gob_audit('mercado_precios', 'gob_mp_resultados', $id, 'eliminar', 'url', (string)$r['url'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

gobm_estudio_recalc($pdo, (int)$r['estudio_id']);
return ['ok' => true, 'type' => 'success', 'msg' => 'Resultado de ' . $r['dominio'] . ' eliminado del estudio.'];
