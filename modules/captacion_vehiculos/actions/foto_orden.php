<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · foto_orden — reordena la galería de la captación.
 *
 * Admite las dos formas que usa la ficha:
 *  - ids[]  → orden completo resultante de arrastrar una foto sobre otra;
 *  - id + dir (up|down) → mover una foto una posición (botones de la tarjeta,
 *    pensados para pantallas táctiles donde arrastrar no es cómodo).
 * Audita y marca actividad (cv_touch).
 *
 * POST: captacion_id + ids[]  |  id + dir.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$ids    = $_POST['ids'] ?? null;
$id     = (int)($_POST['id'] ?? 0);
$dir    = strtolower(trim((string)($_POST['dir'] ?? '')));
$captId = (int)($_POST['captacion_id'] ?? 0);

if ($captId <= 0 && $id > 0) {
    $row = cv_fetch('cv_fotos', $id);
    if ($row) $captId = (int)$row['captacion_id'];
}
$c = $captId > 0 ? cv_captacion($captId) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$st = $pdo->prepare('SELECT id FROM cv_fotos WHERE captacion_id = ? ORDER BY orden, id');
$st->execute([$captId]);
$actuales = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
if (!$actuales) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esta captación no tiene fotos que ordenar.']);
}

$nuevo = [];
if (is_array($ids) && $ids) {
    foreach ($ids as $v) {
        $v = (int)$v;
        if ($v > 0 && in_array($v, $actuales, true) && !in_array($v, $nuevo, true)) $nuevo[] = $v;
    }
    // Las que no viajaron en la petición conservan su posición al final.
    foreach ($actuales as $v) if (!in_array($v, $nuevo, true)) $nuevo[] = $v;
} elseif ($id > 0 && in_array($dir, ['up', 'down'], true)) {
    $pos = array_search($id, $actuales, true);
    if ($pos === false) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La foto no pertenece a esta captación.']);
    }
    $nuevo   = $actuales;
    $destino = $dir === 'up' ? $pos - 1 : $pos + 1;
    if ($destino < 0 || $destino >= count($nuevo)) {
        return cv_action_respond(['ok' => true, 'type' => 'info', 'msg' => 'La foto ya está en el extremo de la galería.']);
    }
    $tmp             = $nuevo[$destino];
    $nuevo[$destino] = $nuevo[$pos];
    $nuevo[$pos]     = $tmp;
} else {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió el nuevo orden de la galería.']);
}

$upd = $pdo->prepare('UPDATE cv_fotos SET orden = ? WHERE id = ? AND captacion_id = ?');
$n = 0;
foreach ($nuevo as $i => $fotoId) {
    $upd->execute([($i + 1) * 10, $fotoId, $captId]);
    $n++;
}

cv_audit($captId, 'foto', 'Orden de la galería', null, 'Reordenadas ' . $n . ' fotos');
cv_touch($captId, 'foto');

return cv_action_respond(['ok' => true, 'type' => 'success', 'orden' => $nuevo, 'msg' => 'Galería reordenada.']);
