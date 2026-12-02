<?php
/** Sustitución coche · operación «sus_guardar» (lógica en lib/sustitucion.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtsus_ficha.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/sustitucion.php';

$gtsusPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
$r = gtsus_guardar($gtsusPdo, $_POST, (int) ($GLOBALS['current_user_id'] ?? 0));
if ($r['ok'] && !empty($_SERVER['HTTP_HX_REQUEST']) && !headers_sent()) {
    // La vista se repinta con el resultado; la barra de direcciones pasa a la ficha de la cesión.
    header('HX-Push-Url: admin.php?view=gtsus_ficha&id=' . (int) $r['id']);
}
return $r;
