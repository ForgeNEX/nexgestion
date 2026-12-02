<?php
/**
 * GOOGLE BUSINESS · competidor_delete — elimina un competidor vigilado y TODO
 * su historial de snapshots (gb_competidor_historial). Confirmación previa
 * con gbConfirm en la vista gb_seo.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$comp = $id ? gb_fetch('gb_competidores', $id) : null;
if (!$comp) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El competidor indicado no existe.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM gb_competidor_historial WHERE competidor_id = ?');
$st->execute([$id]);
$nHist = (int)$st->fetchColumn();

$pdo->prepare('DELETE FROM gb_competidor_historial WHERE competidor_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM gb_competidores WHERE id = ?')->execute([$id]);

gb_historial_log((int)$comp['listing_id'], 'sistema', 'Competidor eliminado', (string)$comp['nombre'], null);

return gb_action_respond(['ok' => true,
    'msg' => 'Competidor «' . $comp['nombre'] . '» eliminado'
           . ($nHist ? ' junto a sus ' . $nHist . ' snapshots de evolución.' : '.')]);
