<?php
/**
 * gobp_pre_reordenar · Sube o baja una partida dentro de su capítulo intercambiando el
 * campo `orden` con la partida contigua. dir = up|down.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$partidaId = (int)($_POST['partida_id'] ?? 0);
$dir       = (string)($_POST['dir'] ?? '');
$p = $partidaId > 0 ? gob_fetch('gob_presupuesto_partidas', $partidaId) : null;
if (!$p || !in_array($dir, ['up', 'down'], true)) return ['ok' => false, 'msg' => 'Parámetros no válidos.', 'type' => 'error'];

$capId = (int)$p['capitulo_id'];
$orden = (int)$p['orden'];

try {
    if ($dir === 'up') {
        $st = $pdo->prepare('SELECT id, orden FROM gob_presupuesto_partidas WHERE capitulo_id=? AND (orden < ? OR (orden = ? AND id < ?)) ORDER BY orden DESC, id DESC LIMIT 1');
        $st->execute([$capId, $orden, $orden, $partidaId]);
    } else {
        $st = $pdo->prepare('SELECT id, orden FROM gob_presupuesto_partidas WHERE capitulo_id=? AND (orden > ? OR (orden = ? AND id > ?)) ORDER BY orden ASC, id ASC LIMIT 1');
        $st->execute([$capId, $orden, $orden, $partidaId]);
    }
    $sib = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sib) return ['ok' => true, 'msg' => 'La partida ya está en el extremo.', 'type' => 'info'];

    // Intercambio de orden (garantiza que difieran aunque coincidan)
    $o1 = $orden; $o2 = (int)$sib['orden'];
    if ($o1 === $o2) { $o2 = $dir === 'up' ? $o1 - 1 : $o1 + 1; }
    $pdo->prepare('UPDATE gob_presupuesto_partidas SET orden=? WHERE id=?')->execute([$o2, $partidaId]);
    $pdo->prepare('UPDATE gob_presupuesto_partidas SET orden=? WHERE id=?')->execute([$o1, (int)$sib['id']]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Orden actualizado.', 'type' => 'success'];
