<?php

$root = dirname(__DIR__);
$shell = (string) file_get_contents($root . '/admin.php');
$breadcrumb = (string) file_get_contents($root . '/views/partials/core_workspace_context_nav.php');
$breadcrumbRuntime = (string) file_get_contents($root . '/assets/js/core-workspace-breadcrumb.js');
$modules = (string) file_get_contents($root . '/src/Modulos/GestorModulos.php');
$clientDetailView = (string) @file_get_contents($root . '/views/cliente_ficha.php');
$prospectDetailView = (string) @file_get_contents($root . '/views/prospecto_ficha.php');
$clientDetail = (string) @file_get_contents($root . '/views/partials/clientes/detalle.php');
$prospectView = (string) @file_get_contents($root . '/views/prospectos.php');
$ticketView = (string) @file_get_contents($root . '/views/tickets_view.php');
$compactCss = (string) file_get_contents($root . '/assets/css/crm-compact-base.css');
$sidebarRail = (string) file_get_contents($root . '/views/partials/sidebar_clickup_rail.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(
    str_contains($breadcrumb, 'id="workspace-breadcrumb"')
        && str_contains($breadcrumb, '<ol id="workspace-breadcrumb"')
        && str_contains($breadcrumb, 'aria-label="Migas de pan"')
        && str_contains($breadcrumb, 'aria-current="page"'),
    'La topbar debe renderizar ubicación jerárquica como navegación, no como encabezado.'
);
$assert(
    str_contains($breadcrumb, 'data-pineui-component="breadcrumb"')
        && !str_contains($breadcrumb, 'aria-haspopup="menu"')
        && !str_contains($breadcrumb, 'workspace-breadcrumb__menu'),
    'La topbar compone el patrón semántico de PineUI sin reconvertirlo en un desplegable.'
);
$assert(
    str_contains($breadcrumb, 'workspace_breadcrumb_is_crm_dashboard')
        && str_contains($breadcrumb, 'workspace-context-nav--placeholder')
        && str_contains($breadcrumbRuntime, "view === 'dashboard' && rootView === 'dashboard'"),
    'Sólo el Panel raíz del CRM omite la miga; las raíces de módulos conservan contexto.'
);
$assert(
    str_contains($breadcrumb, 'data-core-icon="home"')
        && !str_contains($breadcrumb, 'data-workspace-breadcrumb-view-icon')
        && !str_contains($breadcrumb, 'data-workspace-breadcrumb-ancestor-icon')
        && str_contains($breadcrumbRuntime, 'home_view')
        && !str_contains($breadcrumbRuntime, 'view_icon')
        && str_contains($compactCss, '.workspace-context-nav--placeholder'),
    'La miga conserva sólo la casa global y el Panel reserva la geometría de la topbar sin mostrarse.'
);
$assert(
    str_contains($sidebarRail, "\$railBrandName = 'NEXGestión';")
        && substr_count($shell, '>NEXGestión</span>') >= 3,
    'Las variantes de sidebar presentan la marca de producto NEXGestión, no la etiqueta operativa del tenant.'
);
$assert(
    !str_contains($breadcrumb, 'workspace-context-nav__brand')
        && !str_contains($breadcrumb, '>CRM</span>')
        && !str_contains($breadcrumb, '>Módulos</span>')
        && !str_contains($breadcrumb, '>Acciones</span>'),
    'La topbar no debe conservar marca ni los tres menús globales duplicados.'
);
$assert(
    !preg_match('/<h[1-6][^>]*workspace-breadcrumb/i', $breadcrumb)
        && !str_contains($breadcrumb, 'id="current-view-title"'),
    'La miga no debe competir semánticamente con el h1 de CoreHero.'
);
$assert(
    str_contains($compactCss, '.workspace-breadcrumb__current')
        && str_contains($compactCss, 'text-overflow: ellipsis'),
    'La miga debe truncar la vista actual sin aumentar la altura de la topbar.'
);
$assert(
    str_contains($modules, 'public function obtenerContextosNavegacionVistas(')
        && str_contains($modules, "'home_view' => 'dashboard'")
        && !str_contains($modules, "'view_icon' =>")
        && str_contains($modules, "'parent_view' =>")
        && str_contains($modules, "'root_view' =>"),
    'GestorModulos debe proyectar jerarquía y retorno global sin duplicar iconos.'
);
$assert(
    str_contains($modules, "'id' => 'cliente_ficha'")
        && str_contains($modules, "'parent_view' => 'clientes'")
        && str_contains($modules, "'id' => 'prospecto_ficha'")
        && str_contains($modules, "'parent_view' => 'prospectos'")
        && str_contains($modules, "'id' => 'tickets_view'")
        && str_contains($modules, "'parent_view' => 'tickets'")
        && str_contains($clientDetailView, "'/clientes.php'")
        && str_contains($prospectDetailView, "'/prospectos.php'"),
    'Las fichas deben ser vistas internas independientes, hijas de sus listados y reutilizar su lógica existente.'
);
$assert(
    str_contains($ticketView, 'data-workspace-breadcrumb-label')
        && str_contains($clientDetail, 'data-workspace-breadcrumb-label')
        && str_contains($prospectView, 'data-workspace-breadcrumb-label'),
    'Las fichas core declaran la etiqueta visible de la entidad para la última miga.'
);

echo "topbar_view_title_contract_test: OK\n";
