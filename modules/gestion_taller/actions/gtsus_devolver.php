<?php
/** Sustitución coche · operación «sus_devolver» (lógica en lib/sustitucion.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtsus_ficha.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/sustitucion.php';

$gtsusPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
return gtsus_devolver($gtsusPdo, $_POST, (int) ($GLOBALS['current_user_id'] ?? 0));
