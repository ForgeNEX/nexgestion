<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$id      = (int)gpc_post('id', 0);
$section = strtoupper((string)gpc_post('section', ''));
$allowed = array_keys(gpc_section_catalog());

if ($id <= 0)                                  return ['ok' => false, 'error' => 'ID requerido.'];
if (!in_array($section, $allowed, true))       return ['ok' => false, 'error' => 'Sección no válida.'];

try {
    $cur = $pdo->prepare('SELECT id, section, name, sector_id, company_name, email, mobile_phone, landline_phone, address, province FROM mod_gpc_prospects WHERE id = ? LIMIT 1');
    $cur->execute([$id]);
    $row = $cur->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Prospecto no encontrado.'];

    $previous = (string)$row['section'];
    $newStatus = gpc_section_to_status($section);

    // En Kanban posicionamos en la primera etapa por defecto
    $newKanbanStage   = null;
    $newFollowupStage = null;

    if ($section === 'KANBAN') {
        $chk = $pdo->prepare('SELECT id FROM mod_gpc_kanban_stages WHERE id = ? LIMIT 1');
        $chk->execute([(int)gpc_post('kanban_stage_id', 0)]);
        $newKanbanStage = (int)($chk->fetchColumn() ?: 0) ?: null;
        if (!$newKanbanStage) return ['ok' => false, 'error' => 'Debes elegir una fase Kanban antes de mover el prospecto.'];
    }
    if ($section === 'FOLLOWUP') {
        try {
            $st = $pdo->query("SELECT id FROM mod_gpc_followup_stages ORDER BY order_pos ASC LIMIT 1");
            $newFollowupStage = (int)($st->fetchColumn() ?: 0) ?: null;
        } catch (Throwable $e) {}
    }

    $pdo->prepare("UPDATE mod_gpc_prospects
        SET section = ?, status = ?, kanban_stage_id = ?, followup_stage_id = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?")
        ->execute([$section, $newStatus, $newKanbanStage, $newFollowupStage, $id]);

    gpc_log_event($pdo, $id, 'section_changed', "Movido de $previous a $section", [
        'from' => $previous, 'to' => $section, 'kanban_stage_id' => $newKanbanStage, 'followup_stage_id' => $newFollowupStage,
    ]);
    gpc_dispatch_webhook($pdo, 'prospect.section_changed', [
        'id' => $id, 'name' => (string)$row['name'], 'from' => $previous, 'to' => $section,
    ]);
    if ($section === 'CLIENTS') {
        gpc_dispatch_webhook($pdo, 'prospect.converted', ['id' => $id, 'name' => (string)$row['name']]);
    } elseif ($section === 'DISCARDED') {
        gpc_dispatch_webhook($pdo, 'prospect.discarded', ['id' => $id, 'name' => (string)$row['name']]);
    }

    // Si va a CLIENTS, materializamos un registro en mod_gpc_clients
    if ($section === 'CLIENTS') {
        try {
            $exists = $pdo->prepare("SELECT id FROM mod_gpc_clients WHERE prospect_id = ? LIMIT 1");
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                $pdo->prepare("INSERT INTO mod_gpc_clients (prospect_id, name, company, email, phone, address, province, sector_id, created_by)
                               VALUES (?,?,?,?,?,?,?,?,?)")
                    ->execute([
                        $id, (string)$row['name'],
                        (string)($row['company_name'] ?? ''),
                        (string)($row['email'] ?? ''),
                        (string)($row['mobile_phone'] ?: ($row['landline_phone'] ?? '')),
                        (string)($row['address'] ?? ''),
                        (string)($row['province'] ?? ''),
                        (int)($row['sector_id'] ?? 0) ?: null,
                        (int)($_SESSION['user_id'] ?? 0) ?: null,
                    ]);
            }
            gpc_log_event($pdo, $id, 'converted', 'Convertido en cliente');
        } catch (Throwable $e) {}
    }

    return ['ok' => true, 'message' => 'Movimiento registrado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo mover: ' . $e->getMessage()];
}
