<?php
/**
 * GOOGLE BUSINESS · post_delete — elimina definitivamente una publicación.
 * gb_posts no usa soft delete (solo gb_cuentas/gb_listings, regla dura 9).
 * La imagen NO se borra del storage: puede estar compartida con la galería
 * (gb_fotos) o con clones de otros lotes. Historial + completitud.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$post = $id ? gb_fetch('gb_posts', $id) : null;
if (!$post) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La publicación no existe.']);
}
$listingId = (int)$post['listing_id'];

$pdo->prepare('DELETE FROM gb_posts WHERE id = ?')->execute([$id]);

gb_historial_log($listingId, 'post', 'Publicación eliminada',
    '«' . (string)$post['titulo'] . '» (' . (string)$post['estado'] . ')', null);
gb_completitud_refresh($listingId);

return gb_action_respond(['ok' => true, 'msg' => 'Publicación «' . $post['titulo'] . '» eliminada.']);
