<?php
/**
 * GOOGLE BUSINESS · radar_rec_descartar — descarta una recomendación del
 * radar (estado 'descartada'; deja de aparecer en «Oportunidades»).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$rec = gb_fetch('gb_recomendaciones', $id);
if (!$rec) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La recomendación no existe.']);
}
if ((string)$rec['estado'] === 'descartada') {
    return gb_action_respond(['ok' => true, 'msg' => 'La recomendación ya estaba descartada.']);
}

$pdo->prepare("UPDATE gb_recomendaciones SET estado = 'descartada', updated_at = ? WHERE id = ?")
    ->execute([date('Y-m-d H:i:s'), $id]);
gb_historial_log((int)$rec['listing_id'], 'sistema', 'Recomendación descartada', null, (string)$rec['titulo']);

return gb_action_respond(['ok' => true, 'msg' => 'Recomendación descartada («' . $rec['titulo'] . '»).']);
