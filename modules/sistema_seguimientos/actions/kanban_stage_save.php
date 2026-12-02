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
$_GET['tab'] = 'kanban_stages';
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];
$color    = (string)gpc_post('color', 'indigo');
$order    = (int)gpc_post('order_pos', 100);
$isFirst  = gpc_post('is_first') ? 1 : 0;
$isFinal  = gpc_post('is_final') ? 1 : 0;
$sectorId = (int)gpc_post('sector_id', 0) ?: null;
$slug     = gpc_slugify($name);
try {
    if ($isFirst) {
        if ($sectorId) {
            $pdo->prepare('UPDATE mod_gpc_kanban_stages SET is_first = 0 WHERE sector_id = ?')->execute([$sectorId]);
        } else {
            $pdo->exec('UPDATE mod_gpc_kanban_stages SET is_first = 0 WHERE sector_id IS NULL');
        }
    }
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_gpc_kanban_stages SET name = ?, slug = ?, color = ?, order_pos = ?, is_first = ?, is_final = ? WHERE id = ?')
            ->execute([$name, $slug, $color, $order, $isFirst, $isFinal, $id]);
        return ['ok' => true, 'message' => 'Etapa actualizada.'];
    }
    $pdo->prepare('INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final) VALUES (?,?,?,?,?,?,?)')
        ->execute([$sectorId, $slug, $name, $color, $order, $isFirst, $isFinal]);
    return ['ok' => true, 'message' => 'Etapa creada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()];
}
