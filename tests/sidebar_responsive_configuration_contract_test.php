<?php

declare(strict_types=1);

$base = dirname(__DIR__);
$admin = (string) file_get_contents($base . '/admin.php');
$router = (string) file_get_contents($base . '/router.php');
$profile = (string) file_get_contents($base . '/views/perfil.php');
$profileUpdate = (string) file_get_contents($base . '/actions/perfil/update.php');
$mobile = (string) file_get_contents($base . '/views/sidebar_menu.php');
$config = (string) file_get_contents($base . '/views/configuracion_sidebar.php');
$modules = (string) file_get_contents($base . '/src/Modulos/GestorModulos.php');
$shellCss = (string) file_get_contents($base . '/assets/css/crm-compact-base.css');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures++;
        echo "[FAIL] {$message}\n";
        return;
    }
    echo "[PASS] {$message}\n";
};

$assert(str_contains($admin, 'hidden h-full min-h-0 shrink-0 overflow-visible lg:flex'), 'ClickUp se limita al shell de escritorio.');
$assert(str_contains($admin, 'x-data="{ sidebarCollapsed: false }"'), 'El drawer móvil de la rama ClickUp no hereda la compactación personal de escritorio.');
// CRMUI-061: en la rama legacy el drawer móvil y el carril de escritorio son el
// MISMO <aside>, así que la compactación no puede neutralizarse con un x-data
// que sólo envuelve a uno de los dos. La frontera es el breakpoint: la regla
// base del colapso se anula entera por debajo de 1024 px.
$assert(
    str_contains($shellCss, '.nxg-rail[data-sidebar-rail="collapsed"]')
        && preg_match('/@media \(max-width: 1023\.98px\)\s*\{[^@]*\.nxg-rail\[data-sidebar-rail="collapsed"\]/s', $shellCss) === 1,
    'El colapso del carril legacy se anula por debajo de 1024 px: el cajón móvil nunca se compacta.'
);
$assert(
    !preg_match('/x-show="!sidebarCollapsed"/', $mobile)
        && !str_contains($mobile, "sidebarCollapsed ? 'justify-center'"),
    'El menú legacy no esconde etiquetas con Alpine: si lo hiciera, el cajón móvil las perdería con el mismo ajuste.'
);
$assert(
    str_contains($mobile, "window.innerWidth >= 1024 && sidebarCollapsed"),
    'Un nodo organizador sólo toca la preferencia de escritorio por encima de 1024 px.'
);
$assert(str_contains($admin, '<div class="lg:hidden">') && str_contains($admin, "include __DIR__ . '/views/sidebar_menu.php'"), 'El drawer móvil conserva el menú legacy.');
$assert(str_contains($admin, "include __DIR__ . '/views/sidebar_admin_menu.php'"), 'El drawer móvil usa navegación exclusiva de administración en Configuración.');
$assert(str_contains($router, "include __DIR__ . '/views/sidebar_admin_menu.php'"), 'El fragmento responsive conserva el contexto de administración.');
$assert(!str_contains($profile, 'sidebar_style') && !str_contains($profileUpdate, 'sidebar_style'), 'El perfil ya no permite cambiar el estilo lateral.');
$assert(str_contains($mobile, 'obtenerNavegacionMovil($current_group_id)'), 'El menú legacy consume exclusivamente los defaults móviles.');
$assert(str_contains($modules, 'function obtenerNavegacionMovil') && str_contains($modules, 'bool $includeMobileOverrides = false'), 'La navegación móvil separa sus overrides de ClickUp.');
// La pestaña "Vista PC" se retiró con el resto de la personalización del
// sidebar: el rail lo determinan el catálogo de módulos instalados y los
// permisos del grupo, así que un administrador ya no tiene un orden por
// defecto de áreas que fijar ni una preferencia por usuario que propagar.
$assert(
    !str_contains($config, '>Vista PC</a>')
        && !str_contains($config, 'sidebar_mode=desktop')
        && !str_contains($config, 'save_sidebar_desktop_defaults')
        && !str_contains($config, 'data-desktop-pin-row="1"')
        && !str_contains($config, 'ClickupSidebarPins'),
    'Administración ya no expone la pestaña Vista PC ni su acción de aplicar a todos.'
);
// El editor de CATÁLOGO -orden, jerarquía e iconos de las vistas instaladas-
// es justo lo que pasa a mandar en solitario sobre el sidebar: sobrevive
// intacto, con su propia acción y su propio arrastre.
$assert(
    str_contains($config, 'Vista móvil')
        && str_contains($config, 'Estructura de menús')
        && str_contains($config, 'save_sidebar_menu')
        && str_contains($config, 'data-sidebar-row="1"'),
    'La vista móvil y el editor de estructura de menús se conservan: son la única forma de ordenar el sidebar.'
);

// CRMUI-061: ocultar una entrada es organización de menú, no un permiso. El
// editor la persiste con el resto de la configuración y el partial la respeta,
// pero ni la ruta ni el permiso cambian.
$assert(
    str_contains($config, '[visible]')
        && str_contains($config, 'En el menú')
        && str_contains($modules, "'hidden' => !empty(\$row['hidden'])")
        && str_contains($modules, "\$isHidden = ((int) (\$row['visible'] ?? 1)) === 0;"),
    'La visibilidad por entrada viaja por el mismo guardado que orden, jerarquía e icono, y su ausencia significa visible.'
);
$assert(
    str_contains($mobile, "return empty(\$entry['hidden']);")
        && !str_contains($mobile, "tienePermisoVista(\$entry"),
    'El menú legacy respeta la entrada oculta filtrándola al pintar, sin convertirla en un permiso.'
);

// ---------------------------------------------------------------------------
// Lote "panel del CRM base" (2026-09). Reparto explícito de lo que gobierna
// configuracion_sidebar, después de que su propio texto prometiera durante
// CRMUI-061 un efecto en escritorio que el código nunca tuvo.
// ---------------------------------------------------------------------------
$shell = (string) file_get_contents($base . '/views/sidebar_clickup.php');
$adminSettingsNavigation = (string) file_get_contents($base . '/views/partials/admin_settings_navigation.php');

// 1. Orden, título, URL, jerarquía e icono siguen siendo del cajón: el shell
//    de escritorio no pide los overrides completos.
$assert(
    str_contains($shell, 'obtenerNavegacionModular($current_group_id);')
        && !str_contains($shell, 'obtenerNavegacionModular($current_group_id, true)')
        && !str_contains($shell, '$gestor_modulos->obtenerNavegacionMovil('),
    'El shell de escritorio sigue sin heredar la reordenación ni el reparentado del cajón móvil.'
);

// 2. La visibilidad SÍ cruza, por una vía propia y estrecha, y se aplica al
//    pintar -no como permiso-.
$assert(
    str_contains($modules, 'public function obtenerVistasOcultasSidebar(): array')
        && str_contains($shell, '$sidebar_hidden_views = $gestor_modulos->obtenerVistasOcultasSidebar();')
        && str_contains($shell, '!isset($sidebar_hidden_views[$entryViewId])'),
    'Ocultar una entrada llega también al rail y al panel de escritorio, filtrando al pintar.'
);
$assert(
    str_contains($modules, 'AdminSettingsCatalog::entries()')
        && str_contains($modules, "'is_settings_entry' => true")
        && str_contains($adminSettingsNavigation, '$admin_settings_hidden_views = $gestor_modulos->obtenerVistasOcultasSidebar();')
        && str_contains($adminSettingsNavigation, 'isset($admin_settings_hidden_views[$entryView])'),
    'Las secciones de Configuración se pueden ocultar desde el editor y aplican la misma visibilidad.'
);

// 3. Las entradas del CRM base no se reparentan ni cambian de URL. El editor
//    no pinta esos dos controles y el guardado lo vuelve a imponer: la
//    segunda mitad es la que cuenta, porque un POST fabricado a mano no pasa
//    por el formulario.
$assert(
    str_contains($config, '$sidebar_is_base_crm = !empty($sidebar_item[\'is_core\']) && !$sidebar_is_custom;')
        && str_contains($config, 'data-sidebar-locked-parent="1"')
        && str_contains($config, 'data-sidebar-locked-url="1"'),
    'El editor no ofrece Padre ni URL para una entrada del CRM base.'
);
$assert(
    str_contains($modules, '$isBaseCrmView = isset($baseCrmViews[$viewId]);')
        && str_contains($modules, "if (!empty(\$entry['is_core']) && empty(\$entry['is_custom'])) {")
        && str_contains($modules, "if (\$isBaseCrmView) {\n                \$parentView = '';\n                \$url = '';\n            }"),
    'El guardado neutraliza padre y URL de una entrada del CRM base aunque el POST los traiga.'
);

// 4. Y lo que sí puede hacer un administrador con esas entradas sigue vivo.
$assert(
    str_contains($config, 'name="items[<?php echo s($sidebar_view); ?>][title]"')
        && str_contains($config, 'name="items[<?php echo s($sidebar_view); ?>][order]"')
        && str_contains($config, 'name="items[<?php echo s($sidebar_view); ?>][icon]"')
        && str_contains($config, 'name="items[<?php echo s($sidebar_view); ?>][visible]"'),
    'Título, orden, icono y visibilidad se conservan para todas las entradas.'
);

// 5. El texto de la pantalla ya no promete un efecto de escritorio que no
//    existe. Este guarda es el que impidió que el desfase volviera.
$assert(
    !str_contains($config, 'también en el carril de escritorio. La pestaña')
        && !str_contains($config, 'visibilidad del menú lateral —móvil y escritorio—'),
    'La pantalla ya no promete que orden y jerarquía gobiernen el escritorio.'
);

echo "\nFailures: {$failures}\n";
exit($failures > 0 ? 1 : 0);
