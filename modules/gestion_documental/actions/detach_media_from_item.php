<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$itemId  = gd_post_int('item_id');
$mediaId = gd_post_int('media_id');
if ($itemId <= 0 || $mediaId <= 0) return ['ok' => false, 'error' => 'Datos inválidos.'];

try {
    $pdo->prepare('DELETE FROM mod_gestdoc_item_media_links WHERE expediente_item_id = ? AND media_id = ?')
        ->execute([$itemId, $mediaId]);
    return ['ok' => true, 'message' => 'Documento desvinculado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo desvincular el documento.'];
}
