<?php
declare(strict_types=1);

/**
 * Las acciones de lectura se invocan desde el shell staff y pueden pasar por
 * un proxy que no preserve el host público. El token CSRF ligado a la sesión
 * es la prueba de origen estable para estas mutaciones.
 */
function notification_require_csrf_request(): bool
{
    $token = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? '')));
    return $token !== '' && app_csrf_validate($token);
}
