<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    // Si es sector raíz, borra también subsectores
    $pdo->prepare('DELETE FROM mod_gpc_sectors WHERE parent_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_sectors WHERE id = ?')->execute([$id]);
    // Limpia referencias en prospectos / clientes
    $pdo->prepare('UPDATE mod_gpc_prospects SET sector_id = NULL WHERE sector_id = ?')->execute([$id]);
    $pdo->prepare('UPDATE mod_gpc_prospects SET subsector_id = NULL WHERE subsector_id = ?')->execute([$id]);
    $pdo->prepare('UPDATE mod_gpc_clients SET sector_id = NULL WHERE sector_id = ?')->execute([$id]);
    $_GET['tab'] = 'sectors';
    return ['ok' => true, 'message' => 'Sector eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar: ' . $e->getMessage()];
}
