<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];

$id       = (int)gpc_post('id', 0);
$parentId = (int)gpc_post('parent_id', 0) ?: null;
$color    = trim((string)gpc_post('color', '#6366f1'));
if (!preg_match('/^#[0-9a-f]{3,8}$/i', $color)) $color = '#6366f1';
$slug     = gpc_slugify($name);

$_GET['tab'] = 'sectors';

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE mod_gpc_sectors SET name = ?, slug = ?, color = ? WHERE id = ?")
            ->execute([$name, $slug, $color, $id]);
        return ['ok' => true, 'message' => 'Actualizado.'];
    }
    $pdo->prepare("INSERT INTO mod_gpc_sectors (parent_id, name, slug, color, order_pos) VALUES (?,?,?,?,?)")
        ->execute([$parentId, $name, $slug, $color, 100]);
    return ['ok' => true, 'message' => $parentId ? 'Subsector creado.' : 'Sector creado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar (¿duplicado?): ' . $e->getMessage()];
}
