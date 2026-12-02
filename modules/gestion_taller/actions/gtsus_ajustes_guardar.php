<?php
/** Sustitución coche · operación «sus_ajustes_guardar» (lógica en lib/sustitucion.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtsus_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/sustitucion.php';

$gtsusPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
return gtsus_ajustes_guardar($gtsusPdo, $_POST);
