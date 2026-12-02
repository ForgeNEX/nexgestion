<?php
/**
 * Breadcrumb semántico del shell de escritorio.
 *
 * La ubicación procede de los manifiestos y permisos ya resueltos por
 * GestorModulos. El shell permanece montado durante los swaps HTMX; el runtime
 * core-workspace-breadcrumb.js actualiza esta proyección desde la URL activa.
 */

$workspace_breadcrumb_contexts = isset($gestor_modulos)
    && method_exists($gestor_modulos, 'obtenerContextosNavegacionVistas')
        ? $gestor_modulos->obtenerContextosNavegacionVistas(
            isset($current_group_id) ? (int) $current_group_id : null
        )
        : [];

$workspace_breadcrumb_view = strtolower(trim((string) (
    $default_view ?? $_GET['view'] ?? 'dashboard'
)));
$workspace_breadcrumb_context = $workspace_breadcrumb_contexts[$workspace_breadcrumb_view] ?? [
    'module_label' => 'CRM',
    'view_label' => ucwords(str_replace(['_', '-'], ' ', $workspace_breadcrumb_view ?: 'dashboard')),
    'home_view' => 'dashboard',
    'root_view' => 'dashboard',
    'parent_view' => 'dashboard',
    'parent_label' => 'CRM',
];
$workspace_breadcrumb_module_label = (string) ($workspace_breadcrumb_context['module_label'] ?? 'CRM');
$workspace_breadcrumb_view_label = (string) ($workspace_breadcrumb_context['view_label'] ?? 'Dashboard');
$workspace_breadcrumb_root_view = strtolower(trim((string) ($workspace_breadcrumb_context['root_view'] ?? 'dashboard')));
if ($workspace_breadcrumb_root_view === '') {
    $workspace_breadcrumb_root_view = 'dashboard';
}
$workspace_breadcrumb_parent_view = strtolower(trim((string) ($workspace_breadcrumb_context['parent_view'] ?? $workspace_breadcrumb_root_view)));
$workspace_breadcrumb_parent_label = (string) ($workspace_breadcrumb_context['parent_label'] ?? $workspace_breadcrumb_module_label);
$workspace_breadcrumb_home_view = strtolower(trim((string) ($workspace_breadcrumb_context['home_view'] ?? 'dashboard')));
if ($workspace_breadcrumb_home_view === '') {
    $workspace_breadcrumb_home_view = 'dashboard';
}
$workspace_breadcrumb_has_visible_ancestor = $workspace_breadcrumb_parent_view !== ''
    && $workspace_breadcrumb_parent_view !== $workspace_breadcrumb_root_view
    && $workspace_breadcrumb_parent_view !== $workspace_breadcrumb_view;
$workspace_breadcrumb_root_router = 'router.php?view=' . rawurlencode($workspace_breadcrumb_home_view);
$workspace_breadcrumb_root_push = 'admin.php?view=' . rawurlencode($workspace_breadcrumb_home_view);
$workspace_breadcrumb_parent_router = 'router.php?view=' . rawurlencode($workspace_breadcrumb_parent_view ?: $workspace_breadcrumb_root_view);
$workspace_breadcrumb_parent_push = 'admin.php?view=' . rawurlencode($workspace_breadcrumb_parent_view ?: $workspace_breadcrumb_root_view);
$workspace_breadcrumb_is_crm_dashboard = $workspace_breadcrumb_view === 'dashboard'
    && $workspace_breadcrumb_root_view === 'dashboard';
$workspace_breadcrumb_json = json_encode(
    $workspace_breadcrumb_contexts,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
if (!is_string($workspace_breadcrumb_json)) {
    $workspace_breadcrumb_json = '{}';
}
?>

<nav id="workspace-context-nav" class="workspace-context-nav<?php echo $workspace_breadcrumb_is_crm_dashboard ? ' workspace-context-nav--placeholder' : ''; ?>" aria-label="Migas de pan"<?php echo $workspace_breadcrumb_is_crm_dashboard ? ' aria-hidden="true"' : ''; ?>>
    <ol id="workspace-breadcrumb" class="workspace-breadcrumb" data-pineui-component="breadcrumb">
        <li class="workspace-breadcrumb__item">
            <a
                class="workspace-breadcrumb__link"
                data-workspace-breadcrumb-root-link
                href="<?php echo s($workspace_breadcrumb_root_push); ?>"
                hx-get="<?php echo s($workspace_breadcrumb_root_router); ?>"
                hx-target="#main-content"
                hx-push-url="<?php echo s($workspace_breadcrumb_root_push); ?>"
                aria-label="Ir al Panel"
            >
                <i data-core-icon="home" class="workspace-breadcrumb__location-icon" aria-hidden="true"></i>
                <span class="sr-only" data-workspace-breadcrumb-module><?php echo s($workspace_breadcrumb_module_label); ?></span>
            </a>
        </li>
        <li class="workspace-breadcrumb__separator" role="presentation" aria-hidden="true">
            <i data-core-icon="chevron-right" aria-hidden="true"></i>
        </li>
        <li class="workspace-breadcrumb__item" data-workspace-breadcrumb-ancestor-item <?php echo $workspace_breadcrumb_has_visible_ancestor ? '' : 'hidden'; ?>>
            <a
                class="workspace-breadcrumb__link workspace-breadcrumb__ancestor"
                data-workspace-breadcrumb-ancestor-link
                href="<?php echo s($workspace_breadcrumb_parent_push); ?>"
                hx-get="<?php echo s($workspace_breadcrumb_parent_router); ?>"
                hx-target="#main-content"
                hx-push-url="<?php echo s($workspace_breadcrumb_parent_push); ?>"
            ><?php echo s($workspace_breadcrumb_has_visible_ancestor ? $workspace_breadcrumb_parent_label : ''); ?></a>
        </li>
        <li class="workspace-breadcrumb__separator" data-workspace-breadcrumb-ancestor-separator role="presentation" aria-hidden="true" <?php echo $workspace_breadcrumb_has_visible_ancestor ? '' : 'hidden'; ?>>
            <i data-core-icon="chevron-right" aria-hidden="true"></i>
        </li>
        <li class="workspace-breadcrumb__item">
            <span class="workspace-breadcrumb__current" role="link" aria-disabled="true" aria-current="page" data-workspace-breadcrumb-view><?php echo s($workspace_breadcrumb_view_label); ?></span>
        </li>
    </ol>

    <script id="workspace-breadcrumb-catalog" type="application/json"><?php echo $workspace_breadcrumb_json; ?></script>
</nav>
