<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_campaigns.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $pdo->prepare('DELETE FROM mod_gpc_campaign_steps WHERE campaign_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_campaign_runs  WHERE campaign_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM mod_gpc_campaigns      WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Campaña eliminada.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error.']; }
