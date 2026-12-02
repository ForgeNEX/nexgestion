<?php
/**
 * GOOGLE BUSINESS · alertas_leidas — marca TODAS las alertas no leídas de la
 * ficha como leídas.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo       = $GLOBALS['pdo'];
$listingId = (int)($_POST['listing_id'] ?? 0);

$listing = gb_listing($listingId);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$st = $pdo->prepare('UPDATE gb_alertas SET leida = 1 WHERE listing_id = ? AND leida = 0');
$st->execute([$listingId]);
$n = (int)$st->rowCount();

return gb_action_respond(['ok' => true, 'n' => $n,
    'msg' => $n > 0
        ? $n . ' alerta' . ($n === 1 ? '' : 's') . ' marcada' . ($n === 1 ? '' : 's') . ' como leída' . ($n === 1 ? '' : 's') . '.'
        : 'No había alertas pendientes de leer.']);
