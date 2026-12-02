<?php
/**
 * NEX Obras · gob_mercado_precios · Acción masiva sobre estudios seleccionados.
 *   op=estado   → cambia el estado
 *   op=eliminar → borra (conservando los precios, como gobm_est_delete)
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_mercado.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
$op  = (string)($_POST['op'] ?? 'estado');
if (!$ids) return ['ok' => false, 'msg' => 'No hay estudios seleccionados.', 'type' => 'error'];

$n = 0;
try {
    if ($op === 'estado') {
        $estado = (string)($_POST['estado'] ?? '');
        $estados = gobm_estados_estudio();
        if (!isset($estados[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

        $up = $pdo->prepare('UPDATE gob_mp_estudios SET estado = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
        foreach ($ids as $eid) {
            $e = gob_fetch('gob_mp_estudios', $eid);
            if (!$e || $e['estado'] === $estado) continue;
            $up->execute([$estado, $eid]);
            gob_audit('mercado_precios', 'gob_mp_estudios', $eid, 'estado', 'estado', $e['estado'], $estado);
            $n++;
        }
        return ['ok' => true, 'type' => 'success',
                'msg' => $n . ' ' . ($n === 1 ? 'estudio' : 'estudios') . ' → ' . $estados[$estado]['label'] . '.'];
    }

    if ($op === 'eliminar') {
        foreach ($ids as $eid) {
            $e = gob_fetch('gob_mp_estudios', $eid);
            if (!$e) continue;
            $pdo->prepare('UPDATE gob_mp_precios SET estudio_id = NULL, resultado_id = NULL,
                           updated_at = ' . gob_sql_now($pdo) . ' WHERE estudio_id = ?')->execute([$eid]);
            $pdo->prepare('DELETE FROM gob_mp_resultados WHERE estudio_id = ?')->execute([$eid]);
            $pdo->prepare('DELETE FROM gob_mp_estudios WHERE id = ?')->execute([$eid]);
            gob_audit('mercado_precios', 'gob_mp_estudios', $eid, 'eliminar', 'titulo', $e['titulo'], null);
            $n++;
        }
        return ['ok' => true, 'type' => 'success',
                'msg' => $n . ' ' . ($n === 1 ? 'estudio eliminado' : 'estudios eliminados') . '. Sus precios se conservan en «Precios de mercado».'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error en la operación masiva: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación masiva no soportada: ' . $op, 'type' => 'error'];
