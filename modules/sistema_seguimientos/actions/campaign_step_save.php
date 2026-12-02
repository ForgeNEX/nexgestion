<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_campaigns.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$cid = (int)gpc_post('campaign_id', 0);
$tplId = (int)gpc_post('template_id', 0);
if ($cid <= 0 || $tplId <= 0) return ['ok' => false, 'error' => 'Datos faltantes.'];
$order = max(1, (int)gpc_post('step_order', 1));
$delay = max(0, (int)gpc_post('delay_days', 0));
$cond  = trim((string)gpc_post('condition_json', ''));
if ($cond !== '' && json_decode($cond, true) === null) return ['ok' => false, 'error' => 'Condición: JSON inválido.'];
try {
    $pdo->prepare('INSERT INTO mod_gpc_campaign_steps (campaign_id, step_order, delay_days, template_id, condition_json) VALUES (?,?,?,?,?)')
        ->execute([$cid, $order, $delay, $tplId, $cond ?: null]);
    $_GET['mode'] = 'edit'; $_GET['id'] = $cid;
    return ['ok' => true, 'message' => 'Paso añadido.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'No se pudo crear: ' . $e->getMessage()]; }
