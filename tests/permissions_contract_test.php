<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$router = (string) file_get_contents($baseDir . '/router.php');
$registry = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');
$database = (string) file_get_contents($baseDir . '/db.php');
$httpGate = (string) file_get_contents($baseDir . '/actions/_http_gate.php');
$bulkPermissionAction = (string) file_get_contents($baseDir . '/actions/modulos/apply_permission_template.php');

$assert(str_contains($registry, 'function tienePermisoVista'), 'El gestor expone la comprobación de permisos de vista declarativa.');
$assert(str_contains($registry, "in_array('ver', \$permissions, true) ? ['ver'] : \$permissions"), 'Las vistas sin capacidad ver usan las capacidades declaradas.');
$assert(str_contains($registry, '!$this->tienePermisoVista($viewId, $groupId)'), 'La navegación reutiliza el contrato de permisos de vista.');
$assert(str_contains($router, ': $gestor_modulos->tienePermisoVista($view, $current_group_id);'), 'El router reutiliza el contrato de permisos de vista.');
$assert(str_contains($registry, "['id' => 'extracciones'"), 'Extracciones está registrada como vista core protegible.');
$assert(!str_contains($router, "'extracciones' => [\n        'slug' => 'crm_core'"), 'Extracciones no conserva una excepción directa sin permisos.');
$assert(!str_contains($router, 'skip_permission_check'), 'El router no conserva excepciones de permisos de vista.');
$assert(str_contains($router, "'extracciones.editar'"), 'Las mutaciones de extracciones requieren permiso de edición.');
$assert(str_contains($router, "define('CRM_ROUTER_CONTEXT', true);"), 'El router declara su contexto para acciones internas.');
$assert(str_contains($database, 'crm_guard_direct_action_request($pdo, __DIR__)'), 'La base de datos activa la puerta para acciones HTTP directas.');
$assert(str_contains($router, 'CRM_PUBLIC_ROUTE_CONTEXT'), 'Las rutas públicas declaran un contexto separado del guard de acciones.');
$gpcCommon = (string) file_get_contents($baseDir . '/modules/sistema_seguimientos/actions/_common.php');
$assert(str_contains($gpcCommon, "if (!defined('CRM_PUBLIC_ROUTE_CONTEXT'))"), 'El módulo de seguimientos no bloquea sus endpoints públicos con el guard de acciones.');
$helpers = (string) file_get_contents($baseDir . '/helpers.php');
$assert(str_contains($helpers, "if (!function_exists('s'))"), 'El helper global s() es idempotente al convivir con helpers de módulos.');
$assert(str_contains($helpers, "if (!function_exists('core_icon_attrs'))"), 'El helper global de iconos es idempotente al convivir con helpers de módulos.');
$assert(str_contains($helpers, "if (!function_exists('app_public_url'))"), 'El helper global de URLs públicas es idempotente al convivir con helpers de módulos.');
$assert(str_contains($httpGate, "'booking/public_book.php'"), 'La puerta conserva el endpoint público de reserva.');
$assert(str_contains($httpGate, "'channels/inbound.php'"), 'La puerta conserva el webhook firmado de canales.');
$assert(str_contains($httpGate, 'Esta acción debe ejecutarse mediante el router autorizado.'), 'La puerta deniega acciones directas no registradas.');
$assert(str_contains($registry, 'function previsualizarPlantillaPermisosMasivos'), 'El gestor expone una vista previa de permisos masivos.');
$assert(str_contains($registry, 'function aplicarPlantillaPermisosMasivos'), 'El gestor expone la aplicación transaccional de permisos masivos.');
$assert(str_contains($registry, 'El grupo Clientes no puede recibir plantillas de permisos.'), 'La copia masiva bloquea Clientes como grupo destino.');
$assert(str_contains($registry, 'El grupo Clientes no puede ser origen de una copia de permisos.'), 'La copia masiva bloquea Clientes como grupo origen.');
$assert(str_contains($router, "'apply_permission_template' => 'modulos.permisos'"), 'La aplicación masiva exige el permiso de administración de módulos.');
$assert(str_contains($bulkPermissionAction, 'audit_log_staff_action'), 'La aplicación masiva queda auditada.');
$dashboardView = (string) file_get_contents($baseDir . '/views/dashboard.php');
$adminShell = (string) file_get_contents($baseDir . '/admin.php');
$assert(str_contains($dashboardView, 'window.CRMInitializeDashboardGrid = initializeDashboardGrid'), 'El dashboard publica un montaje de cuadrícula reintentable.');
$assert(str_contains($adminShell, "view === 'dashboard' && typeof window.CRMInitializeDashboardGrid === 'function'"), 'El shell reintenta el montaje tras navegar al dashboard por HTMX.');
$assert(!str_contains($adminShell, "assets/vendor/gridstack/gridstack-all.js"), 'El shell no precarga GridStack en rutas que no lo necesitan.');
$assert(!str_contains($adminShell, "assets/js/core-dashboard-grid.js"), 'El shell no precarga el runtime de cuadrícula en toda navegación.');
$extractionsResource = (string) file_get_contents($baseDir . '/api/resources/ExtractionsResource.php');
$agentRegistry = (string) file_get_contents($baseDir . '/src/Agent/AgentManifestRegistry.php');
$assert(str_contains($router = (string) file_get_contents($baseDir . '/api/index.php'), "'/extractions/{id}/contact-attempts'"), 'La API publica el registro de contactos de extracciones.');
$assert(str_contains($extractionsResource, "'extractions:read'"), 'El recurso de extracciones protege su lectura por scope.');
$assert(str_contains($agentRegistry, "'read_extraction'"), 'El catálogo agentico anuncia lectura de extracciones.');

foreach (['customer_summary.php', 'prospect_summary.php', 'ticket_summary.php'] as $file) {
    $content = (string) file_get_contents($baseDir . '/actions/ai/' . $file);
    $assert(str_contains($content, "defined('CRM_ROUTER_CONTEXT')"), 'La acción IA ' . $file . ' no puede ejecutarse directamente.');
}

foreach ([
    'assign_resource.php', 'delete_group.php', 'delete_resource.php', 'delete_service.php',
    'save_group.php', 'save_profile.php', 'save_resource.php', 'save_schedule.php',
    'save_service.php', 'save_settings.php', 'update_appointment.php', 'move_appointment.php', 'delete_appointment.php',
] as $file) {
    $content = (string) file_get_contents($baseDir . '/actions/booking/' . $file);
    $assert(str_contains($content, "require_once __DIR__ . '/_guard.php';"), 'La acción privada de reservas ' . $file . ' exige su guarda.');
}

foreach (['public_book.php', 'public_get_slots.php'] as $file) {
    $content = (string) file_get_contents($baseDir . '/actions/booking/' . $file);
    $assert(!str_contains($content, "require_once __DIR__ . '/_guard.php';"), 'El endpoint público de reservas ' . $file . ' permanece disponible.');
}

foreach ([
    'grupos/create.php' => 'crm_core.grupos.crear',
    'grupos/update.php' => 'crm_core.grupos.editar',
    'grupos/delete.php' => 'crm_core.grupos.eliminar',
    'grupos/reset_permissions.php' => 'crm_core.modulos.permisos',
    'usuarios/create.php' => 'crm_core.usuarios.crear',
    'usuarios/update.php' => 'crm_core.usuarios.editar',
    'usuarios/invite.php' => 'crm_core.usuarios.crear',
] as $file => $permission) {
    $content = (string) file_get_contents($baseDir . '/actions/' . $file);
    $assert(str_contains($content, "core_action_require_permission(\$pdo, '" . $permission . "')"), 'La acción core ' . $file . ' exige ' . $permission . '.');
}

$usuariosDelete = (string) file_get_contents($baseDir . '/actions/usuarios/delete.php');
$assert(
    str_contains($usuariosDelete, "=== 'configuracion_usuarios'")
        && str_contains($usuariosDelete, "'crm_core.configuracion_usuarios.eliminar'")
        && str_contains($usuariosDelete, "'crm_core.usuarios.eliminar'"),
    'La eliminación de usuarios caracteriza los permisos de sus dos contextos autorizados.'
);
$assert(
    str_contains($usuariosDelete, 'core_action_require_permission($pdo, $permission);'),
    'La eliminación de usuarios aplica el guard común al permiso seleccionado en ambos contextos.'
);

foreach ([
    'assign_consumable.php',
    'assign_ink.php',
    'remove_ink.php',
    'reset_consumable.php',
    'save_consumable.php',
] as $file) {
    $content = (string) file_get_contents($baseDir . '/modules/imprenta_ops/actions/' . $file);
    $assert(str_contains($content, "require_once __DIR__ . '/_guard.php';"), 'La acción imprenta_ops:' . $file . ' exige el guard transversal.');
}

$mascotasManifest = json_decode((string) file_get_contents($baseDir . '/modules/mascotas/manifest.json'), true);
foreach (($mascotasManifest['public_endpoints'] ?? []) as $endpoint) {
    $assert(trim((string) ($endpoint['suggested_alias'] ?? '')) !== '', 'La ruta pública de mascotas declara suggested_alias.');
}

foreach (glob($baseDir . '/modules/*/manifest.json') ?: [] as $manifestPath) {
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    $moduleName = basename(dirname($manifestPath));
    $assert(is_array($manifest), 'El manifiesto de ' . $moduleName . ' es válido.');
    if (!is_array($manifest)) {
        continue;
    }
    foreach (($manifest['views'] ?? []) as $view) {
        $viewId = trim((string) ($view['id'] ?? ''));
        $permissions = $view['permissions'] ?? null;
        $assert($viewId !== '' && is_array($permissions) && $permissions !== [], 'La vista ' . $moduleName . ':' . $viewId . ' declara capacidades.');
    }
    foreach (($manifest['actions'] ?? []) as $action) {
        $actionId = trim((string) ($action['id'] ?? ''));
        $permission = trim((string) ($action['permission'] ?? ''));
        $assert($actionId === '' || $permission !== '', 'La acción ' . $moduleName . ':' . $actionId . ' declara permiso.');
    }
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
