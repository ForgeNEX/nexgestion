<?php
/**
 * GOOGLE BUSINESS · foto_programar — programa la subida de una foto para una
 * fecha FUTURA (estado → 'programada' + fecha_programada). Al cargar la vista
 * de fotos, las programadas vencidas pasan a 'subida' (simulación del
 * subidor). Historial tipo 'foto'.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_fotos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo  = $GLOBALS['pdo'];
$id   = (int)($_POST['id'] ?? 0);
$foto = $id > 0 ? gb_fetch('gb_fotos', $id) : null;
if (!$foto) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Foto no encontrada.']);
}
if (!in_array((string)$foto['estado'], ['subida', 'programada'], true)) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Solo se pueden programar fotos subidas o reprogramar programadas.']);
}

$fecha = trim((string)($_POST['fecha'] ?? ''));
$t     = $fecha !== '' ? strtotime($fecha . ' 00:00:00') : false;
if ($t === false) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Indica una fecha válida.']);
}
if ($t <= strtotime(date('Y-m-d') . ' 00:00:00')) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La fecha de programación debe ser futura.']);
}
$fechaIso = date('Y-m-d', $t);

$pdo->prepare("UPDATE gb_fotos SET estado = 'programada', fecha_programada = ?, fecha_subida = NULL WHERE id = ?")
    ->execute([$fechaIso, $id]);

gb_historial_log((int)$foto['listing_id'], 'foto', 'Programación',
    (string)($foto['fecha_programada'] ?: $foto['estado']),
    'Foto «' . (string)($foto['filename'] ?: '#' . $id) . '» programada para el ' . gb_date_es($fechaIso));
gb_completitud_refresh((int)$foto['listing_id']);

return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Foto programada para el ' . gb_date_es($fechaIso) . '.']);
