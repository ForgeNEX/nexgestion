<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_campaigns.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('id', 0);
$cid = (int)gpc_post('campaign_id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
try {
    $pdo->prepare('DELETE FROM mod_gpc_campaign_steps WHERE id = ?')->execute([$id]);
    $_GET['mode'] = 'edit'; $_GET['id'] = $cid;
    return ['ok' => true, 'message' => 'Paso eliminado.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error.']; }
