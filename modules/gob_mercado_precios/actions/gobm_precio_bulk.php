<?php
/**
 * NEX Obras · gob_mercado_precios · Acción masiva sobre precios seleccionados.
 *   op=verificar   → marca como revisados por una persona
 *   op=fiabilidad  → reetiqueta la confianza de la fuente
 *   op=promover    → los manda al Banco de precios (delegando en la lib)
 *   op=eliminar    → borra
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_precios.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
$op  = (string)($_POST['op'] ?? 'verificar');
if (!$ids) return ['ok' => false, 'msg' => 'No hay precios seleccionados.', 'type' => 'error'];

$n = 0;
try {
    if ($op === 'verificar') {
        $val = (string)($_POST['valor'] ?? '1') === '1' ? 1 : 0;
        $up = $pdo->prepare('UPDATE gob_mp_precios SET verificado = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
        foreach ($ids as $pid) {
            $p = gob_fetch('gob_mp_precios', $pid);
            if (!$p || (int)$p['verificado'] === $val) continue;
            $up->execute([$val, $pid]);
            gob_audit('mercado_precios', 'gob_mp_precios', $pid, 'verificar', 'verificado', $p['verificado'], $val);
            $n++;
        }
        return ['ok' => true, 'type' => 'success',
                'msg' => $n . ' ' . ($n === 1 ? 'precio marcado' : 'precios marcados') . ' como ' . ($val ? 'verificados' : 'sin verificar') . '.'];
    }

    if ($op === 'fiabilidad') {
        $f = (string)($_POST['fiabilidad'] ?? '');
        if (!isset(gobm_fiabilidades()[$f])) return ['ok' => false, 'msg' => 'Fiabilidad no válida.', 'type' => 'error'];
        $up = $pdo->prepare('UPDATE gob_mp_precios SET fiabilidad = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?');
        foreach ($ids as $pid) {
            $p = gob_fetch('gob_mp_precios', $pid);
            if (!$p || (string)$p['fiabilidad'] === $f) continue;
            $up->execute([$f, $pid]);
            gob_audit('mercado_precios', 'gob_mp_precios', $pid, 'fiabilidad', 'fiabilidad', $p['fiabilidad'], $f);
            $n++;
        }
        return ['ok' => true, 'type' => 'success',
                'msg' => $n . ' ' . ($n === 1 ? 'precio' : 'precios') . ' → fiabilidad ' . gobm_fiabilidades()[$f]['label'] . '.'];
    }

    if ($op === 'promover') {
        if (!gobm_banco_disponible($pdo)) {
            return ['ok' => false, 'type' => 'warning',
                    'msg' => 'El Banco de precios no está disponible: hace falta el módulo «Presupuestos IA» instalado.'];
        }
        $fallos = 0;
        foreach ($ids as $pid) {
            gobm_promover_al_banco($pdo, $pid)['ok'] ? $n++ : $fallos++;
        }
        $msg = $n . ' ' . ($n === 1 ? 'precio promocionado' : 'precios promocionados') . ' al Banco de precios.';
        if ($fallos > 0) $msg .= ' ' . $fallos . ' no se pudieron promocionar (revisa que tengan importe).';
        return ['ok' => $n > 0, 'type' => $fallos > 0 ? 'warning' : 'success', 'msg' => $msg];
    }

    if ($op === 'eliminar') {
        $del = $pdo->prepare('DELETE FROM gob_mp_precios WHERE id = ?');
        $estudios = [];
        foreach ($ids as $pid) {
            $p = gob_fetch('gob_mp_precios', $pid);
            if (!$p) continue;
            $estudios[(int)($p['estudio_id'] ?? 0)] = true;
            $del->execute([$pid]);
            gob_audit('mercado_precios', 'gob_mp_precios', $pid, 'eliminar', 'concepto', $p['concepto'], null);
            $n++;
        }
        foreach (array_keys($estudios) as $eid) { if ($eid > 0) gobm_estudio_recalc($pdo, $eid); }
        return ['ok' => true, 'type' => 'success',
                'msg' => $n . ' ' . ($n === 1 ? 'precio eliminado' : 'precios eliminados') . '.'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error en la operación masiva: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => false, 'msg' => 'Operación masiva no soportada: ' . $op, 'type' => 'error'];
