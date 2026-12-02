<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Crea una etiqueta desde el formulario de prospecto. Devuelve JSON si se
 * solicita con format=json (uso inline); si no, vuelve al formulario.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$name   = trim((string)gpc_post('name', ''));
$color  = trim((string)gpc_post('color', '#3B82F6'));
$format = (string)gpc_post('format', '');
$backId = (int)gpc_post('back_id', 0);

if (!preg_match('/^#[0-9a-f]{3,8}$/i', $color)) $color = '#3B82F6';

$respond = function(bool $ok, string $msg, ?array $tag = null) use ($format, $backId) {
    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $msg, 'tag' => $tag], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $_GET['mode'] = 'new';
    if ($backId > 0) $_GET['id'] = $backId;
    return ['ok' => $ok, ($ok ? 'message' : 'error') => $msg];
};

if ($name === '') return $respond(false, 'Nombre requerido.');

try {
    $pdo->prepare('INSERT INTO mod_gpc_tags (name, color) VALUES (?, ?)')->execute([$name, $color]);
    $id = (int)$pdo->lastInsertId();
    return $respond(true, 'Etiqueta creada.', ['id' => $id, 'name' => $name, 'color' => $color]);
} catch (Throwable $e) {
    return $respond(false, 'No se pudo crear (¿nombre duplicado?).');
}
