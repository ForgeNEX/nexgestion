<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$ids = array_map('intval', (array)($_POST['ids'] ?? []));
$ids = array_values(array_filter($ids, fn($i) => $i > 0));
if (!$ids) return ['ok' => false, 'error' => 'Selecciona al menos un prospecto.'];

$op = (string)gpc_post('op', '');
try {
    $in = implode(',', array_fill(0, count($ids), '?'));
    switch ($op) {
        case 'move_section':
            $section = strtoupper((string)gpc_post('section', ''));
            if (!in_array($section, array_keys(gpc_section_catalog()), true)) return ['ok' => false, 'error' => 'Sección inválida.'];
            $bulkKanbanStage = null;
            if ($section === 'KANBAN') {
                $ks = $pdo->query("SELECT id FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND is_first = 1 ORDER BY order_pos ASC LIMIT 1")->fetchColumn();
                if (!$ks) $ks = $pdo->query("SELECT id FROM mod_gpc_kanban_stages WHERE sector_id IS NULL ORDER BY order_pos ASC LIMIT 1")->fetchColumn();
                $bulkKanbanStage = (int)$ks ?: null;
                if (!$bulkKanbanStage) return ['ok' => false, 'error' => 'No hay fases Kanban disponibles. Crea al menos una en Configuración.'];
            }
            $pdo->prepare("UPDATE mod_gpc_prospects SET section = ?, status = ?, kanban_stage_id = CASE WHEN ? = 'KANBAN' THEN ? ELSE kanban_stage_id END, updated_at = CURRENT_TIMESTAMP WHERE id IN ($in)")
                ->execute(array_merge([$section, gpc_section_to_status($section), $section, $bulkKanbanStage], $ids));
            foreach ($ids as $i) gpc_log_event($pdo, (int)$i, 'section_changed', "Bulk → $section", ['to' => $section]);
            return ['ok' => true, 'message' => count($ids) . ' prospectos movidos.'];
        case 'set_sector':
            $secId = (int)gpc_post('sector_id', 0) ?: null;
            $pdo->prepare("UPDATE mod_gpc_prospects SET sector_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id IN ($in)")
                ->execute(array_merge([$secId], $ids));
            return ['ok' => true, 'message' => 'Sector aplicado a ' . count($ids) . '.'];
        case 'add_tag':
            $tagId = (int)gpc_post('tag_id', 0);
            if ($tagId <= 0) return ['ok' => false, 'error' => 'Tag requerido.'];
            $ins = $pdo->prepare('INSERT OR IGNORE INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (?,?)');
            foreach ($ids as $i) try { $ins->execute([(int)$i, $tagId]); } catch (Throwable $e) {}
            return ['ok' => true, 'message' => 'Etiqueta aplicada.'];
        case 'delete':
            $pdo->prepare("DELETE FROM mod_gpc_prospect_tags WHERE prospect_id IN ($in)")->execute($ids);
            $pdo->prepare("DELETE FROM mod_gpc_history       WHERE prospect_id IN ($in)")->execute($ids);
            $pdo->prepare("DELETE FROM mod_gpc_custom_values WHERE prospect_id IN ($in)")->execute($ids);
            $pdo->prepare("DELETE FROM mod_gpc_prospects     WHERE id IN ($in)")->execute($ids);
            return ['ok' => true, 'message' => count($ids) . ' eliminados.'];
        default:
            return ['ok' => false, 'error' => 'Operación no soportada.'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo aplicar: ' . $e->getMessage()];
}
