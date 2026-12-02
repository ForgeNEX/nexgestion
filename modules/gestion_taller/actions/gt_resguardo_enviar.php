<?php
/** Resguardo de entrada · «Enviar por correo» con el PDF adjunto. Lógica en lib/resguardo.php. */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_recepcion.crear', 'gtot_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/resguardo.php';

$gtresPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
$r = gtres_enviar($gtresPdo, (int) ($_POST['work_order_id'] ?? 0), (string) ($_POST['email'] ?? ''), (int) ($GLOBALS['current_user_id'] ?? 0));
$r['origen'] = 'resguardo';
return $r;
