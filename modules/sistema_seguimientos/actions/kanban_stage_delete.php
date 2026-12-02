<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
$_GET['tab'] = 'kanban_stages';
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM mod_gpc_prospects WHERE kanban_stage_id = ?');
    $st->execute([$id]);
    $count = (int)$st->fetchColumn();
    if ($count > 0) {
        return ['ok' => false, 'error' => "No se puede eliminar: hay $count prospecto" . ($count > 1 ? 's' : '') . " en esta etapa. Muévelos a otra etapa antes de borrarla."];
    }
    try { $pdo->prepare('UPDATE mod_gpc_prospects_archive SET kanban_stage_id = NULL WHERE kanban_stage_id = ?')->execute([$id]); } catch (Throwable $e) {}
    $pdo->prepare('DELETE FROM mod_gpc_kanban_stages WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Etapa eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar: ' . $e->getMessage()];
}
