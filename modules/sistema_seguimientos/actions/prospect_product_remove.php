<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$linkId = (int)gpc_post('id', 0);
if ($linkId <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $st = $pdo->prepare("SELECT prospect_id FROM mod_gpc_prospect_products WHERE id = ? LIMIT 1");
    $st->execute([$linkId]); $pid = (int)($st->fetchColumn() ?: 0);
    $pdo->prepare('DELETE FROM mod_gpc_prospect_products WHERE id = ?')->execute([$linkId]);
    if ($pid > 0) { gpc_log_event($pdo, $pid, 'product_removed', 'Producto retirado', ['link_id' => $linkId]); $_GET['mode'] = 'detail'; $_GET['id'] = $pid; }
    return ['ok' => true, 'message' => 'Producto retirado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error.']; }
