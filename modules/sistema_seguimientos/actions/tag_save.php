<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id    = (int)gpc_post('id', 0);
$name  = trim((string)gpc_post('name', ''));
$color = trim((string)gpc_post('color', '#3B82F6'));
if (!preg_match('/^#[0-9a-f]{3,8}$/i', $color)) $color = '#3B82F6';
$_GET['tab'] = 'tags';
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];
try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_gpc_tags SET name = ?, color = ? WHERE id = ?')->execute([$name, $color, $id]);
        return ['ok' => true, 'message' => 'Etiqueta actualizada.'];
    }
    $pdo->prepare('INSERT INTO mod_gpc_tags (name, color) VALUES (?, ?)')->execute([$name, $color]);
    return ['ok' => true, 'message' => 'Etiqueta creada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar (¿nombre duplicado?).'];
}
