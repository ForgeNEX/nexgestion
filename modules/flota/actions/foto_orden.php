<?php
/**
 * FLOTA · foto_orden — mueve una foto en la galería. POST {id, dir: up|down}
 * (up = hacia el principio). Renumera la secuencia del vehículo en pasos de 10
 * e intercambia la posición con la vecina, robusto ante órdenes duplicados.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

// ── Modo arrastrar-y-soltar: POST {vehiculo_id, ids[]} = orden completo ─────
if (!empty($_POST['ids']) && is_array($_POST['ids'])) {
    $vehId = (int)($_POST['vehiculo_id'] ?? 0);
    $nuevo = array_values(array_unique(array_map('intval', $_POST['ids'])));
    $st = $pdo->prepare('SELECT id FROM fl_fotos WHERE vehiculo_id = ? ORDER BY orden, id');
    $st->execute([$vehId]);
    $actual = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    // El orden recibido debe ser una permutación exacta de la galería del vehículo
    $a = $actual; $b = $nuevo; sort($a); sort($b);
    if (!$actual || $a !== $b) {
        return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El orden recibido no coincide con la galería del vehículo.']);
    }
    $upd = $pdo->prepare('UPDATE fl_fotos SET orden = ? WHERE id = ?');
    foreach ($nuevo as $i => $fid) {
        $upd->execute([($i + 1) * 10, $fid]);
    }
    return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Orden de la galería actualizado.']);
}

// ── Modo flechas (compatibilidad): POST {id, dir: up|down} ──────────────────
$id  = (int)($_POST['id'] ?? 0);
$dir = (string)($_POST['dir'] ?? '');
if (!in_array($dir, ['up', 'down'], true)) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Dirección no válida (up|down).']);
}
$foto = $id > 0 ? fl_fetch('fl_fotos', $id) : null;
if (!$foto) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La foto no existe.']);
}
$vehId = (int)$foto['vehiculo_id'];

$st = $pdo->prepare('SELECT id FROM fl_fotos WHERE vehiculo_id = ? ORDER BY orden, id');
$st->execute([$vehId]);
$ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);

$pos = array_search($id, $ids, true);
if ($pos === false) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La foto no pertenece a la galería.']);
}
$destino = $dir === 'up' ? $pos - 1 : $pos + 1;
if ($destino < 0 || $destino >= count($ids)) {
    return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'La foto ya está en el extremo.']);
}

// Intercambio + renumeración estable en pasos de 10
[$ids[$pos], $ids[$destino]] = [$ids[$destino], $ids[$pos]];
$upd = $pdo->prepare('UPDATE fl_fotos SET orden = ? WHERE id = ?');
foreach ($ids as $i => $fid) {
    $upd->execute([($i + 1) * 10, $fid]);
}

return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Orden de la galería actualizado.']);
