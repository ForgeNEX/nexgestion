<?php
/**
 * GOOGLE BUSINESS · radar_rec_tarea — convierte una recomendación del radar
 * en una tarea del checklist (gb_tarea_crear, origen 'radar') y marca la
 * recomendación con estado 'tarea'.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$rec = gb_fetch('gb_recomendaciones', $id);
if (!$rec) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La recomendación no existe.']);
}
if (in_array((string)$rec['estado'], ['tarea', 'hecha', 'descartada'], true)) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esta recomendación ya fue gestionada (' . $rec['estado'] . ').']);
}

$tipoLabel = gb_tipos_recomendacion()[(string)$rec['tipo']]['label'] ?? (string)$rec['tipo'];
$tareaId = gb_tarea_crear(
    (int)$rec['listing_id'],
    (string)$rec['titulo'],
    '[' . $tipoLabel . ' · radar] ' . (string)($rec['detalle'] ?? ''),
    'radar'
);
$pdo->prepare("UPDATE gb_recomendaciones SET estado = 'tarea', updated_at = ? WHERE id = ?")
    ->execute([date('Y-m-d H:i:s'), $id]);

gb_historial_log((int)$rec['listing_id'], 'sistema', 'Recomendación → tarea', null, (string)$rec['titulo']);

return gb_action_respond(['ok' => true, 'tarea_id' => $tareaId,
    'msg' => 'Recomendación convertida en tarea #' . $tareaId . ' («' . $rec['titulo'] . '»).']);
