<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];

try {
    $pdo->prepare('DELETE FROM mod_gpc_prospect_tags WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_history       WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_custom_values WHERE prospect_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_prospects     WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Prospecto eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar: ' . $e->getMessage()];
}
