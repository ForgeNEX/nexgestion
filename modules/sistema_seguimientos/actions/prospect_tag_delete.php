<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Elimina una etiqueta del catálogo desde el formulario de prospecto. Devuelve
 * JSON si format=json; si no, vuelve al formulario.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$id     = (int)gpc_post('id', 0);
$format = (string)gpc_post('format', '');
$backId = (int)gpc_post('back_id', 0);

$respond = function(bool $ok, string $msg) use ($format, $backId, $id) {
    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $msg, 'id' => $id], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $_GET['mode'] = 'new';
    if ($backId > 0) $_GET['id'] = $backId;
    return ['ok' => $ok, ($ok ? 'message' : 'error') => $msg];
};

if ($id <= 0) return $respond(false, 'ID requerido.');

try {
    $pdo->prepare('DELETE FROM mod_gpc_prospect_tags WHERE tag_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_tags WHERE id = ?')->execute([$id]);
    return $respond(true, 'Etiqueta eliminada.');
} catch (Throwable $e) {
    return $respond(false, 'No se pudo eliminar.');
}
