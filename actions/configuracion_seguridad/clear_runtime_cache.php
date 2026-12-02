<?php
/**
 * Purga manual y auditada del runtime del tenant desde Configuración > Seguridad.
 */

declare(strict_types=1);

use App\Cache\RuntimeCacheMaintenanceService;
use App\Modulos\GestorModulos;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido para limpiar la caché.'];
}

if (!app_verify_same_origin_request() || !app_csrf_validate((string) ($_POST['_csrf'] ?? ''))) {
    return ['ok' => false, 'error' => 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.'];
}

if ((string) ($_POST['confirm_runtime_cache_clear'] ?? '') !== '1') {
    return ['ok' => false, 'error' => 'Confirma la limpieza de caché antes de continuar.'];
}

$cacheActor = isset($current_user) && is_array($current_user)
    ? $current_user
    : auth_get_current_user($pdo);
$cacheGroupId = isset($cacheActor['group_id']) ? (int) $cacheActor['group_id'] : null;
$cacheGroupName = strtolower(trim((string) ($cacheActor['group_name'] ?? '')));
$cacheIsAdmin = in_array($cacheGroupName, ['administrador', 'admin', 'administrator'], true);
if (!$cacheIsAdmin) {
    return ['ok' => false, 'error' => 'Solo administradores pueden limpiar la caché del runtime.'];
}

$cacheManager = isset($gestor_modulos) && $gestor_modulos instanceof GestorModulos
    ? $gestor_modulos
    : new GestorModulos($pdo, dirname(__DIR__, 2));
if (!$cacheManager->tienePermiso('crm_core', 'configuracion_seguridad.ver', $cacheGroupId)) {
    return ['ok' => false, 'error' => 'No tienes permiso para administrar seguridad.'];
}

try {
    $result = RuntimeCacheMaintenanceService::clear();
    $actorId = max(0, (int) ($cacheActor['id'] ?? 0));
    if ($actorId > 0) {
        audit_log_staff_action($pdo, $actorId, $cacheGroupId, 'configuracion_seguridad', 'clear_runtime_cache', [
            'application_cache' => $result['application'],
            'schema_cache' => $result['schema'],
            'apcu' => $result['apcu'],
            'opcache' => $result['opcache'],
        ]);
    }
    app_log()->notice('Purga manual de caché de runtime completada.', [
        'actor_user_id' => $actorId,
        'group_id' => $cacheGroupId,
        'application_cache' => $result['application'],
        'schema_cache' => $result['schema'],
        'apcu' => $result['apcu'],
        'opcache' => $result['opcache'],
    ]);

    return [
        'ok' => true,
        'message' => 'Caché de runtime limpiada. Recarga cualquier pestaña que estuviera abierta; las sesiones API y portal deberán autenticarse de nuevo.',
    ];
} catch (Throwable $exception) {
    app_log()->error('Falló la purga manual de caché de runtime.', [
        'actor_user_id' => (int) ($cacheActor['id'] ?? 0),
        'error' => $exception->getMessage(),
    ]);
    return ['ok' => false, 'error' => 'No se pudo limpiar la caché de runtime. Revisa el log del CRM para detalle.'];
}
