<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $cur = $pdo->prepare("SELECT prospect_id FROM mod_gpc_ticket_links WHERE id = ? LIMIT 1");
    $cur->execute([$id]); $pid = (int)($cur->fetchColumn() ?: 0);
    $pdo->prepare("DELETE FROM mod_gpc_ticket_links WHERE id = ?")->execute([$id]);
    if ($pid > 0) gpc_log_event($pdo, $pid, 'ticket_removed', "Ticket eliminado", ['ticket_id' => $id]);
    return ['ok' => true, 'message' => 'Ticket eliminado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
