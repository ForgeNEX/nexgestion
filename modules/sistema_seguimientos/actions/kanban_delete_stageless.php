<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_kanban.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if ((string) gpc_post('delete_stageless', '') !== '1') {
    return ['ok' => false, 'error' => 'Solicitud de eliminación inválida.'];
}

try {
    $orphans = $pdo->query("SELECT id FROM mod_gpc_prospects
        WHERE section = 'KANBAN' AND (kanban_stage_id IS NULL OR kanban_stage_id = 0)")->fetchAll(PDO::FETCH_COLUMN);
    if ($orphans === []) {
        return ['ok' => true, 'message' => 'No quedan prospectos sin fase para eliminar.'];
    }

    $pdo->beginTransaction();
    $deleted = 0;
    foreach (array_chunk(array_map('intval', $orphans), 500) as $ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        foreach (['mod_gpc_prospect_tags', 'mod_gpc_history', 'mod_gpc_custom_values'] as $table) {
            $statement = $pdo->prepare("DELETE FROM {$table} WHERE prospect_id IN ({$placeholders})");
            $statement->execute($ids);
        }
        $statement = $pdo->prepare("DELETE FROM mod_gpc_prospects WHERE id IN ({$placeholders})");
        $statement->execute($ids);
        $deleted += $statement->rowCount();
    }
    $pdo->commit();

    return ['ok' => true, 'message' => $deleted . ' prospectos sin fase eliminados.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => 'Error al eliminar: ' . $e->getMessage()];
}
