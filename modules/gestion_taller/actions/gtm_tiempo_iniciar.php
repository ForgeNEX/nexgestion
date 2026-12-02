<?php
/** App móvil del taller · operación «tiempo_iniciar» (lógica y permiso fino en lib/movil.php). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtm_movil.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/movil.php';

$gtmPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;

return gtm_accion('tiempo_iniciar', $gtmPdo, $_POST, $_FILES, (int) ($GLOBALS['current_user_id'] ?? 0));
