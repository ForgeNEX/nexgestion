<?php
/**
 * GOOGLE BUSINESS · alerta_leida — marca una alerta del radar como leída.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$alerta = gb_fetch('gb_alertas', $id);
if (!$alerta) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La alerta no existe.']);
}
if ((int)$alerta['leida'] === 1) {
    return gb_action_respond(['ok' => true, 'msg' => 'La alerta ya estaba marcada como leída.']);
}

$pdo->prepare('UPDATE gb_alertas SET leida = 1 WHERE id = ?')->execute([$id]);
return gb_action_respond(['ok' => true, 'msg' => 'Alerta marcada como leída.']);
