<?php

declare(strict_types=1);

/** Caracterización del listado de Usuarios tras su adopción CoreList v2. */

$root = dirname(__DIR__);
$usersView = (string) file_get_contents($root . '/views/usuarios.php');
$configShell = (string) file_get_contents($root . '/views/configuracion_usuarios.php');
$listAction = (string) file_get_contents($root . '/actions/usuarios/list.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    preg_match("/new ListDefinition\\(\\s*'usuarios'/", $usersView) === 1
        && str_contains($usersView, "contractVersion: 'v2'")
        && str_contains($usersView, "include __DIR__ . '/partials/core_list_complete.php';")
        && !str_contains($usersView, "include __DIR__ . '/partials/core_list_surface.php';"),
    'Usuarios delega el chrome completo en una única superficie CoreList v2.'
);
$assert(
    str_contains($usersView, '$usuarios_hx_target = $usuarios_hx_target ?? \'#main-content\';')
        && str_contains($configShell, '$usuarios_hx_target = \'#config-seccion\';')
        && str_contains($configShell, '$usuarios_action_view = \'configuracion_usuarios\';')
        && str_contains($configShell, '$usuarios_embed_mode = \'config\';')
        && str_contains($configShell, "include __DIR__ . '/usuarios.php';")
        && str_contains($usersView, '$usuarios_hx_target')
        && str_contains($usersView, '$usuarios_action_view'),
    'Ambos shells conservan rutas y targets diferenciados sobre el mismo listado.'
);
$assert(
    str_contains($usersView, "'usuarios.crear'")
        && str_contains($usersView, "'configuracion_usuarios.crear'")
        && str_contains($usersView, "'usuarios.editar'")
        && str_contains($usersView, "'configuracion_usuarios.eliminar'")
        && str_contains($usersView, '<?php if ($canCreateUsers): ?>')
        && str_contains($usersView, '<?php if ($canEditUsers): ?>')
        && str_contains($usersView, '<?php if ($canDeleteUsers): ?>'),
    'Crear, editar y eliminar siguen condicionados por permisos del shell.'
);
$assert(
    preg_match("/ListSearch::server\\(\\s*'search'/", $usersView) === 1
        && str_contains($usersView, "['users.name', 'users.email', 'users.department', 'groups.name']")
        && str_contains($usersView, 'search: $usersSearch')
        && !str_contains($usersView, 'id="users-list-search-form"'),
    'La búsqueda servidor pertenece al contrato y no conserva un formulario local paralelo.'
);
$assert(
    str_contains($listAction, "mb_substr(\$search, 0, 160, 'UTF-8')")
        && str_contains($listAction, "\$search = substr(\$search, 0, 160);")
        && str_contains($listAction, "\$searchTerm = '%' . \$search . '%';"),
    'La búsqueda se acota antes de construir el patrón LIKE.'
);
$assert(
    str_contains($usersView, "'created_desc' => 'Recientes'")
        && str_contains($usersView, "'name_asc' => 'Nombre A-Z'")
        && str_contains($usersView, "'status_asc' => 'Estado'")
        && str_contains($usersView, 'sort: $usersSort')
        && str_contains($usersView, 'ListPagination::paged([10, 25, 50, 100], 25)')
        && str_contains($usersView, 'page: $usersPage')
        && str_contains($usersView, 'perPage: $usersPerPage'),
    'Orden y paginación normalizados se declaran una vez en CoreList.'
);
$assert(
    str_contains($listAction, "'items' => []")
        && str_contains($listAction, "'total' => 0")
        && str_contains($listAction, "'per_page' => \$perPage")
        && str_contains($listAction, "'error' => null")
        && str_contains($listAction, 'LIMIT :limit OFFSET :offset')
        && str_contains($listAction, 'PDO::PARAM_INT'),
    'La action devuelve una ventana estructurada con LIMIT/OFFSET vinculados.'
);
$assert(
    str_contains($listAction, "'created_desc' => 'users.created_at DESC, users.id DESC'")
        && str_contains($listAction, "'name_asc' => 'users.name ASC, users.id ASC'")
        && str_contains($listAction, "'status_asc' => 'users.status ASC, users.name ASC, users.id ASC'")
        && str_contains($listAction, ':search_name')
        && str_contains($listAction, ':search_email')
        && str_contains($listAction, ':search_department')
        && str_contains($listAction, ':search_group'),
    'El backend conserva whitelist de orden y placeholders independientes.'
);
$assert(
    str_contains($usersView, '$protectedPrimaryAdminId = (int) ($usersList[\'protected_primary_admin_id\'] ?? 0);')
        && str_contains($usersView, '$transferCandidates = is_array($usersList[\'transfer_candidates\'] ?? null)')
        && str_contains($usersView, '<?php foreach ($transferCandidates as $transferUser): ?>')
        && str_contains($listAction, "'protected_primary_admin_id' => 0")
        && str_contains($listAction, "'transfer_candidates' => []"),
    'Protección y destinos de transferencia permanecen globales a la página.'
);
$assert(
    str_contains($listAction, "'No se pudo cargar el listado de usuarios. Inténtalo de nuevo.'")
        && str_contains($usersView, 'data-users-list-error="1"')
        && str_contains($usersView, '$coreListFeedbackHtml'),
    'Los errores de consulta usan feedback diferenciado y no exponen PDO.'
);
$assert(
    str_contains($usersView, '$usersSearch !== \'\'')
        && str_contains($usersView, 'No se encontraron usuarios que coincidan con la búsqueda.')
        && str_contains($usersView, 'Sin datos en el sistema.'),
    'El vacío distingue cero coincidencias de una instalación sin usuarios.'
);
$assert(
    substr_count($usersView, 'new ListColumn(') === 5
        && substr_count($usersView, 'data-core-list-column=') >= 5
        && str_contains($usersView, 'data-core-list-row="<?php echo (int) $user[\'id\']; ?>"')
        && !str_contains($usersView, 'data-grid-col='),
    'Filas y cinco columnas conservan marcadores declarativos sin atributos legacy.'
);
$assert(
    !str_contains($usersView, 'usersListSearchForm')
        && !str_contains($usersView, 'gridSortSelect')
        && !str_contains($usersView, 'saveGridPrefs')
        && !str_contains($usersView, "fetch('actions/usuarios/save_setting.php'")
        && !str_contains($usersView, "include __DIR__ . '/partials/core_table_footer.php';"),
    'No quedan listeners, preferencias ni paginación visual local duplicados.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
