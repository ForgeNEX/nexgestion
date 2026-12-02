<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id     = (int)gpc_post('id', 0);
$status = (string)gpc_post('status', 'open');
if ($id <= 0 || !in_array($status, ['open','in_progress','closed'], true)) return ['ok' => false, 'error' => 'Estado inválido.'];
try {
    $cur = $pdo->prepare("SELECT prospect_id, title FROM mod_gpc_ticket_links WHERE id = ? LIMIT 1");
    $cur->execute([$id]); $row = $cur->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Ticket no encontrado.'];
    $pdo->prepare("UPDATE mod_gpc_ticket_links SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$status, $id]);
    gpc_log_event($pdo, (int)$row['prospect_id'], 'ticket_status_changed', "Ticket «{$row['title']}» → $status", ['ticket_id' => $id, 'status' => $status]);
    return ['ok' => true, 'message' => 'Estado actualizado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
