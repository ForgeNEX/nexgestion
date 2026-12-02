<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

// La prueba usa únicamente los secretos persistidos; nunca recibe ni vuelve
// a guardar credenciales desde el formulario operativo.
return hos_ttlock_test_connection($pdo);
