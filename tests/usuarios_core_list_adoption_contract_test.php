<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/usuarios.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    preg_match("/new ListDefinition\\(\\s*'usuarios'/", $view) === 1
        && str_contains($view, "new ListSurface('usuarios', 'users_grid_view_v2', contractVersion: 'v2')")
        && str_contains($view, "include __DIR__ . '/partials/core_list_complete.php';"),
    'Usuarios declara y compone una superficie CoreList v2 completa.'
);
$assert(
    preg_match("/ListSearch::server\\(\\s*'search'/", $view) === 1
        && str_contains($view, "'created_desc' => 'Recientes'")
        && str_contains($view, "'name_asc' => 'Nombre A-Z'")
        && str_contains($view, "'status_asc' => 'Estado'")
        && str_contains($view, 'ListPagination::paged([10, 25, 50, 100], 25)')
        && str_contains($view, 'new ListState(')
        && str_contains($view, 'new ListResult('),
    'Usuarios declara búsqueda, orden, paginación, estado y resultado del contrato v2.'
);
$assert(
    str_contains($view, "'router.php?view=' . rawurlencode(\$usuarios_action_view)")
        && str_contains($view, "'admin.php?view=' . rawurlencode(\$usuarios_action_view)")
        && str_contains($view, '$usuarios_hx_target')
        && str_contains($view, '$usuarios_action_view'),
    'La navegación v2 conserva endpoint, URL canónica y target de ambos shells.'
);
$assert(
    substr_count($view, 'new ListColumn(') === 5
        && substr_count($view, 'data-core-list-column=') >= 5
        && str_contains($view, 'data-core-list-column="colaborador"')
        && str_contains($view, 'data-core-list-column="acciones"'),
    'Las cinco columnas y las celdas de dominio permanecen declaradas para CoreList.'
);
$assert(
    !str_contains($view, "include __DIR__ . '/partials/core_table_toolbar.php';")
        && !str_contains($view, "include __DIR__ . '/partials/core_table_columns_panel.php';")
        && !str_contains($view, "include __DIR__ . '/partials/core_table_footer.php';")
        && !str_contains($view, "include __DIR__ . '/partials/core_list_surface.php';")
        && !str_contains($view, 'id="users-list-search-form"')
        && !str_contains($view, 'id="users-grid-sort"')
        && !str_contains($view, 'id="users-per-page"')
        && !str_contains($view, 'const applyGridColumns = () =>')
        && !str_contains($view, 'gridColumnsBtn?.addEventListener')
        && !str_contains($view, 'gridColToggles.forEach')
        && !str_contains($view, 'usersListSearchForm?.addEventListener')
        && !str_contains($view, 'data-col-toggle=')
        && !str_contains($view, 'data-grid-col='),
    'Usuarios retira chrome y listeners v1 sin crear una segunda implementación.'
);
$assert(
    str_contains($view, 'id="user-new-button"')
        && str_contains($view, 'id="user-invite-button"')
        && str_contains($view, 'data-user-action="view"')
        && str_contains($view, 'data-user-action="edit"')
        && str_contains($view, 'data-user-action="delete"')
        && str_contains($view, '<?php if ($canDeleteUsers): ?>'),
    'La adopción conserva CTA, acciones por fila y permisos del dominio.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
