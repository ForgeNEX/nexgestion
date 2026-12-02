<?php
/**
 * FLOTA · foto_principal — marca una foto como principal del vehículo
 * (es_principal=1 en ella, 0 en el resto). POST id. Historial tipo 'foto'.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo  = $GLOBALS['pdo'];
$id   = (int)($_POST['id'] ?? 0);
$foto = $id > 0 ? fl_fetch('fl_fotos', $id) : null;
if (!$foto) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La foto no existe.']);
}
$vehId = (int)$foto['vehiculo_id'];

if ((int)$foto['es_principal'] === 1) {
    return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Esa foto ya es la principal.']);
}

$pdo->prepare('UPDATE fl_fotos SET es_principal = 0 WHERE vehiculo_id = ?')->execute([$vehId]);
$pdo->prepare('UPDATE fl_fotos SET es_principal = 1 WHERE id = ?')->execute([$id]);

fl_historial_log($vehId, 'foto', 'Foto principal', null, (string)$foto['filename']);

return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Foto marcada como principal.']);
