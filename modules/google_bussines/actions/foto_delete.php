<?php
/**
 * GOOGLE BUSINESS · foto_delete — elimina una foto de la galería. Borrado
 * FÍSICO (gb_fotos no usa deleted_at): borra la fila y el fichero de disco
 * (gb_storage_path validado; solo si ninguna otra fila/post lo referencia).
 * Historial tipo 'foto' + refresco de completitud.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_fotos.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo  = $GLOBALS['pdo'];
$id   = (int)($_POST['id'] ?? 0);
$foto = $id > 0 ? gb_fetch('gb_fotos', $id) : null;
if (!$foto) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Foto no encontrada.']);
}

$listingId = (int)$foto['listing_id'];
$path      = (string)$foto['path'];

$pdo->prepare('DELETE FROM gb_fotos WHERE id = ?')->execute([$id]);

// Fichero de disco: solo si ninguna otra foto ni post lo sigue usando.
$enUso = 0;
try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_fotos WHERE path = ?');
    $st->execute([$path]);
    $enUso += (int)$st->fetchColumn();
    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_posts WHERE imagen_path = ?');
    $st->execute([$path]);
    $enUso += (int)$st->fetchColumn();
} catch (Throwable $e) { /* gb_posts aún sin crear */ }
if ($enUso === 0) {
    $abs = gb_storage_path($path);
    if ($abs !== null && is_file($abs)) @unlink($abs);
}

gb_historial_log($listingId, 'foto', 'Galería', (string)($foto['filename'] ?: $path), 'Foto eliminada');
gb_completitud_refresh($listingId);

return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Foto eliminada correctamente.']);
