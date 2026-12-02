<?php
/** Sustitución coche · operación «veh_sustitucion»: marcar o quitar un coche de sustitución (lógica en lib/sustitucion.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtv_ficha.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/sustitucion.php';

$gtsusPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
$r = gtsus_marcar_flota($gtsusPdo, (int) ($_POST['vehicle_id'] ?? 0), !empty($_POST['si']), (int) ($GLOBALS['current_user_id'] ?? 0));
return $r;
