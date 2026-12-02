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
$itemId = gd_post_int('item_id');
if ($itemId <= 0) return ['ok' => false, 'error' => 'Ítem inválido.'];

try {
    $pdo->prepare('DELETE FROM mod_gestdoc_item_media_links WHERE expediente_item_id = ?')->execute([$itemId]);
    $pdo->prepare('DELETE FROM mod_gestdoc_expediente_items WHERE id = ?')->execute([$itemId]);
    return ['ok' => true, 'message' => 'Ítem eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar el ítem.'];
}
