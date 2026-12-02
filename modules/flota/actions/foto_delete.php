<?php
/**
 * FLOTA · foto_delete — elimina una foto de la galería (fila + fichero).
 * POST id. Si era la principal, promociona la siguiente (menor orden).
 * Historial tipo 'foto'.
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

// Fichero físico (validado dentro de storage/)
$abs = fl_storage_path((string)$foto['path']);
if ($abs !== null && is_file($abs)) @unlink($abs);

$pdo->prepare('DELETE FROM fl_fotos WHERE id = ?')->execute([$id]);

// Si era la principal, promocionar la siguiente por orden
if ((int)$foto['es_principal'] === 1) {
    $st = $pdo->prepare('SELECT id FROM fl_fotos WHERE vehiculo_id = ? ORDER BY orden, id LIMIT 1');
    $st->execute([$vehId]);
    $nextId = $st->fetchColumn();
    if ($nextId) {
        $pdo->prepare('UPDATE fl_fotos SET es_principal = 1 WHERE id = ?')->execute([(int)$nextId]);
    }
}

fl_historial_log($vehId, 'foto', 'Galería', (string)$foto['filename'], 'Foto eliminada');

return fl_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Foto eliminada.']);
