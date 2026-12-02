<?php
/**
 * GOOGLE BUSINESS · keyword_delete — elimina una keyword SEO de la ficha y
 * TODO su histórico de posiciones (gb_rankings). Confirmación previa con
 * gbConfirm en la vista gb_seo.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$kw = $id ? gb_fetch('gb_keywords', $id) : null;
if (!$kw) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La keyword indicada no existe.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM gb_rankings WHERE keyword_id = ?');
$st->execute([$id]);
$nRank = (int)$st->fetchColumn();

$pdo->prepare('DELETE FROM gb_rankings WHERE keyword_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM gb_keywords WHERE id = ?')->execute([$id]);

gb_historial_log((int)$kw['listing_id'], 'sistema', 'Keyword SEO eliminada', (string)$kw['keyword'], null);

return gb_action_respond(['ok' => true,
    'msg' => 'Keyword «' . $kw['keyword'] . '» eliminada'
           . ($nRank ? ' junto a sus ' . $nRank . ' mediciones de posición.' : '.')]);
