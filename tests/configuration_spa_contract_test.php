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

$admin = (string) file_get_contents($baseDir . '/admin.php');
$configShell = (string) file_get_contents($baseDir . '/views/configuracion.php');
$configSpa = (string) file_get_contents($baseDir . '/assets/js/core-config-spa.js');
$modules = (string) file_get_contents($baseDir . '/views/modulos.php');
$router = (string) file_get_contents($baseDir . '/router.php');
$registry = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');
$themes = (string) file_get_contents($baseDir . '/views/configuracion_temas.php');
$themeStudio = (string) file_get_contents($baseDir . '/views/partials/theme_studio.php');
$themeCatalog = (string) file_get_contents($baseDir . '/views/partials/theme_catalog.php');
$configUi = (string) file_get_contents($baseDir . '/views/partials/config_ui.php');
$agents = (string) file_get_contents($baseDir . '/views/configuracion_agentes.php');
$triggers = (string) file_get_contents($baseDir . '/views/configuracion_triggers.php');
$portalClients = (string) file_get_contents($baseDir . '/views/configuracion_portal_clientes.php');
$dashboard = (string) file_get_contents($baseDir . '/views/dashboard.php');
$groups = (string) file_get_contents($baseDir . '/views/grupos.php');
$groupPermissions = (string) file_get_contents($baseDir . '/views/partials/grupo_permisos.php');
$groupPermissionEditor = (string) file_get_contents($baseDir . '/views/partials/grupo_permiso_editor.php');
$permissionLanguage = (string) file_get_contents($baseDir . '/views/partials/permission_language.php');
$themeRuntimeV2 = (string) file_get_contents($baseDir . '/assets/css/theme-runtime-v2.css');
$compactCss = (string) file_get_contents($baseDir . '/assets/css/crm-compact-base.css');

$assert(str_contains($admin, 'assets/js/core-config-spa.js'), 'El shell staff carga la primitive SPA de Configuración.');
$assert(str_contains($configShell, 'data-config-spa="1"'), 'El shell de Configuración declara la frontera SPA.');
$assert(str_contains($configShell, 'data-config-spa-target="1"'), 'El contenedor de sección declara el target SPA canónico.');
$assert(str_contains($configSpa, 'window.CoreConfigSpa'), 'La primitive publica una interfaz global reutilizable.');
$assert(str_contains($configSpa, "targetSelector = '#config-seccion'"), 'La primitive usa #config-seccion como destino único.');
$assert(str_contains($configSpa, 'replaceUrl: pushUrl') && !str_contains($configSpa, 'config.pushUrl'), 'Las recargas de Configuración reemplazan la URL canónica mediante el contrato global y no duplican historial.');
$assert(str_contains($admin, 'createProgrammaticHtmxSource') && str_contains($admin, "source.setAttribute('hx-push-url', historyUrl)") && str_contains($admin, "source.setAttribute('hx-replace-url', replacementUrl)"), 'El runtime global traduce navegación y recarga programáticas a atributos nativos de historial HTMX.');
$assert(str_contains($admin, 'hx-history-elt') && str_contains($admin, "localStorage.removeItem('htmx-history-cache')") && str_contains($admin, 'historyCacheSize = 10'), 'El historial SPA conserva sólo el workspace durante la vida del documento y descarta snapshots de cargas anteriores.');
$assert(str_contains($admin, 'return window.crmOpenView(url, {'), 'Los accesos rápidos y el launchpad reutilizan el contrato global de navegación SPA.');
$assert(str_contains($admin, "path.indexOf('view=configuracion') !== -1"), 'El runtime no programa refrescos globales adicionales para Configuración.');
$assert(substr_count($modules, 'data-config-spa-action="1"') >= 2, 'Las mutaciones de acceso y permisos declaran el contrato SPA.');
$assert(str_contains($modules, 'hx-sync="#config-seccion:replace"'), 'Las mutaciones de permisos evitan respuestas concurrentes obsoletas.');
$assert(str_contains($modules, '$modulos_fast_permission_toggle') && str_contains($modules, 'data-permission-toggle-fast="1"'), 'Los toggles de permisos usan respuesta ligera sin repintar la matriz completa.');
$assert(str_contains($modules, 'permission-toggle-fast-feedback'), 'Los toggles de permisos solo bloquean el botón pulsado y revierten si falla la petición.');
$assert(str_contains($router, '$isFastPermissionToggle') && str_contains($router, "http_response_code(422)"), 'El router responde los toggles rápidos sin renderizar de nuevo toda Configuración.');
$assert(str_contains($configSpa, 'detail.shouldSwap = false') && str_contains($configSpa, 'action=toggle_permission'), 'La primitive evita anidar una respuesta legacy de permisos dentro de Configuración.');
foreach (['toggle_access', 'toggle_permission', 'apply_permission_template'] as $permissionAction) {
    $assert(str_contains($modules, 'action=' . $permissionAction), 'La acción ' . $permissionAction . ' está presente en el montaje de permisos.');
}
$assert(str_contains($themes, 'window.CoreConfigSpa.reload'), 'Aplicar un tema recarga solo la sección SPA de Configuración.');
$assert(str_contains($themes, 'studio_slug'), 'Aplicar un tema conserva el contexto del Theme Studio.');
$assert(!str_contains($themes, 'pushUrl: adminUrl') && !str_contains($themeStudio, "window.htmx.ajax('GET'") && !str_contains($themeCatalog, "window.htmx.ajax('GET'"), 'Theme Studio y Catálogo no eluden el contrato común con opciones inertes de htmx.ajax.');
$assert(substr_count($themeStudio, 'data-core-select-engine="native"') === 2, 'Theme Studio mantiene nativos sus selectores de base y preset.');
$assert(str_contains($themeStudio, 'hx-get="router.php"') && str_contains($themeStudio, 'action=studio_draft_save'), 'Theme Studio conserva sus contratos GET y guardado mientras usa selectores nativos.');
$assert(str_contains($themeStudio, 'PRIMITIVES CORE') && str_contains($themeStudio, 'select_menu_background') && str_contains($themeStudio, 'slideover_backdrop'), 'Theme Studio expone una edición curada de primitives Core sin abrir un editor paralelo.');
$assert(str_contains($agents, 'data-core-select-engine="native"') && str_contains($agents, 'name="preview_api_key_id"'), 'El selector GET de preview de agentes usa motor nativo y conserva su parámetro.');
$assert(substr_count($triggers, 'data-core-select-engine="native"') === 2 && str_contains($triggers, 'name="run_status"') && str_contains($triggers, 'id="trigger-runs-per-page"'), 'El historial de automatizaciones mantiene nativos sus filtros y paginación.');
$assert(str_contains($configUi, 'bool $compact = false') && substr_count($triggers, "'text-primary', true") === 4 && str_contains($triggers, 'data-automation-kpis="compact"'), 'Automatizaciones adopta la variante KPI compacta sin alterar las tarjetas de Configuración por defecto.');
$assert(!str_contains($triggers, 'Centro de automatización') && !str_contains($triggers, 'Volver al centro') && str_contains($triggers, 'aria-label="Secciones de automatización"'), 'Automatizaciones elimina la cabecera y el retorno redundantes sin perder su navegación principal.');
$assert(!str_contains($themes, "window.crmReloadMainContent('router.php?view=configuracion_temas'"), 'Theme Studio no reemplaza el shell completo al aplicar un tema.');
$assert(str_contains($portalClients, 'Paneles visibles') && !str_contains($portalClients, '>Portal de clientes</p>'), 'Portal de clientes no repite el nombre del área dentro del panel principal.');
$assert(str_contains($admin, 'router.php?view=configuracion&section=configuracion_triggers'), 'La entrada de Automatizaciones usa el shell SPA de Configuración.');
$assert(str_contains($dashboard, 'router.php?view=configuracion&section=configuracion_api'), 'La entrada de salud API desde Dashboard usa el shell SPA de Configuración.');
$assert(str_contains($groups, 'data-group-action="view"') && str_contains($groups, 'mode=permissions'), 'La ficha de grupos ofrece una entrada contextual de permisos por grupo.');
$assert(str_contains($groupPermissions, 'obtenerMatrizPermisos') && str_contains($groupPermissions, 'obtenerMatrizAccesos'), 'La vista contextual reutiliza las matrices universales de permisos y acceso.');
$assert(str_contains($groupPermissions, 'permission_module') && str_contains($groupPermissions, 'permission_domain'), 'La vista contextual permite filtrar por módulo y dominio de acciones.');
$assert(str_contains($groupPermissions, 'permission_domain') && str_contains($groupPermissions, "'modal' => 'permission_editor'") && str_contains($groupPermissions, 'hx-target="#group-permission-modal-container"'), 'La vista contextual abre un editor modal agrupado por área.');
$assert(str_contains($groupPermissions, 'group_permissions_can_edit') && str_contains($groupPermissions, 'Solo lectura'), 'La vista contextual respeta el modo de lectura cuando el operador no puede modificar permisos.');
$assert(str_contains($permissionLanguage, "'ver' => 'Puede ver'") && str_contains($permissionLanguage, "'editar' => 'Puede editar'"), 'La vista contextual traduce acciones técnicas a capacidades comprensibles.');
$assert(str_contains($permissionLanguage, "'ver_keys' => 'Puede ver las claves API'") && str_contains($permissionLanguage, "'abrir_laboratorio' => 'Puede abrir el laboratorio'"), 'La vista contextual traduce también las acciones específicas de Configuración.');
$assert(str_contains($groupPermissionEditor, 'permission_editor_domain_label') && str_contains($groupPermissionEditor, "'action_label'"), 'El editor agrupado muestra nombres funcionales y oculta las claves técnicas.');
$assert(str_contains($modules, 'permissionFriendlyLabel') && str_contains($modules, 'permissionDomainLabel'), 'La matriz comparativa muestra la capacidad funcional junto a su clave técnica.');
$assert(str_contains($modules, 'translate="no"') && str_contains($modules, 'crm_permission_action_label'), 'Las claves técnicas de la matriz quedan identificadas y separadas del texto operativo.');
$assert(str_contains($groupPermissions, 'group_permissions_show_domain_overview') && str_contains($groupPermissions, 'data-group-permission-domain-card'), 'La ficha de grupo evita listar todo el Núcleo CRM y empieza por un resumen de áreas.');
$assert(str_contains($groupPermissions, 'Selecciona una tarjeta') && str_contains($groupPermissions, 'Editar permisos →'), 'El Núcleo CRM ofrece entrada progresiva por área antes de abrir el editor agrupado.');
$assert(str_contains($router, "'group_id' => \$createdGroupId") && str_contains($router, "'permission_module' => 'crm_core'"), 'La creación de un grupo abre su gestión de permisos dentro del shell SPA.');
$assert(str_contains($themeRuntimeV2, 'button[class~="bg-tertiary"]') && !str_contains($themeRuntimeV2, 'button[class*="bg-tertiary"]'), 'Theme V2 no confunde clases hover de tarjetas con botones primarios.');
$assert(str_contains($themeRuntimeV2, 'data-group-permission-domain-card'), 'Theme V2 define una superficie propia para las tarjetas de permisos.');
$assert(str_contains($groups, 'Plantilla protegida') && str_contains($groups, 'reset_permissions'), 'La vista de grupos distingue la plantilla Administrador y ofrece restablecimiento.');
$assert(substr_count($admin, 'id="group-permission-modal-container"') === 1 && !str_contains($groups, '<div id="group-permission-modal-container"') && str_contains($groups, 'hx-push-url'), 'La vista de permisos del grupo usa navegación normal y conserva el mount editor global.');
$assert(str_contains($groupPermissionEditor, 'Aplicar') && str_contains($groupPermissionEditor, 'Restablecer') && str_contains($groupPermissionEditor, 'permission_values') && str_contains($groupPermissionEditor, 'data-group-permission-editor-close'), 'El editor modal agrupado ofrece aplicar, restablecer, capacidades múltiples y cierre superior.');
$assert(str_contains($groupPermissionEditor, 'class="group-permission-editor-backdrop"') && str_contains($groupPermissionEditor, 'section class="group-permission-editor-panel" role="dialog"'), 'El editor separa el backdrop del panel modal para evitar conflictos con Theme V2.');
$assert(str_contains($groupPermissionEditor, 'class="group-permission-editor-body p-5"'), 'El editor reserva un cuerpo desplazable independiente de la cabecera.');
$assert(str_contains($compactCss, 'width: min(42rem, 100%)') && str_contains($compactCss, '.group-permission-editor-modal-root') && str_contains($compactCss, '.group-permission-editor-backdrop') && str_contains($compactCss, '.group-permission-editor-body'), 'El editor agrupado conserva una superficie flotante contenida y aislada.');
$assert(str_contains($router, "header('HX-Retarget: #group-permission-modal-container')") && str_contains($router, "\$_GET['modal'] ?? ''") && str_contains($router, 'permission_editor'), 'El router monta únicamente el editor modal de un área.');
$assert(str_contains($router, 'apply_permission_bundle') && str_contains($router, 'reset_permission_bundle') && str_contains($registry, 'restablecerPermisosGrupoPorDominio'), 'El editor puede aplicar y restaurar el área desde la instantánea inicial.');
$assert(str_contains($router, 'groupPermissionsUpdated') && str_contains($groupPermissions, 'data-group-permissions-refresh-url') && str_contains($groupPermissions, 'htmx.ajax'), 'Aplicar permisos actualiza el resumen del grupo sin recarga completa.');

$configViews = glob($baseDir . '/views/configuracion_*.php') ?: [];
foreach ($configViews as $viewPath) {
    $view = (string) file_get_contents($viewPath);
    $name = basename($viewPath);
    if ($name === 'configuracion_temas.php') {
        $assert(!str_contains($view, 'window.location.reload()'), $name . ' no fuerza reload del navegador.');
    }
    if (str_contains($view, 'hx-post=') || str_contains($view, 'hx-get=')) {
        $assert(str_contains($view, '#config-seccion') || str_contains($view, '$customFieldsHxTarget') || str_contains($view, '$triggersTarget'), $name . ' conserva un target HTMX de Configuración.');
    }
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
