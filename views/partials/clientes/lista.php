<?php

use App\CustomFields\CustomFieldService;

$clientContextualCreate = !empty($clientContextualCreate);
$clientCreateActionUrl = 'router.php?view=clientes&action=create' . ($clientContextualCreate ? '&ajax=1&contextual_create=1' : '');
$client_custom_field_identity_kind = static fn (array $definition): string => CustomFieldService::identityKind($definition);
$render_client_custom_field = static function (array $definition, string $identityKind = ''): void {
    $custom_field_definition = $definition;
    $custom_field_entity = 'client';
    $custom_field_identity_kind = $identityKind;
    include __DIR__ . '/../custom_field_control.php';
};

?>

<div class="<?php echo $clientContextualCreate ? 'hidden ' : ''; ?>animate-in fade-in slide-in-from-bottom-2 duration-500 min-w-0" <?php echo $clientContextualCreate ? 'data-client-contextual-create-root="1"' : ''; ?>>
    <?php if ($action_ok === true): ?>
        <div class="mb-6 bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($action_message !== '' ? $action_message : 'Operación ejecutada correctamente.'); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($action_message !== '' ? $action_message : 'Operación ejecutada correctamente.'); ?></p>
        </div>
    <?php elseif ($action_error): ?>
        <div class="mb-6 bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $action_error); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($action_error); ?></p>
        </div>
    <?php endif; ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
            <div class="relative">
                <input 
                    id="clients-search-input"
                    type="text" 
                    name="search"
                    placeholder="Buscar por nombre, DNI, correo o dirección..."
                    class="<?php echo ui_field_classes('text'); ?> pr-9 sm:w-52 lg:w-64 min-w-0"
                    hx-get="router.php?view=clientes&modo=lista&per_page=<?php echo $query_per_page; ?>&page=1"
                    hx-trigger="keyup changed delay:500ms"
                    hx-target="#main-content"
                    hx-include="#clients-filter-state"
                    value="<?php echo s($search); ?>"
                >
                <div class="absolute right-3 top-1/2 -translate-y-1/2 text-secondary">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
            </div>

            <div class="relative" id="clients-tags-manager-wrap">
                <button type="button" id="clients-tags-manager-button" title="Gestor de etiquetas" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg>
                </button>
            </div>

            <?php if (!empty($canViewClientCustomFields)): ?>
                <button
                    type="button"
                    title="Campos personalizados"
                    hx-get="router.php?view=configuracion_campos&from=clientes&entity_type=client"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=configuracion_campos&entity_type=client"
                    class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M7 12h10M10 17h4"></path></svg>
                </button>
            <?php endif; ?>

            <button type="button" id="clients-advanced-toggle" title="Vista avanzada" aria-pressed="false" class="<?php echo ui_button_classes('secondary', 'md', true); ?> <?php echo ui_selectable_classes('toggle'); ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v2m0 6v2a2 2 0 002 2h2m6-14h2a2 2 0 012 2v2m0 6v2a2 2 0 01-2 2h-2M9 12h6"></path></svg>
            </button>
            <a
                href="router.php?view=clientes&action=dataport_export&entity=clients&search=<?php echo $query_search; ?>&client_type=<?php echo $query_client_type; ?>"
                title="Exportar CSV"
                class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M8 12l4 4m0 0l4-4m-4 4V4"></path></svg>
            </a>

            <form
                hx-post="router.php?view=clientes&action=dataport_import&entity=clients"
                hx-target="#import-status"
                hx-swap="innerHTML"
                enctype="multipart/form-data"
                class="inline-flex"
            >
                <button
                    type="button"
                    title="Importar CSV"
                    data-clients-import-open="1"
                    class="<?php echo ui_button_classes('secondary', 'md', true); ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                </button>
            </form>

            <button type="button" id="client-open-create" title="Alta manual" class="<?php echo ui_button_classes('primary', 'md', true); ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            </button>
            <button type="button" id="client-invite-button" title="Invitar cliente" class="<?php echo ui_button_classes('secondary', 'md', true); ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12h6m-3-3v6M8 7a4 4 0 110 8 4 4 0 010-8zm0 0V3m0 12v6m-4-4h8"></path></svg>
            </button>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'clientes';
        $moduleHeroTitle = 'Clientes';
        $moduleHeroDescription = 'Gestión comercial y seguimiento operativo de cuentas activas.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/../module_hero.php';
    ?>
    <?php
        // MD4-200: el mini dashboard se coloca entre la cabecera y el bloque de
        // lista, y fuera de `div[data-core-list="clientes"]`, porque ese
        // contenedor gobierna su propio interior y el compositor CoreList
        // prohíbe estructura del dominio dentro de él.
        //
        // `scope` estrena identidad (`clients_mini`) en vez de reutilizar
        // `clients_dashboard`: las filas que ese scope guarda en `core_layouts`
        // describen la geometría GridStack de cuatro grupos (`kpis_resumen`,
        // `tipos_cliente`, …) que aquí ya no existen. Un scope nuevo hace que
        // ninguna cuenta arrastre coordenadas ni ids muertos y deja intactas
        // las filas antiguas por si hubiera que auditarlas.
        $coreMiniDashboard = [
            'container_id' => 'clients-mini-dashboard',
            'scope' => 'clients_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Clientes',
            'catalog' => $clientsMiniCatalog,
            'default_ids' => $clientsMiniDefaults,
            'pdo' => $pdo,
            'user_id' => (int) ($current_user_id ?? 0),
        ];
        include __DIR__ . '/../core_mini_dashboard.php';
    ?>
    <div class="min-w-0" data-core-list="clientes" data-core-list-contract="v1" data-core-list-sort-mode="client" data-core-list-sort-preferences="clients_grid_view_v1:sort" data-core-list-sort-parameter="sort">
    <?php
    /*
     * SELECCION UNICA, NO FILTRO COMBINABLE.
     *
     * Los tres escriben el MISMO parametro `client_type` con tres valores y
     * el activo sale de comparar una sola variable del servidor: o todos, o
     * empresas, o personas, nunca dos. Eso es una barra de seleccion unica y
     * su forma es `segment` sobre pista, no `chip`.
     *
     * Medido sobre el marcado real, en `chip` la activa salia `rgb(234,241,255)`
     * y la inactiva `rgb(233,238,245)`: catorce puntos sumando los tres canales,
     * dos grises que se leen igual. Con pista y `segment` la separacion es 39.
     */
    ?>
    <div class="ui-selectable-track mt-3 mb-6 inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">
        <button id="clients-count-chip-all" hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=all&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($client_type_filter === 'all', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> label-mono text-[9px] px-3 py-1.5 rounded-md">Todos (<span id="clients-count-all"><?php echo (int) ($type_counts['all'] ?? 0); ?></span>)</button>
        <button id="clients-count-chip-empresa" hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=empresa&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($client_type_filter === 'empresa', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> label-mono text-[9px] px-3 py-1.5 rounded-md">Empresas (<span id="clients-count-empresa"><?php echo (int) ($type_counts['empresa'] ?? 0); ?></span>)</button>
        <button id="clients-count-chip-persona" hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=1&client_type=persona&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($client_type_filter === 'persona', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> label-mono text-[9px] px-3 py-1.5 rounded-md">Personas (<span id="clients-count-persona"><?php echo (int) ($type_counts['persona'] ?? 0); ?></span>)</button>
        <?php if ($tag_filter_id > 0): ?>
            <?php
            $selected_tag_name = 'Etiqueta';
            foreach ($filter_tag_options as $tag_option_row) {
                if ((int) ($tag_option_row['id'] ?? 0) === $tag_filter_id) {
                    $selected_tag_name = (string) ($tag_option_row['name'] ?? 'Etiqueta');
                    break;
                }
            }
            ?>
            <span class="label-mono text-[9px] px-2 py-1 rounded-md <?php echo ui_badge_skin_classes('neutral'); ?>">Etiqueta: <?php echo s($selected_tag_name); ?></span>
        <?php endif; ?>
    </div>

    <div id="clients-filter-state" class="hidden">
        <input type="hidden" name="client_type" value="<?php echo s($client_type_filter); ?>">
        <input type="hidden" name="tag_id" value="<?php echo (int) $tag_filter_id; ?>">
        <input type="hidden" name="insight" value="<?php echo s($insight_filter); ?>">
    </div>

    <div id="import-status"></div>
    <?php if (($modo ?? 'panel') === 'lista'): ?>
        <div class="mb-4 flex flex-wrap items-center justify-end gap-2 min-w-0">
            <?php
                /*
                 * GRUPOS DE FILTRO DECLARADOS, no un bloque de HTML.
                 *
                 * LOS TRES SON EXCLUYENTES Y COMBINABLES ENTRE SI, y eso se
                 * lee de lo que ESCRIBEN, no de como se llaman: cada grupo
                 * manda el MISMO parametro con valores distintos -`client_type`,
                 * `insight`, `tag_id`-, asi que dentro del grupo solo puede
                 * haber uno activo; entre grupos son parametros distintos, asi
                 * que se acumulan. La URL entera la sigue construyendo esta
                 * vista y el parcial la emite literal.
                 */
                /* core-table-filter-groups:clientes_lista:inicio */
                $clientFilterUrl = static function (string $clientType, string $tagId, string $insight) use ($query_search, $query_per_page): string {
                    // Los `$query_*` llegan YA codificados (`urlencode` en
                    // views/clientes.php): se concatenan, no se recodifican.
                    return 'router.php?view=clientes&modo=lista&search=' . $query_search
                        . '&per_page=' . $query_per_page
                        . '&page=1&client_type=' . $clientType
                        . '&tag_id=' . $tagId
                        . '&insight=' . $insight;
                };
                $clientFilterOption = static function (string $url, string $label, bool $selected, $value, ?int $count = null, string $class = ''): array {
                    return [
                        'value' => $value,
                        'label' => $label,
                        'selected' => $selected,
                        'count' => $count,
                        'class' => $class,
                        'element' => 'button',
                        'attributes' => [
                            'hx-get' => $url,
                            'hx-target' => '#main-content',
                        ],
                    ];
                };

                $clientTypeGroupOptions = [];
                foreach ([
                    ['value' => 'all', 'label' => 'Todos'],
                    ['value' => 'empresa', 'label' => 'Empresas'],
                    ['value' => 'persona', 'label' => 'Personas'],
                ] as $clientTypeOption) {
                    $clientTypeValue = (string) $clientTypeOption['value'];
                    $clientTypeGroupOptions[] = $clientFilterOption(
                        $clientFilterUrl($clientTypeValue, $query_tag_id, $query_insight),
                        (string) $clientTypeOption['label'],
                        $client_type_filter === $clientTypeValue,
                        $clientTypeValue,
                        (int) ($type_counts[$clientTypeValue] ?? 0)
                    );
                }

                $clientInsightGroupOptions = [];
                foreach ($insight_filter_options as $insightOpt) {
                    $insightId = (string) ($insightOpt['id'] ?? 'all');
                    $clientInsightGroupOptions[] = $clientFilterOption(
                        $clientFilterUrl($query_client_type, $query_tag_id, urlencode($insightId)),
                        (string) ($insightOpt['label'] ?? 'Insight'),
                        $insight_filter === $insightId,
                        $insightId,
                        null,
                        // EL TONO SALE DE LA ESCALA SEMANTICA DE INSIGNIA, la
                        // misma que pinta ese insight en la ficha del cliente.
                        // La seleccion la marca la primitiva por atributo.
                        ui_badge_skin_classes((string) ($insightOpt['tone'] ?? 'neutral'), 'soft')
                    );
                }

                $clientTagGroupOptions = [
                    $clientFilterOption(
                        $clientFilterUrl($query_client_type, '0', $query_insight),
                        'Todas las etiquetas',
                        $tag_filter_id === 0,
                        0
                    ),
                ];
                foreach ($filter_tag_options as $tag_option) {
                    $tagId = (int) ($tag_option['id'] ?? 0);
                    if ($tagId <= 0) {
                        continue;
                    }
                    $clientTagGroupOptions[] = $clientFilterOption(
                        $clientFilterUrl($query_client_type, (string) $tagId, $query_insight),
                        (string) ($tag_option['name'] ?? 'Etiqueta'),
                        $tag_filter_id === $tagId,
                        $tagId,
                        (int) ($tag_option['usage_total'] ?? 0)
                    );
                }

                $tableFilterGroups = [
                    [
                        // Tres opciones fijas: cabe en chips. Van sobre PISTA
                        // HUNDIDA porque asi esta medido en esta pantalla -sin
                        // pista, activa e inactiva salian a catorce puntos de
                        // suma de canales; con pista, a treinta y nueve- y
                        // porque es el mismo control que la barra de recuento
                        // que hay sobre la lista: dos controles iguales en la
                        // misma pantalla no pueden pintarse distinto.
                        'label' => 'Tipo de cliente',
                        'parameter' => 'client_type',
                        'options' => $clientTypeGroupOptions,
                        'container_class' => 'ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1',
                        'option_class' => 'px-3 py-1.5 rounded-md label-mono text-[9px]',
                    ],
                    [
                        // Cinco opciones fijas: chips. `toggle` en vez de
                        // `chip` porque el color ya lo pone la insignia y
                        // `chip` marca justamente con fondo y borde: se
                        // quedaria sin marca. `toggle` anade un anillo.
                        'label' => 'Insight rápido',
                        'parameter' => 'insight',
                        'options' => $clientInsightGroupOptions,
                        'option_shape' => 'toggle',
                        'option_class' => 'px-2 py-1 rounded-md border label-mono text-[9px]',
                    ],
                    [
                        // Etiquetas: forma propia, lista desplazable con
                        // contador. Antes esta lista NO se desplazaba -era un
                        // `flex flex-wrap` con filas a ancho completo-, asi que
                        // con muchas etiquetas el popover crecia sin fin.
                        'label' => 'Etiqueta',
                        'parameter' => 'tag_id',
                        'shape' => 'labels',
                        'open' => true,
                        'options' => $clientTagGroupOptions,
                        'option_class' => 'w-full text-left',
                    ],
                ];
                /* core-table-filter-groups:clientes_lista:fin */
                $tableFiltersPopoverContentHtml = '';
            ?>
            <?php
                $tableFiltersWrapId = 'clients-grid-filter-wrap';
                $tableFiltersButtonId = 'clients-grid-filter';
                $tableFiltersPopoverId = 'clients-grid-filter-popover';
                $tableFiltersButtonLabel = 'Filtros';
                $tableFiltersPopoverWidthClass = 'w-[320px]';
                $tableFiltersCoreListPanel = 'filters';
                include __DIR__ . '/../core_table_filters_popover.php';
            ?>
            <select id="clients-grid-sort" data-core-select data-core-select-search="false" data-core-select-placeholder="Orden" class="<?php echo ui_field_classes('select', 'md', 'auto'); ?> crm-mobile-fill">
                <option value="created_desc" <?php echo ($clientsGridView['sort'] ?? 'created_desc') === 'created_desc' ? 'selected' : ''; ?>>Orden: recientes</option>
                <option value="name_asc" <?php echo ($clientsGridView['sort'] ?? 'created_desc') === 'name_asc' ? 'selected' : ''; ?>>Orden: nombre A-Z</option>
                <option value="city_asc" <?php echo ($clientsGridView['sort'] ?? 'created_desc') === 'city_asc' ? 'selected' : ''; ?>>Orden: ciudad A-Z</option>
            </select>
            <button type="button" id="clients-grid-columns" data-core-list-toggle="columns" aria-expanded="false" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill">Columnas</button>
            <button type="button" id="clients-reset-view" class="hidden crm-mobile-fill <?php echo ui_button_classes('secondary', 'md'); ?>">Restablecer vista</button>
        </div>
        <div id="clients-active-tag-filters" class="hidden mb-4 bg-surface border border-secondary/10 rounded-md p-2"></div>
    <?php endif; ?>
    <div id="client-invite-modal" class="hidden fixed inset-0 z-[80]">
        <div id="client-invite-backdrop" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
        <div class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="w-full max-w-none sm:max-w-lg h-[100dvh] sm:h-auto bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl overflow-hidden">
                <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                    <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase">Invitar Cliente</h3>
                    <button type="button" id="client-invite-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <form hx-post="router.php?view=clientes&action=invite" hx-target="#main-content" hx-swap="innerHTML" class="p-6 space-y-4 h-[calc(100dvh-73px)] sm:h-auto overflow-auto">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Correo electrónico</label>
                        <input type="email" name="invite_email" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <p class="label-mono text-[9px] text-secondary">Se enviará un enlace para que complete sus datos y establezca contraseña del portal.</p>
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" id="client-invite-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Enviar invitación</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div id="clients-tags-modal" class="fixed inset-0 z-[80] hidden items-end sm:items-center justify-center bg-black/35 p-0 sm:p-4">
        <div class="w-full max-w-none sm:max-w-2xl h-[100dvh] sm:h-auto rounded-none sm:rounded-lg border border-secondary/20 bg-white p-4 space-y-3 overflow-auto">
            <div class="flex items-center justify-between">
                <h3 class="font-bold">Etiquetas de clientes</h3>
                <button type="button" id="clients-tags-modal-close">Cerrar</button>
            </div>
            <form id="clients-tags-create-form" class="grid grid-cols-1 sm:grid-cols-[1fr_120px_auto] gap-2">
                <input type="text" name="name" required placeholder="Nombre" class="<?php echo ui_field_classes('text'); ?>">
                <input type="color" name="color" value="#3B82F6" class="<?php echo ui_field_classes('color'); ?>">
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Crear</button>
            </form>
            <div id="clients-tags-modal-list" data-auto-animate="1" class="max-h-72 overflow-auto space-y-2"></div>
        </div>
    </div>
    <?php ob_start(); ?>
        <div class="flex flex-wrap gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-col-toggle="nombre" data-core-list-column-toggle="nombre" <?php echo !empty($clientsGridView['columns']['nombre']) ? 'checked' : ''; ?>> Nombre</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-col-toggle="dni" data-core-list-column-toggle="dni" <?php echo !empty($clientsGridView['columns']['dni']) ? 'checked' : ''; ?>> DNI / ID</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-col-toggle="contacto" data-core-list-column-toggle="contacto" <?php echo !empty($clientsGridView['columns']['contacto']) ? 'checked' : ''; ?>> Contacto</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-col-toggle="localizacion" data-core-list-column-toggle="localizacion" <?php echo !empty($clientsGridView['columns']['localizacion']) ? 'checked' : ''; ?>> Localización</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-col-toggle="etiquetas" data-core-list-column-toggle="etiquetas" <?php echo !empty($clientsGridView['columns']['etiquetas']) ? 'checked' : ''; ?>> Etiquetas</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-col-toggle="acciones" data-core-list-column-toggle="acciones" <?php echo !empty($clientsGridView['columns']['acciones']) ? 'checked' : ''; ?>> Acciones</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-grid-filter-toggle="hide_incomplete_persona" <?php echo !empty($clientsGridView['filters']['hide_incomplete_persona']) ? 'checked' : ''; ?>> Ocultar persona sin DNI</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-grid-filter-toggle="hide_incomplete_empresa" <?php echo !empty($clientsGridView['filters']['hide_incomplete_empresa']) ? 'checked' : ''; ?>> Ocultar empresa sin NIF</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'clients-columns-panel';
        $tableColumnsClass = 'hidden mb-4 bg-surface border border-secondary/10 rounded-md p-3';
        $tableColumnsAttributes = ['data-core-list-panel' => 'columns'];
        include __DIR__ . '/../core_table_columns_panel.php';
    ?>

    <div id="clients-bulk-panel" class="hidden mb-6 bg-surface border border-secondary/10 rounded-lg p-4">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Acciones masivas</p>
                <p class="label-mono text-[9px] text-primary">Seleccionados: <span id="clients-bulk-selected-count">0</span></p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <form
                    hx-post="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=<?php echo (int) $page; ?>&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>&action=bulk_assign_tag"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    class="flex flex-wrap items-end gap-2"
                >
                    <input type="hidden" name="client_ids" id="clients-bulk-ids-assign" value="">
                    <select name="tag_id" data-core-select data-core-select-placeholder="Etiqueta..." class="<?php echo ui_field_classes('select', 'sm', 'auto'); ?>">
                        <option value="0">Etiqueta...</option>
                        <?php foreach ($filter_tag_options as $tag_option_bulk): ?>
                            <option value="<?php echo (int) ($tag_option_bulk['id'] ?? 0); ?>"><?php echo s((string) ($tag_option_bulk['name'] ?? 'Etiqueta')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Asignar etiqueta</button>
                </form>

                <form
                    hx-post="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=<?php echo (int) $page; ?>&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>&action=bulk_delete"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-confirm="¿Eliminar todos los clientes seleccionados?"
                >
                    <input type="hidden" name="client_ids" id="clients-bulk-ids-delete" value="">
                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar seleccionados</button>
                </form>
            </div>
        </div>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden min-w-0">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[980px] lg:min-w-[1140px]">
                <thead>
                    <tr class="bg-neutral/50 border-b border-secondary/10">
                        <th class="bulk-advanced-col hidden px-4 py-4">
                            <input type="checkbox" id="clients-bulk-select-all" class="<?php echo ui_field_classes('choice'); ?>">
                        </th>
                        <th data-grid-col="nombre" data-core-list-column="nombre" data-core-list-sort-column="nombre" data-core-list-sort-asc-value="name_asc" data-core-list-sort-current="<?php echo s((string) ($clientsGridView['sort'] ?? 'created_desc')); ?>" aria-sort="<?php echo ($clientsGridView['sort'] ?? '') === 'name_asc' ? 'ascending' : 'none'; ?>" class="px-6 py-4 label-mono text-secondary <?php echo !empty($clientsGridView['columns']['nombre']) ? '' : 'hidden'; ?>"><button type="button" data-core-list-sort-trigger="1" class="inline-flex items-center gap-1.5 text-inherit transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" aria-label="Ordenar por nombre o empresa"><span>Nombre / Empresa</span><span aria-hidden="true" data-core-list-sort-indicator><?php echo ($clientsGridView['sort'] ?? '') === 'name_asc' ? '↑' : '↕'; ?></span></button></th>
                        <th data-grid-col="dni" data-core-list-column="dni" class="px-6 py-4 label-mono text-secondary <?php echo !empty($clientsGridView['columns']['dni']) ? '' : 'hidden'; ?>">DNI / ID</th>
                        <th data-grid-col="contacto" data-core-list-column="contacto" class="px-6 py-4 label-mono text-secondary <?php echo !empty($clientsGridView['columns']['contacto']) ? '' : 'hidden'; ?>">Contacto</th>
                        <th data-grid-col="localizacion" data-core-list-column="localizacion" data-core-list-sort-column="localizacion" data-core-list-sort-asc-value="city_asc" data-core-list-sort-current="<?php echo s((string) ($clientsGridView['sort'] ?? 'created_desc')); ?>" aria-sort="<?php echo ($clientsGridView['sort'] ?? '') === 'city_asc' ? 'ascending' : 'none'; ?>" class="px-6 py-4 label-mono text-secondary <?php echo !empty($clientsGridView['columns']['localizacion']) ? '' : 'hidden'; ?>"><button type="button" data-core-list-sort-trigger="1" class="inline-flex items-center gap-1.5 text-inherit transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" aria-label="Ordenar por localización"><span>Localización</span><span aria-hidden="true" data-core-list-sort-indicator><?php echo ($clientsGridView['sort'] ?? '') === 'city_asc' ? '↑' : '↕'; ?></span></button></th>
                        <th data-grid-col="etiquetas" data-core-list-column="etiquetas" class="px-6 py-4 label-mono text-secondary <?php echo !empty($clientsGridView['columns']['etiquetas']) ? '' : 'hidden'; ?>">Etiquetas</th>
                        <th data-grid-col="acciones" data-core-list-column="acciones" class="px-6 py-4 label-mono text-secondary text-right <?php echo !empty($clientsGridView['columns']['acciones']) ? '' : 'hidden'; ?>">Acciones</th>
                    </tr>
                </thead>
                <tbody id="clients-grid-body" data-auto-animate="1" class="divide-y divide-secondary/10">
                    <?php if (empty($clients)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-20 text-center">
                                <?php
                                $clientsHasActiveFilters = $search !== ''
                                    || $client_type_filter !== 'all'
                                    || $client_has_phone
                                    || $client_has_email
                                    || $client_has_province
                                    || $client_created_from !== ''
                                    || $client_created_to !== ''
                                    || $tag_filter_id > 0
                                    || $insight_filter !== 'all';
                                $coreState = [
                                    'kind' => $clientsHasActiveFilters ? 'no_results' : 'empty',
                                    'tone' => 'neutral',
                                    'message' => $clientsHasActiveFilters ? 'No se encontraron clientes con los filtros actuales.' : 'No se detectan nodos de clientes activos',
                                    'region' => 'table',
                                ];
                                include __DIR__ . '/../core_state.php';
                                unset($coreState, $clientsHasActiveFilters);
                                ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clients as $client): ?>
                            <?php
                            $client_type_raw = strtolower(trim((string) ($client['client_type'] ?? 'persona')));
                            $client_type = in_array($client_type_raw, ['persona', 'autonomo', 'empresa'], true) ? $client_type_raw : 'persona';
                            $client_dni = trim((string) ($client['dni'] ?? ''));
                            $has_tax_id = $client_dni !== '';
                            $rep_ids = $client_representative_ids[(int) $client['id']] ?? [];
                            $rep_names = $client_representative_names[(int) $client['id']] ?? [];
                            $client_tags = $client_tag_map[(int) $client['id']] ?? [];
                            $client_tag_ids_csv = implode(',', array_values(array_filter(array_map(static fn (array $tag): int => (int) ($tag['id'] ?? 0), $client_tags), static fn (int $id): bool => $id > 0)));
                            $client_detail_url = "router.php?view=cliente_ficha&id=" . (int) $client['id'] . "&tab=vista_general";
                            $client_detail_push_url = "admin.php?view=cliente_ficha&id=" . (int) $client['id'] . "&tab=vista_general";
                            $client_email = trim((string) ($client['email'] ?? ''));
                            $client_phone = trim((string) ($client['phone'] ?? ''));
                            $client_phone_href = preg_replace('/[^0-9+]/', '', $client_phone);
                            $portal_account = $client_portal_accounts_map[(int) ($client['id'] ?? 0)] ?? ['login_email' => '', 'is_active' => false, 'last_login_at' => ''];
                            $portal_has_account = array_key_exists((int) ($client['id'] ?? 0), $client_portal_accounts_map);
                            $portal_login_email = strtolower(trim((string) ($portal_account['login_email'] ?? '')));
                            if ($portal_login_email === '' && $client_type !== 'empresa') {
                                $portal_login_email = strtolower($client_email);
                            }
                            $portal_is_active = (bool) ($portal_account['is_active'] ?? false);
                            $portal_last_login_at = trim((string) ($portal_account['last_login_at'] ?? ''));
                            $portal_has_valid_email = $portal_login_email !== '' && filter_var($portal_login_email, FILTER_VALIDATE_EMAIL);
                            $company_has_portal_representative = false;
                            if ($client_type === 'empresa' && !empty($rep_ids)) {
                                foreach ($rep_ids as $rep_id) {
                                    $repPortal = $client_portal_accounts_map[(int) $rep_id] ?? null;
                                    if (is_array($repPortal) && (bool) ($repPortal['is_active'] ?? false)) {
                                        $company_has_portal_representative = true;
                                        break;
                                    }
                                }
                            }
                            $portal_actions_enabled = $portal_accounts_available && ($client_type === 'persona' || !empty($rep_ids));
                            $portal_impersonation_enabled = $portal_accounts_available && (
                                ($client_type !== 'empresa' && $portal_has_valid_email)
                                || ($client_type === 'empresa' && !empty($rep_ids))
                            );
                            $client_panel_url = $portal_impersonation_enabled
                                ? app_path('portal_impersonate.php?client_id=' . (int) $client['id'])
                                : $client_detail_url;
                            $clientIdInt = (int) ($client['id'] ?? 0);
                            $lastInteractionAt = trim((string) ($client_last_interaction_map[$clientIdInt] ?? ''));
                            $taskAlert = $client_task_alert_map[$clientIdInt] ?? ['open_tasks' => 0, 'next_due_at' => ''];
                            $nextDueAt = trim((string) ($taskAlert['next_due_at'] ?? ''));
                            $healthScore = (int) ($client_health_map[$clientIdInt] ?? 0);
                            $client_list_badges = client_build_insight_badges($lastInteractionAt, $nextDueAt, $healthScore);
                            $client_custom_values_row = $client_custom_values_map[(int) ($client['id'] ?? 0)] ?? [];
                            $client_custom_values_json = (string) json_encode($client_custom_values_row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            ?>
                            <tr
                                class="group hover:bg-neutral/30 transition-all duration-200"
                                data-client-row="1"
                                data-client-id="<?php echo (int) $client['id']; ?>"
                                data-sort-name="<?php echo s(mb_strtolower((string) ($client['name'] ?? ''), 'UTF-8')); ?>"
                                data-sort-city="<?php echo s(mb_strtolower((string) ($client['city'] ?? ''), 'UTF-8')); ?>"
                                data-sort-created="<?php echo s((string) ($client['created_at'] ?? '')); ?>"
                                data-client-type="<?php echo s($client_type); ?>"
                                data-has-tax-id="<?php echo $has_tax_id ? '1' : '0'; ?>"
                                data-client-tag-ids="<?php echo s($client_tag_ids_csv); ?>"
                            >
                                <td class="bulk-advanced-col hidden px-4 py-4 align-top">
                                    <input type="checkbox" class="clients-bulk-checkbox <?php echo ui_field_classes('choice'); ?>" value="<?php echo (int) $client['id']; ?>">
                                </td>
                                <td data-grid-col="nombre" data-core-list-column="nombre" class="px-6 py-4 <?php echo !empty($clientsGridView['columns']['nombre']) ? '' : 'hidden'; ?>">
                                    <div class="flex items-center gap-3">
                                        <?php
                                        $commercialIdentityEntityType = 'client'; $commercialIdentityRow = $client; $commercialIdentitySize = 40; $commercialIdentityClass = 'h-8 w-8 shrink-0'; $commercialIdentityAlt = '';
                                        include __DIR__ . '/../commercial_identity_avatar.php';
                                        unset($commercialIdentityEntityType, $commercialIdentityRow, $commercialIdentitySize, $commercialIdentityClass, $commercialIdentityAlt);
                                        ?>
                                        <div class="min-w-0">
                                            <button
                                                hx-get="<?php echo s($client_detail_url); ?>"
                                                hx-push-url="<?php echo s($client_detail_push_url); ?>"
                                                hx-target="#main-content"
                                                hx-swap="innerHTML"
                                                class="font-bold text-primary hover:text-tertiary truncate max-w-[220px] text-left transition-colors"
                                                title="Abrir panel completo"
                                                data-core-hover-card="1"
                                                data-hover-entity-type="client"
                                                data-hover-entity-id="<?php echo (int) ($client['id'] ?? 0); ?>"
                                            ><?php echo s($client['name']); ?></button>
                                            <div class="flex flex-wrap items-center gap-2">
                                            <?php if ($portal_impersonation_enabled): ?>
                                                <a
                                                    href="<?php echo s($client_panel_url); ?>"
                                                    class="label-mono text-[8px] text-tertiary hover:text-primary transition-colors"
                                                    title="Entrar como cliente"
                                                >IR_PANEL</a>
                                            <?php else: ?>
                                                <button
                                                    hx-get="<?php echo s($client_detail_url); ?>"
                                                    hx-push-url="<?php echo s($client_detail_push_url); ?>"
                                                    hx-target="#main-content"
                                                    hx-swap="innerHTML"
                                                    class="label-mono text-[8px] text-tertiary hover:text-primary transition-colors"
                                                >IR_PANEL</button>
                                            <?php endif; ?>
                                            <span class="bulk-advanced-id hidden label-mono text-[8px] text-secondary">#<?php echo str_pad($client['id'], 4, '0', STR_PAD_LEFT); ?></span>
                                            <button
                                                type="button"
                                                class="<?php echo ui_badge_classes('info', 'soft', 'xs'); ?>"
                                                data-inline-edit="1"
                                                data-field="client_type"
                                                data-value="<?php echo s($client_type); ?>"
                                                title="Doble click para editar"
                                            >
                                                <?php echo $client_type === 'empresa' ? 'EMPRESA' : ($client_type === 'autonomo' ? 'AUTÓNOMO' : 'PERSONA'); ?>
                                            </button>
                                            <?php foreach ($client_list_badges as $badge): ?>
                                                <span class="<?php echo s((string) ($badge['class'] ?? ui_badge_classes('neutral', 'dot', 'xs'))); ?>" title="<?php echo s((string) ($badge['tooltip'] ?? '')); ?>">
                                                    <?php echo s((string) ($badge['label'] ?? 'Info')); ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                            <?php if ($client_type === 'empresa' && !empty($rep_names)): ?>
                                                <div class="flex flex-wrap items-center gap-1 mt-1">
                                                    <span class="label-mono text-[8px] text-secondary">REP:</span>
                                                    <?php foreach ($rep_ids as $rep_id): ?>
                                                        <?php
                                                        $rep_profile = $representative_profile_map[(int) $rep_id] ?? null;
                                                        if (!$rep_profile) {
                                                            continue;
                                                        }
                                                        ?>
                                                        <a
                                                            href="admin.php?view=cliente_ficha&id=<?php echo (int) ($rep_profile['id'] ?? 0); ?>"
                                                            hx-get="router.php?view=cliente_ficha&id=<?php echo (int) ($rep_profile['id'] ?? 0); ?>"
                                                            hx-push-url="admin.php?view=cliente_ficha&id=<?php echo (int) ($rep_profile['id'] ?? 0); ?>"
                                                            hx-target="#main-content"
                                                            hx-swap="innerHTML"
                                                            class="label-mono text-[8px] text-tertiary hover:text-primary underline decoration-tertiary/40"
                                                            data-core-hover-card="1"
                                                            data-hover-entity-type="client"
                                                            data-hover-entity-id="<?php echo (int) ($rep_profile['id'] ?? 0); ?>"
                                                        ><?php echo s((string) ($rep_profile['name'] ?? 'Representante')); ?></a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td data-grid-col="dni" data-core-list-column="dni" class="px-6 py-4 <?php echo !empty($clientsGridView['columns']['dni']) ? '' : 'hidden'; ?>">
                                    <span class="label-mono text-[9px] text-secondary">
                                        <?php echo s($client['dni'] ?? 'N/D'); ?>
                                    </span>
                                </td>
                                <td data-grid-col="contacto" data-core-list-column="contacto" class="px-6 py-4 <?php echo !empty($clientsGridView['columns']['contacto']) ? '' : 'hidden'; ?>">
                                    <?php if ($client_email !== ''): ?>
                                        <a href="mailto:<?php echo s($client_email); ?>" class="text-[11px] font-medium text-primary hover:text-tertiary transition-colors"><?php echo s($client_email); ?></a>
                                    <?php else: ?>
                                        <p class="text-[11px] font-medium text-primary">---</p>
                                    <?php endif; ?>
                                    <?php if ($client_phone !== '' && $client_phone_href !== ''): ?>
                                        <a href="tel:<?php echo s($client_phone_href); ?>" class="label-mono text-[9px] text-secondary hover:text-primary transition-colors"><?php echo s($client_phone); ?></a>
                                    <?php else: ?>
                                        <p class="label-mono text-[9px] text-secondary">---</p>
                                    <?php endif; ?>
                                    <div class="mt-2 space-y-1">
                                        <?php if ($portal_actions_enabled): ?>
                                            <p class="label-mono text-[8px] text-secondary">Login: <?php echo s($portal_login_email !== '' ? $portal_login_email : 'sin email'); ?></p>
                                            <p class="label-mono text-[8px] text-secondary">Último acceso: <?php echo s($portal_last_login_at !== '' ? $portal_last_login_at : 'sin acceso'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td data-grid-col="localizacion" data-core-list-column="localizacion" class="px-6 py-4 <?php echo !empty($clientsGridView['columns']['localizacion']) ? '' : 'hidden'; ?>">
                                    <button
                                        type="button"
                                        class="text-[11px] text-primary truncate max-w-[150px] text-left"
                                        data-inline-edit="1"
                                        data-field="city"
                                        data-value="<?php echo s((string) ($client['city'] ?? '')); ?>"
                                        title="Doble click para editar"
                                    ><?php echo s($client['city'] ?? '---'); ?></button>
                                    <button
                                        type="button"
                                        class="label-mono text-[9px] text-secondary uppercase text-left"
                                        data-inline-edit="1"
                                        data-field="province"
                                        data-value="<?php echo s((string) ($client['province'] ?? '')); ?>"
                                        title="Doble click para editar"
                                    ><?php echo s($client['province'] ?? '---'); ?></button>
                                </td>
                                <td data-grid-col="etiquetas" data-core-list-column="etiquetas" class="px-6 py-4 <?php echo !empty($clientsGridView['columns']['etiquetas']) ? '' : 'hidden'; ?>">
                                    <?php if (empty($client_tags)): ?>
                                        <span class="label-mono text-[9px] text-secondary">Sin etiquetas</span>
                                    <?php else: ?>
                                        <div class="flex flex-wrap gap-1">
                                            <?php foreach ($client_tags as $client_tag): ?>
                                                <?php $tag_id = (int) ($client_tag['id'] ?? 0); ?>
                                                <span class="inline-flex items-center rounded-md border" style="border-color: <?php echo s((string) ($client_tag['color'] ?? '#3B82F6')); ?>66;">
                                                <button
                                                    type="button"
                                                    data-client-tag-filter="<?php echo $tag_id; ?>"
                                                    class="px-2 py-0.5 label-mono text-[8px]"
                                                    style="background-color: <?php echo s((string) ($client_tag['color'] ?? '#3B82F6')); ?>1A; color: <?php echo s((string) ($client_tag['color'] ?? '#3B82F6')); ?>"
                                                ><?php echo s((string) ($client_tag['name'] ?? 'Tag')); ?></button>
                                                <?php if ((int) ($client_tag['assignment_id'] ?? 0) > 0): ?>
                                                    <button type="button" data-client-tag-remove="<?php echo (int) ($client_tag['assignment_id'] ?? 0); ?>" data-client-tag-id="<?php echo $tag_id; ?>" class="px-1 py-0.5 text-[9px]" style="color: <?php echo s((string) ($client_tag['color'] ?? '#3B82F6')); ?>">×</button>
                                                <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <button type="button" data-client-tag-assign-btn="<?php echo (int) $client['id']; ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?> mt-1" title="Asignar etiquetas">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.53 0 1.039.211 1.414.586l7 7a2 2 0 010 2.828l-5.586 5.586a2 2 0 01-2.828 0l-7-7A2 2 0 014 10V5a2 2 0 012-2h1z"></path></svg>
                                    </button>
                                </td>
                                <td data-grid-col="acciones" data-core-list-column="acciones" class="px-6 py-4 text-right <?php echo !empty($clientsGridView['columns']['acciones']) ? '' : 'hidden'; ?>">
                                    <div class="space-y-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                        <div class="flex items-center justify-end gap-2">
                                            <button
                                                type="button"
                                                data-core-media-picker-open="1"
                                                data-core-media-entity-type="client"
                                                data-core-media-entity-id="<?php echo (int) $client['id']; ?>"
                                                data-core-media-target-label="Archivos de <?php echo s((string) ($client['name'] ?? 'Cliente')); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Medios"
                                                aria-label="Abrir medios del cliente"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21.44 11.05 12.25 20.24a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 115.66 5.66l-9.2 9.19a2 2 0 11-2.83-2.83l8.49-8.48"></path></svg>
                                            </button>
                                            <button
                                                type="button"
                                                data-client-action="view"
                                                data-id="<?php echo (int) $client['id']; ?>"
                                                data-name="<?php echo s($client['name']); ?>"
                                                data-first-name="<?php echo s((string) ($client['first_name'] ?? '')); ?>"
                                                data-last-name1="<?php echo s((string) ($client['last_name1'] ?? '')); ?>"
                                                data-last-name2="<?php echo s((string) ($client['last_name2'] ?? '')); ?>"
                                                data-birth-date="<?php echo s((string) ($client['birth_date'] ?? '')); ?>"
                                                data-client-type="<?php echo s($client_type); ?>"
                                                data-dni="<?php echo s($client['dni']); ?>"
                                                data-document-type="<?php echo s((string) ($client['document_type'] ?? '')); ?>"
                                                data-nationality="<?php echo s((string) ($client['nationality'] ?? '')); ?>"
                                                data-iban="<?php echo s((string) ($client['iban'] ?? '')); ?>"
                                                data-email="<?php echo s($client['email']); ?>"
                                                data-phone="<?php echo s($client['phone']); ?>"
                                                data-address="<?php echo s($client['address']); ?>"
                                                data-zip-code="<?php echo s($client['zip_code']); ?>"
                                                data-city="<?php echo s($client['city']); ?>"
                                                data-province="<?php echo s($client['province']); ?>"
                                                data-country="<?php echo s((string) ($client['country'] ?? 'España')); ?>"
                                                data-latitude="<?php echo s((string) ($client['latitude'] ?? '')); ?>"
                                                data-longitude="<?php echo s((string) ($client['longitude'] ?? '')); ?>"
                                                data-created-at="<?php echo s($client['created_at']); ?>"
                                                data-avatar-style="<?php echo s((string) ($client['avatar_style'] ?? 'initials')); ?>"
                                                data-representative-ids="<?php echo s(implode(',', array_map('strval', $rep_ids))); ?>"
                                                data-representative-names="<?php echo s(implode(', ', $rep_names)); ?>"
                                                data-custom-fields="<?php echo s($client_custom_values_json); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Ver Detalles"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                            </button>
                                            <button
                                                type="button"
                                                data-client-action="edit"
                                                data-id="<?php echo (int) $client['id']; ?>"
                                                data-name="<?php echo s($client['name']); ?>"
                                                data-first-name="<?php echo s((string) ($client['first_name'] ?? '')); ?>"
                                                data-last-name1="<?php echo s((string) ($client['last_name1'] ?? '')); ?>"
                                                data-last-name2="<?php echo s((string) ($client['last_name2'] ?? '')); ?>"
                                                data-birth-date="<?php echo s((string) ($client['birth_date'] ?? '')); ?>"
                                                data-client-type="<?php echo s($client_type); ?>"
                                                data-dni="<?php echo s($client['dni']); ?>"
                                                data-document-type="<?php echo s((string) ($client['document_type'] ?? '')); ?>"
                                                data-nationality="<?php echo s((string) ($client['nationality'] ?? '')); ?>"
                                                data-iban="<?php echo s((string) ($client['iban'] ?? '')); ?>"
                                                data-email="<?php echo s($client['email']); ?>"
                                                data-phone="<?php echo s($client['phone']); ?>"
                                                data-address="<?php echo s($client['address']); ?>"
                                                data-zip-code="<?php echo s($client['zip_code']); ?>"
                                                data-city="<?php echo s($client['city']); ?>"
                                                data-province="<?php echo s($client['province']); ?>"
                                                data-country="<?php echo s((string) ($client['country'] ?? 'España')); ?>"
                                                data-latitude="<?php echo s((string) ($client['latitude'] ?? '')); ?>"
                                                data-longitude="<?php echo s((string) ($client['longitude'] ?? '')); ?>"
                                                data-created-at="<?php echo s($client['created_at']); ?>"
                                                data-representative-ids="<?php echo s(implode(',', array_map('strval', $rep_ids))); ?>"
                                                data-representative-names="<?php echo s(implode(', ', $rep_names)); ?>"
                                                data-custom-fields="<?php echo s($client_custom_values_json); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Editar"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                            </button>
                                            <form
                                                data-client-delete-form="1"
                                                method="post"
                                                action="router.php?view=clientes&action=delete"
                                                class="inline"
                                            >
                                                <input type="hidden" name="id" value="<?php echo (int) $client['id']; ?>">
                                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                </button>
                                            </form>
                                        </div>
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <?php if ($portal_impersonation_enabled): ?>
                                                <a
                                                    href="<?php echo s(app_path('portal_impersonate.php?client_id=' . (int) $client['id'])); ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                    title="Impersonar cliente en el portal"
                                                    class="w-8 h-8 inline-flex items-center justify-center rounded-md border border-tertiary/30 text-tertiary hover:bg-tertiary/10 transition-colors"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12H3m0 0l4-4m-4 4l4 4m5-9V5a2 2 0 012-2h5a2 2 0 012 2v14a2 2 0 01-2 2h-5a2 2 0 01-2-2v-2"></path></svg>
                                                </a>
                                            <?php else: ?>
                                                <button type="button" disabled title="No hay una cuenta de portal disponible para impersonar" class="<?php echo ui_button_classes('secondary', 'sm', true); ?> opacity-40 cursor-not-allowed">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12H3m0 0l4-4m-4 4l4 4m5-9V5a2 2 0 012-2h5a2 2 0 012 2v14a2 2 0 01-2 2h-5a2 2 0 01-2-2v-2"></path></svg>
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($client_type !== 'empresa'): ?>
                                                <form hx-post="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=<?php echo (int) $page; ?>&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>&action=send_portal_reset_email" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex">
                                                    <input type="hidden" name="client_id" value="<?php echo (int) $client['id']; ?>">
                                                    <button type="submit" title="Enviar enlace de recuperación" <?php echo ($portal_actions_enabled && $portal_has_valid_email && $portal_is_active) ? '' : 'disabled'; ?> class="w-8 h-8 inline-flex items-center justify-center rounded-md border border-tertiary/30 text-tertiary <?php echo ($portal_actions_enabled && $portal_has_valid_email && $portal_is_active) ? 'hover:bg-tertiary/10' : 'opacity-40 cursor-not-allowed'; ?>">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l9 6 9-6m-18 8h18a2 2 0 002-2V8a2 2 0 00-2-2H3a2 2 0 00-2 2v6a2 2 0 002 2z"></path></svg>
                                                    </button>
                                                </form>
                                                <button
                                                    type="button"
                                                    title="Restablecer contraseña manual"
                                                    data-portal-password-trigger
                                                    data-client-id="<?php echo (int) $client['id']; ?>"
                                                    data-client-name="<?php echo s((string) ($client['name'] ?? 'Cliente')); ?>"
                                                    data-action-url="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&page=<?php echo (int) $page; ?>&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>&action=reset_portal_password_manual"
                                                    <?php echo ($portal_actions_enabled && $portal_has_account) ? '' : 'disabled'; ?>
                                                    class="w-8 h-8 inline-flex items-center justify-center rounded-md border border-secondary/20 text-primary hover:bg-neutral <?php echo ($portal_actions_enabled && $portal_has_account) ? '' : 'opacity-40 cursor-not-allowed'; ?>"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a3 3 0 00-6 0v2m6 0H9m6 0h1a2 2 0 012 2v6a2 2 0 01-2 2H8a2 2 0 01-2-2v-6a2 2 0 012-2h1"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 13v3m0 0h.01"></path></svg>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div id="clients-grid-empty-by-columns" class="hidden px-6 py-8 text-center border-t border-secondary/10">
            <?php
            $coreState = [
                'kind' => 'no_results',
                'tone' => 'neutral',
                'message' => 'No hay registros visibles con los filtros de columnas.',
                'region' => 'inline',
                'class' => 'core-state--compact',
            ];
            include __DIR__ . '/../core_state.php';
            unset($coreState);
            ?>
        </div>
    </div>

    <div class="mt-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <p id="clients-count-summary" class="label-mono text-[10px] text-secondary">
            Mostrando <span id="clients-count-visible"><?php echo count($clients); ?></span> de <span id="clients-count-total"><?php echo (int) $total_clients; ?></span> clientes
            <?php if (!$show_all): ?>
                <?php if ($cursor_mode): ?>
                    · Modo cursor
                <?php else: ?>
                    · Página <?php echo (int) $page; ?> de <?php echo (int) $total_pages; ?>
                <?php endif; ?>
            <?php endif; ?>
        </p>
        <div class="flex items-center gap-2">
            <label class="label-mono text-[10px] text-secondary">Por página</label>
            <select
                data-core-select
                data-core-select-search="false"
                data-core-select-placeholder="Por página"
                class="<?php echo ui_field_classes('select', 'sm', 'auto'); ?>"
                hx-get="router.php?view=clientes&modo=lista"
                hx-target="#main-content"
                hx-trigger="change"
                hx-include="#clients-search-input, #clients-filter-state"
                hx-vals='{"page":"1"}'
                name="per_page"
            >
                <option value="50" <?php echo $per_page_value === '50' ? 'selected' : ''; ?>>50</option>
                <option value="100" <?php echo $per_page_value === '100' ? 'selected' : ''; ?>>100</option>
                <option value="all" <?php echo $per_page_value === 'all' ? 'selected' : ''; ?>>Todo</option>
            </select>
            <button
                <?php echo ($has_prev_cursor || (!$cursor_mode && $has_prev_page)) ? '' : 'disabled'; ?>
                hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&<?php echo $cursor_mode ? ('cursor=' . urlencode($cursor_prev) . '&cursor_dir=prev') : ('page=' . (int) $prev_page); ?>&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>"
                hx-target="#main-content"
                class="border-secondary/20 <?php echo ($has_prev_cursor || (!$cursor_mode && $has_prev_page)) ? 'text-primary hover:text-tertiary' : 'text-secondary/40'; ?>"
            >Anterior</button>
            <button
                <?php echo ($has_next_cursor || (!$cursor_mode && $has_next_page)) ? '' : 'disabled'; ?>
                hx-get="router.php?view=clientes&modo=lista&search=<?php echo $query_search; ?>&per_page=<?php echo $query_per_page; ?>&cursor=<?php echo urlencode($cursor_next); ?>&cursor_dir=next&client_type=<?php echo $query_client_type; ?>&tag_id=<?php echo $query_tag_id; ?>&insight=<?php echo $query_insight; ?>"
                hx-target="#main-content"
                class="border-secondary/20 <?php echo ($has_next_cursor || (!$cursor_mode && $has_next_page)) ? 'text-primary hover:text-tertiary' : 'text-secondary/40'; ?>"
            >Siguiente</button>
        </div>
    </div>

    <div id="portal-password-modal" class="hidden fixed inset-0 z-[80]">
        <div id="portal-password-backdrop" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
        <div class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="w-full max-w-none sm:max-w-md h-[100dvh] sm:h-auto bg-surface border border-secondary/20 rounded-none sm:rounded-lg shadow-xl overflow-hidden">
                <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                    <h3 class="text-lg font-display font-bold tracking-tight text-primary uppercase">Restablecer Clave Portal</h3>
                    <button type="button" id="portal-password-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <form id="portal-password-form" hx-post="" hx-target="#main-content" hx-swap="innerHTML" class="p-6 space-y-4 h-[calc(100dvh-73px)] sm:h-auto overflow-auto">
                    <input type="hidden" name="client_id" id="portal-password-client-id" value="">
                    <p class="label-mono text-[10px] text-secondary">Cliente: <span id="portal-password-client-name" class="text-primary">---</span></p>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-2">Nueva clave portal</label>
                        <input id="portal-password-new-password" type="password" name="new_password" minlength="8" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" id="portal-password-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="client-contextual-response-sink" hidden aria-hidden="true"></div>
    <div id="client-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide core-pines-modal--commercial">
        <datalist id="client-address-suggestions">
            <?php foreach ($address_suggestions as $address_suggestion): ?>
                <option value="<?php echo s((string) ($address_suggestion['address'] ?? '')); ?>" label="<?php echo s((string) ($address_suggestion['display'] ?? '')); ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <script id="client-address-autofill-data" type="application/json"><?php
            echo (string) json_encode(
                $address_autofill_index,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );
        ?></script>
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="client-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Clientes · Ficha comercial</p>
                        <h3 id="client-modal-title" class="core-pines-modal__title text-balance">Cliente</h3>
                        <p class="core-pines-modal__description text-pretty">Datos comerciales y acceso al portal en un único flujo.</p>
                    </div>
                    <button type="button" id="client-modal-close" data-core-pines-modal-close="1" aria-label="Cerrar cliente" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-tertiary/40">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </header>

                <div id="client-form-wrap" class="core-pines-modal__content">
                    <form id="client-modal-form" data-core-select-engine="native" hx-post="router.php?view=clientes&action=create" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" enctype="multipart/form-data" hx-disabled-elt="#client-submit-button" hx-indicator="#client-submit-button" class="core-pines-modal__form">
                        <div class="core-pines-modal__body grid-cols-1 md:grid-cols-2 min-w-0 overflow-y-auto overscroll-contain">
                        <input type="hidden" name="id" id="client-id">
                        <div id="client-modal-feedback" data-action-feedback="1" role="status" hidden class="md:col-span-2 rounded-md border px-3 py-2 text-sm"></div>

                        <div class="core-pines-modal__section-heading md:col-span-2">
                            <span class="text-sm font-semibold text-primary">Datos del cliente</span>
                            <span class="h-px flex-1 bg-secondary/10"></span>
                        </div>
                        <div class="core-pines-modal__field min-w-0 md:col-span-2">
                            <?php
                            $commercialIdentityPickerIdPrefix = 'client-avatar-style';
                            $commercialIdentityPickerSelectedStyle = 'initials';
                            $commercialIdentityPickerPreviewSeed = 'nuevo-cliente';
                            include __DIR__ . '/../commercial_identity_picker.php';
                            unset($commercialIdentityPickerIdPrefix, $commercialIdentityPickerSelectedStyle, $commercialIdentityPickerPreviewSeed);
                            ?>
                        </div>
                        <div class="core-pines-modal__field min-w-0 md:col-span-2 core-filepond-compact">
                            <label for="client-avatar-file">Foto privada</label>
                            <input id="client-avatar-file" type="file" name="avatar_file" accept="image/jpeg,image/png,image/gif,image/webp" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="5MB" data-core-filepond-label-idle="Arrastra una foto o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" class="core-pines-modal__input <?php echo ui_field_classes('file'); ?>">
                            <p class="core-pines-modal__help">Máximo 5 MB. Las fotos de más de 900 KB se optimizan al guardar.</p>
                        </div>
                        <div class="core-pines-modal__field md:col-span-2 min-w-0">
                            <label for="client-type">Tipo de cliente</label>
                            <select id="client-type" name="client_type" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>" data-core-select data-core-select-engine="native">
                                <option value="persona">Persona</option>
                                <option value="autonomo">Autónomo</option>
                                <option value="empresa">Empresa</option>
                            </select>
                        </div>

                        <div id="client-first-name-wrap" class="core-pines-modal__field min-w-0">
                            <label for="client-first-name">Nombre</label>
                            <input id="client-first-name" type="text" name="first_name" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="given-name">
                        </div>
                        <div id="client-last-name1-wrap" class="core-pines-modal__field min-w-0">
                            <label for="client-last-name1">Primer apellido</label>
                            <input id="client-last-name1" type="text" name="last_name1" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="family-name">
                        </div>
                        <div id="client-last-name2-wrap" class="core-pines-modal__field min-w-0">
                            <label for="client-last-name2">Segundo apellido</label>
                            <input id="client-last-name2" type="text" name="last_name2" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="additional-name">
                        </div>
                        <div id="client-birth-date-wrap" class="core-pines-modal__field min-w-0">
                            <label for="client-birth-date">Fecha de nacimiento</label>
                            <input id="client-birth-date" type="text" name="birth_date" data-core-datepicker data-core-datepicker-placeholder="Selecciona fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div id="client-name-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden>
                            <label id="client-name-label" for="client-name">Nombre completo</label>
                            <input id="client-name" type="text" name="name" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="organization">
                        </div>

                        <div id="client-representatives-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden>
                            <div class="flex items-center justify-between mb-2">
                                <label for="client-representative-tags">Representantes</label>
                                <button type="button" id="client-representative-quick-add" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">+</button>
                            </div>
                            <input id="client-representative-tags" type="text" placeholder="Buscar por nombre o correo..." class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="off">
                            <select id="client-representative-ids" name="representative_ids[]" multiple class="hidden" aria-hidden="true" tabindex="-1">
                                <?php foreach ($representative_options as $representative_option): ?>
                                    <option
                                        value="<?php echo (int) ($representative_option['id'] ?? 0); ?>"
                                        data-name="<?php echo s((string) ($representative_option['name'] ?? '')); ?>"
                                        data-email="<?php echo s((string) ($representative_option['email'] ?? '')); ?>"
                                    >
                                        <?php echo s((string) ($representative_option['name'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="mt-1.5 text-[11px] text-secondary">Escribe para buscar y añade uno o varios clientes persona.</p>
                        </div>

                        <div class="core-pines-modal__section-heading md:col-span-2">
                            <span class="text-sm font-semibold text-primary">Identificación</span>
                            <span class="h-px flex-1 bg-secondary/10"></span>
                        </div>
                        <div class="core-pines-modal__field min-w-0" data-identity-document-type-field="1">
                            <label for="client-document-type">Tipo de documento</label>
                            <select id="client-document-type" name="document_type" data-core-select data-core-select-engine="native" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <option value="">Seleccionar…</option>
                                <option value="dni">DNI</option>
                                <option value="nie">NIE</option>
                                <option value="passport">Pasaporte</option>
                                <option value="cif">CIF</option>
                            </select>
                        </div>
                        <div class="core-pines-modal__field min-w-0">
                            <label id="client-dni-label" for="client-dni">DNI/NIF</label>
                            <input id="client-dni" type="text" name="dni" data-core-mask="dni_nie" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="off">
                        </div>
                        <div class="core-pines-modal__field min-w-0" data-identity-nationality-field="1" hidden>
                            <label for="client-nationality">Nacionalidad</label>
                            <input id="client-nationality" type="text" name="nationality" autocomplete="country-name" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field min-w-0">
                            <label for="client-iban">IBAN habitual <span class="font-normal text-secondary">(opcional)</span></label>
                            <input id="client-iban" type="text" name="iban" autocomplete="off" data-core-mask="iban" aria-describedby="client-iban-help" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="ES00 0000 0000 0000 0000 0000">
                            <p id="client-iban-help" class="core-pines-modal__help">Déjalo vacío si todavía no dispones de la cuenta.</p>
                        </div>

                        <div class="core-pines-modal__section-heading md:col-span-2">
                            <span class="text-sm font-semibold text-primary">Contacto y acceso</span>
                            <span class="h-px flex-1 bg-secondary/10"></span>
                        </div>

                        <div class="core-pines-modal__field min-w-0">
                            <label for="client-phone">Teléfono</label>
                            <input id="client-phone" type="tel" name="phone" data-core-mask="phone_es" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="tel">
                        </div>

                        <div class="core-pines-modal__field min-w-0">
                            <label for="client-email">Correo electrónico <span class="text-tertiary">*</span></label>
                            <input id="client-email" type="email" name="email" required autocomplete="email" data-core-mask="email_sanitize" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>

                        <div id="client-portal-wrap" class="core-pines-modal__field md:col-span-2 min-w-0">
                            <label id="client-portal-password-label" for="client-portal-password">Contraseña de acceso <span class="text-tertiary">*</span></label>
                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <input type="password" id="client-portal-password" name="portal_password" minlength="8" required autocomplete="new-password" placeholder="Mínimo 8 caracteres" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?> pr-10">
                                    <button type="button" id="client-toggle-password" aria-label="Mostrar contraseña" class="absolute inset-y-0 right-0 w-10 inline-flex items-center justify-center text-secondary hover:text-primary transition-colors">
                                        <i data-lucide="eye" class="w-4 h-4"></i>
                                    </button>
                                </div>
                                <button type="button" id="client-generate-password" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Generar</button>
                            </div>
                            <p class="mt-1.5 text-[11px] text-secondary">El correo electrónico será el usuario del portal.</p>
                        </div>

                        <div id="client-location-heading" class="core-pines-modal__section-heading md:col-span-2">
                            <span class="text-sm font-semibold text-primary">Dirección</span>
                            <span class="h-px flex-1 bg-secondary/10"></span>
                        </div>
                        <div class="core-pines-modal__field md:col-span-2 min-w-0">
                            <label for="client-address">Dirección</label>
                            <input id="client-address" type="text" name="address" list="client-address-suggestions" autocomplete="street-address" data-address-autocomplete="1" data-addr-zip-target="#client-zip-code" data-addr-city-target="#client-city" data-addr-province-target="#client-province" data-addr-lat-target="#client-latitude" data-addr-lon-target="#client-longitude" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                            <input id="client-latitude" type="hidden" name="latitude">
                            <input id="client-longitude" type="hidden" name="longitude">
                        </div>

                        <div class="core-pines-modal__field min-w-0">
                            <label for="client-zip-code">Código Postal</label>
                            <input id="client-zip-code" type="text" name="zip_code" data-core-mask="postal_es" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="postal-code">
                        </div>

                        <div class="core-pines-modal__field min-w-0">
                            <label for="client-city">Ciudad</label>
                            <input id="client-city" type="text" name="city" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="address-level2">
                        </div>

                        <div class="core-pines-modal__field md:col-span-2 min-w-0">
                            <label for="client-province">Provincia</label>
                            <input id="client-province" type="text" name="province" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="address-level1">
                        </div>

                        <div class="core-pines-modal__field min-w-0">
                            <label for="client-country">País</label>
                            <input id="client-country" type="text" name="country" value="España" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" autocomplete="country-name">
                        </div>

                        <?php if (!empty($client_custom_groups)): ?>
                            <?php
                            /*
                             * Mismo criterio que en el modal de prospecto: un
                             * encabezado por seccion, y SOLO si hay mas de una. Con
                             * todo en `general` el marcado sale identico al de antes.
                             */
                            $clientCustomMultiSection = count($client_custom_groups) > 1;
                            ?>
                            <?php foreach ($client_custom_groups as $client_custom_group): ?>
                                <?php
                                $clientGroupRendered = array_values(array_filter(
                                    $client_custom_group['definitions'],
                                    static fn (array $definition): bool => $client_custom_field_identity_kind($definition) === ''
                                ));
                                ?>
                                <?php if ($clientGroupRendered === []) { continue; } ?>
                                <?php if ($clientCustomMultiSection): ?>
                                    <div class="core-pines-modal__section-heading md:col-span-2">
                                        <span class="text-sm font-semibold text-primary"><?php echo s((string) $client_custom_group['label']); ?></span>
                                        <span class="h-px flex-1 bg-secondary/10"></span>
                                    </div>
                                <?php endif; ?>
                                <?php foreach ($clientGroupRendered as $custom_def): ?>
                                    <?php $render_client_custom_field($custom_def); ?>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <?php
                        if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
                            $gestor_modulos->do_hook('client.form.fields', 'modal', 0, null);
                        }
                        ?>

                        <label id="client-silent-registration-wrap" class="md:col-span-2 inline-flex items-start gap-2.5 py-1 text-primary cursor-pointer">
                            <input type="checkbox" name="portal_skip_welcome_email" value="1" class="mt-0.5 <?php echo ui_field_classes('choice'); ?>">
                            <span>
                                <span class="block text-xs font-medium">No enviar email de bienvenida</span>
                                <span class="block mt-0.5 text-[11px] text-secondary">El cliente se creará con acceso, pero sin notificación por correo.</span>
                            </span>
                        </label>

                        <div class="core-pines-modal__field md:col-span-2 min-w-0" id="client-created-at-wrap" hidden>
                            <label for="client-created-at">Fecha de registro</label>
                            <input id="client-created-at" type="text" readonly class="core-pines-modal__input <?php echo ui_field_classes('text'); ?> text-secondary">
                        </div>

                        </div>
                        <div class="core-pines-modal__footer">
                            <button type="button" id="client-modal-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                            <button type="submit" id="client-submit-button" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>" aria-live="polite">
                                <span data-core-pines-submit-idle>Guardar</span>
                                <span data-core-pines-submit-pending>
                                    <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><path d="M21 12a9 9 0 0 0-9-9"></path></svg>
                                    Guardando…
                                </span>
                            </button>
                        </div>
                    </form>
                </div>

                <div id="client-profile-wrap" class="core-pines-modal__body space-y-4" hidden>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">Tipo</p>
                            <p id="profile-client-type" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Nombre</p>
                            <p id="profile-name" class="text-sm font-semibold text-primary">---</p>
                        </div>
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">NIF</p>
                            <p id="profile-dni" class="text-sm text-primary">---</p>
                        </div>
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">Teléfono</p>
                            <p id="profile-phone" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Correo electrónico</p>
                            <p id="profile-email" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Dirección</p>
                            <p id="profile-address" class="text-sm text-primary">---</p>
                        </div>
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">Código Postal</p>
                            <p id="profile-zip-code" class="text-sm text-primary">---</p>
                        </div>
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">Ciudad</p>
                            <p id="profile-city" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Provincia</p>
                            <p id="profile-province" class="text-sm text-primary">---</p>
                        </div>
                        <div>
                            <p class="label-mono text-[10px] text-secondary mb-1">País</p>
                            <p id="profile-country" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Fecha de registro</p>
                            <p id="profile-created-at" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Representantes</p>
                            <p id="profile-representatives" class="text-sm text-primary">---</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Campos personalizados</p>
                            <div id="profile-custom-fields" class="space-y-1 text-sm text-primary">
                                <p class="text-secondary">---</p>
                            </div>
                        </div>
                    </div>
                    <div class="core-pines-modal__footer -mx-6 -mb-6">
                        <button type="button" id="client-profile-open-full" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Ver completo</button>
                        <button type="button" id="client-profile-close" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cerrar</button>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <div id="client-quick-representative-modal" class="fixed inset-0 z-[120] hidden items-end sm:items-center justify-center">
        <div id="client-quick-representative-backdrop" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
        <div class="absolute inset-0 flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="w-full max-w-none sm:max-w-2xl h-[100dvh] sm:h-auto rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-secondary/10">
                    <h3 class="text-lg font-display font-bold uppercase tracking-tight text-primary">Nuevo representante</h3>
                    <button type="button" id="client-quick-representative-close" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">×</button>
                </div>
                <div id="client-quick-representative-form" class="p-5 grid grid-cols-1 md:grid-cols-2 gap-3 h-[calc(100dvh-73px)] sm:h-auto overflow-auto">
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-2">Tipo</label>
                        <select name="client_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="persona">Persona</option>
                            <option value="autonomo">Autónomo</option>
                        </select>
                    </div>
                    <div><label class="label-mono text-[10px] text-secondary block mb-2">Nombre</label><input type="text" name="first_name" class="<?php echo ui_field_classes('text'); ?>"></div>
                    <div><label class="label-mono text-[10px] text-secondary block mb-2">Primer apellido</label><input type="text" name="last_name1" class="<?php echo ui_field_classes('text'); ?>"></div>
                    <div><label class="label-mono text-[10px] text-secondary block mb-2">Segundo apellido</label><input type="text" name="last_name2" class="<?php echo ui_field_classes('text'); ?>"></div>
                    <div><label class="label-mono text-[10px] text-secondary block mb-2">NIF</label><input type="text" name="dni" class="<?php echo ui_field_classes('text'); ?>"></div>
                    <div><label class="label-mono text-[10px] text-secondary block mb-2">Teléfono</label><input type="text" name="phone" class="<?php echo ui_field_classes('text'); ?>"></div>
                    <div><label class="label-mono text-[10px] text-secondary block mb-2">Email</label><input type="email" name="email" class="<?php echo ui_field_classes('text'); ?>"></div>
                    <div id="client-quick-representative-feedback" class="md:col-span-2 hidden text-xs px-3 py-2 rounded border"></div>
                    <div class="md:col-span-2 flex justify-end gap-2 pt-1">
                        <button type="button" id="client-quick-representative-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="button" id="client-quick-representative-submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Crear y asignar</button>
                    </div>
                </div>
            </div>
        </div>
    </div></div>
</div>

<?php include __DIR__ . '/../media_picker_modal.php'; ?>

<script>
(function () {
    const modal = document.getElementById('client-modal');
    if (!modal) return;

    const modalTitle = document.getElementById('client-modal-title');
    const modalForm = document.getElementById('client-modal-form');
    const createButton = document.getElementById('client-open-create');
    const contextualCreate = <?php echo $clientContextualCreate ? 'true' : 'false'; ?>;
    const clientCreateActionUrl = <?php echo json_encode($clientCreateActionUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const contextualFeedback = document.getElementById('client-modal-feedback');
    const initialOpenEditId = <?php echo (int) ($_GET['open_edit'] ?? 0); ?>;
    const initialOpenCreate = <?php echo !empty($_GET['open_create']) ? 'true' : 'false'; ?>;
    const formWrap = document.getElementById('client-form-wrap');
    const profileWrap = document.getElementById('client-profile-wrap');
    const submitButton = document.getElementById('client-submit-button');
    const createdAtWrap = document.getElementById('client-created-at-wrap');
    const representativesWrap = document.getElementById('client-representatives-wrap');
    const firstNameWrap = document.getElementById('client-first-name-wrap');
    const lastName1Wrap = document.getElementById('client-last-name1-wrap');
    const lastName2Wrap = document.getElementById('client-last-name2-wrap');
    const birthDateWrap = document.getElementById('client-birth-date-wrap');
    const nameLabel = document.getElementById('client-name-label');
    const dniLabel = document.getElementById('client-dni-label');
    const repQuickAddBtn = document.getElementById('client-representative-quick-add');
    const repQuickModal = document.getElementById('client-quick-representative-modal');
    const repQuickClose = document.getElementById('client-quick-representative-close');
    const repQuickCancel = document.getElementById('client-quick-representative-cancel');
    const repQuickBackdrop = document.getElementById('client-quick-representative-backdrop');
    const repQuickForm = document.getElementById('client-quick-representative-form');
    const repQuickSubmit = document.getElementById('client-quick-representative-submit');
    const repQuickFeedback = document.getElementById('client-quick-representative-feedback');
    const openFullButton = document.getElementById('client-profile-open-full');
    const tagsManagerWrap = document.getElementById('clients-tags-manager-wrap');
    const tagsManagerButton = document.getElementById('clients-tags-manager-button');
    const tagsManagerModal = document.getElementById('clients-tags-modal');
    const tagsManagerClose = document.getElementById('clients-tags-modal-close');
    const tagsCreateForm = document.getElementById('clients-tags-create-form');
    const tagsList = document.getElementById('clients-tags-modal-list');
    const advancedToggleButton = document.getElementById('clients-advanced-toggle');
    const bulkPanel = document.getElementById('clients-bulk-panel');
    const bulkCols = document.querySelectorAll('.bulk-advanced-col');
    const bulkIds = document.querySelectorAll('.bulk-advanced-id');
    const bulkCheckboxes = Array.from(document.querySelectorAll('.clients-bulk-checkbox'));
    const bulkSelectAll = document.getElementById('clients-bulk-select-all');
    const bulkSelectedCount = document.getElementById('clients-bulk-selected-count');
    const bulkIdsAssign = document.getElementById('clients-bulk-ids-assign');
    const bulkIdsDelete = document.getElementById('clients-bulk-ids-delete');
    const gridSortSelect = document.getElementById('clients-grid-sort');
    const gridRoot = document.querySelector('[data-core-list="clientes"]');
    const gridColumnsBtn = document.getElementById('clients-grid-columns');
    const gridColumnsPanel = document.getElementById('clients-columns-panel');
    const gridBody = document.getElementById('clients-grid-body');
    const gridColToggles = Array.from(document.querySelectorAll('#clients-columns-panel [data-col-toggle]'));
    const gridFilterToggles = Array.from(document.querySelectorAll('#clients-columns-panel [data-grid-filter-toggle]'));
    const resetViewBtn = document.getElementById('clients-reset-view');
    const activeTagFiltersWrap = document.getElementById('clients-active-tag-filters');
    const gridViewSettingKey = 'clients_grid_view_v1';
    const selectedTagFilterIds = new Set();
    let gridPrefSaveTimer = null;
    const postClientAction = async (action, payload) => {
        const fd = new FormData();
        Object.keys(payload || {}).forEach((key) => fd.append(key, String(payload[key] ?? '')));
        const response = await fetch(`router.php?view=clientes&action=${encodeURIComponent(action)}&ajax=1`, { method: 'POST', body: fd });
        const result = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida' }));
        if (!result || result.ok !== true) {
            throw new Error(result?.error || 'Operación fallida');
        }
        return result;
    };
    const refreshClientsList = () => {
        if (window.htmx) {
            window.htmx.ajax('GET', window.location.href.includes('router.php?') ? window.location.href : 'router.php?view=clientes&modo=lista', { target: '#main-content', swap: 'innerHTML' });
        } else {
            window.location.href = 'admin.php?view=clientes&modo=lista';
        }
    };
    let tagsCatalog = <?php echo json_encode(array_values(array_map(static function (array $tag): array { return ['id' => (int) ($tag['id'] ?? 0), 'name' => (string) ($tag['name'] ?? ''), 'color' => (string) ($tag['color'] ?? '#3B82F6'), 'usage_total' => (int) ($tag['usage_total'] ?? 0)]; }, $filter_tag_options)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    const renderTagsManagerList = () => {
        if (!tagsList) return;
        tagsList.innerHTML = '';
        if (!Array.isArray(tagsCatalog) || tagsCatalog.length === 0) {
            const p = document.createElement('p');
            p.className = 'label-mono text-[10px] text-secondary';
            p.textContent = 'No hay etiquetas creadas.';
            tagsList.appendChild(p);
            return;
        }
        tagsCatalog.forEach((tag) => {
            const id = Number(tag.id || 0);
            if (!id) return;
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2';
            row.innerHTML = `<input type="text" value="${String(tag.name || '').replace(/"/g,'&quot;')}" data-tag-name class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> flex-1"><input type="color" value="${String(tag.color || '#3B82F6')}" data-tag-color class="<?php echo ui_field_classes('color', 'sm', 'auto'); ?> w-16"><button type="button" data-tag-save class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Guardar</button><button type="button" data-tag-delete class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>`;
            row.querySelector('[data-tag-save]')?.addEventListener('click', async () => {
                const name = String(row.querySelector('[data-tag-name]')?.value || '').trim();
                const color = String(row.querySelector('[data-tag-color]')?.value || '#3B82F6');
                if (!name) return;
                try {
                    await postClientAction('update_tag', { id, name, color });
                    tag.name = name;
                    tag.color = color;
                } catch (error) {
                    alert(error?.message || 'No se pudo actualizar la etiqueta.');
                }
            });
            row.querySelector('[data-tag-delete]')?.addEventListener('click', async () => {
                if (!confirm('¿Eliminar etiqueta?')) return;
                try {
                    await postClientAction('delete_tag', { tag_id: id });
                    tagsCatalog = tagsCatalog.filter((it) => Number(it.id || 0) !== id);
                    renderTagsManagerList();
                } catch (error) {
                    alert(error?.message || 'No se pudo eliminar la etiqueta.');
                }
            });
            tagsList.appendChild(row);
        });
    };
    const closeTagsManager = () => {
        if (tagsManagerModal) {
            tagsManagerModal.classList.add('hidden');
            tagsManagerModal.classList.remove('flex');
        }
    };
    const openTagsManager = () => {
        if (tagsManagerModal) {
            renderTagsManagerList();
            tagsManagerModal.classList.remove('hidden');
            tagsManagerModal.classList.add('flex');
        }
    };
    if (tagsManagerButton && tagsManagerModal && tagsManagerWrap) {
        tagsManagerButton.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            openTagsManager();
        });
        tagsManagerClose?.addEventListener('click', closeTagsManager);
        tagsManagerModal.addEventListener('click', (event) => {
            if (event.target === tagsManagerModal) closeTagsManager();
        });
    }
    tagsCreateForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const name = String(form.querySelector('input[name="name"]')?.value || '').trim();
        const color = String(form.querySelector('input[name="color"]')?.value || '#3B82F6');
        if (!name) return;
        try {
            await postClientAction('create_tag', { name, color });
            tagsCatalog.push({ id: 0, name, color, usage_total: 0 });
            if (window.htmx) {
                window.htmx.ajax('GET', window.location.href.includes('router.php?') ? window.location.href : 'router.php?view=clientes&modo=lista', { target: '#main-content', swap: 'innerHTML' });
            } else {
                window.location.href = 'admin.php?view=clientes&modo=lista';
            }
        } catch (error) {
            alert(error?.message || 'No se pudo crear la etiqueta.');
        }
    });

    let advancedMode = false;
    const syncBulkSelection = () => {
        const selectedIds = bulkCheckboxes
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => String(checkbox.value));
        const csv = selectedIds.join(',');
        if (bulkIdsAssign) bulkIdsAssign.value = csv;
        if (bulkIdsDelete) bulkIdsDelete.value = csv;
        if (bulkSelectedCount) bulkSelectedCount.textContent = String(selectedIds.length);
        if (bulkSelectAll) {
            bulkSelectAll.checked = bulkCheckboxes.length > 0 && selectedIds.length === bulkCheckboxes.length;
        }
    };
    const setAdvancedMode = (enabled) => {
        advancedMode = enabled;
        bulkCols.forEach((col) => col.classList.toggle('hidden', !enabled));
        bulkIds.forEach((idEl) => idEl.classList.toggle('hidden', !enabled));
        if (bulkPanel) {
            bulkPanel.classList.toggle('hidden', !enabled);
        }
        if (advancedToggleButton) {
            // El estado es el atributo; la piel la pone `.ui-selectable--toggle`.
            advancedToggleButton.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        }
        if (!enabled) {
            bulkCheckboxes.forEach((checkbox) => {
                checkbox.checked = false;
            });
            if (bulkSelectAll) {
                bulkSelectAll.checked = false;
            }
        }
        syncBulkSelection();
    };

    advancedToggleButton?.addEventListener('click', () => {
        setAdvancedMode(!advancedMode);
    });
    bulkSelectAll?.addEventListener('change', () => {
        const checked = !!bulkSelectAll.checked;
        bulkCheckboxes.forEach((checkbox) => {
            checkbox.checked = checked;
        });
        syncBulkSelection();
    });
    bulkCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', syncBulkSelection);
    });
    setAdvancedMode(false);

    const saveGridPrefs = () => {
        if (!window.fetch) {
            return;
        }
        const payload = {
            sort: String((gridSortSelect && gridSortSelect.value) || 'created_desc'),
            columns: {},
            filters: {}
        };
        gridColToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!key) {
                return;
            }
            payload.columns[key] = !!checkbox.checked;
        });
        gridFilterToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-grid-filter-toggle') || '').trim();
            if (!key) {
                return;
            }
            payload.filters[key] = !!checkbox.checked;
        });
        fetch('actions/usuarios/save_setting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json; charset=UTF-8' },
            body: JSON.stringify({ key: gridViewSettingKey, value: JSON.stringify(payload) })
        }).catch(() => {});
    };

    const queueSaveGridPrefs = () => {
        if (gridPrefSaveTimer) {
            window.clearTimeout(gridPrefSaveTimer);
        }
        gridPrefSaveTimer = window.setTimeout(saveGridPrefs, 180);
    };

    const applyGridColumns = () => {
        gridColToggles.forEach((checkbox) => {
            const col = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!col) {
                return;
            }
            document.querySelectorAll(`[data-grid-col="${col}"]`).forEach((node) => {
                node.classList.toggle('hidden', !checkbox.checked);
            });
        });
    };

    const applyGridVisibilityFilters = () => {
        if (!gridBody) {
            return;
        }
        const hideIncompletePersona = !!gridFilterToggles.find((el) => el.getAttribute('data-grid-filter-toggle') === 'hide_incomplete_persona')?.checked;
        const hideIncompleteEmpresa = !!gridFilterToggles.find((el) => el.getAttribute('data-grid-filter-toggle') === 'hide_incomplete_empresa')?.checked;
        const rows = Array.from(gridBody.querySelectorAll('tr[data-client-row="1"]'));
        rows.forEach((row) => {
            if (!(row instanceof HTMLElement)) {
                return;
            }
            const type = String(row.dataset.clientType || 'persona');
            const hasTaxId = String(row.dataset.hasTaxId || '0') === '1';
            const rowTagIds = String(row.dataset.clientTagIds || '').split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isFinite(v) && v > 0);
            let hide = false;
            if (!hasTaxId && type === 'persona' && hideIncompletePersona) {
                hide = true;
            }
            if (!hasTaxId && type === 'empresa' && hideIncompleteEmpresa) {
                hide = true;
            }
            if (!hide && selectedTagFilterIds.size > 0) {
                const hasAll = Array.from(selectedTagFilterIds).every((id) => rowTagIds.includes(id));
                if (!hasAll) hide = true;
            }
            row.classList.toggle('hidden', hide);
        });
        const emptyByColumns = document.getElementById('clients-grid-empty-by-columns');
        if (emptyByColumns) {
            const visibleRows = rows.filter((row) => row instanceof HTMLElement && !row.classList.contains('hidden'));
            emptyByColumns.classList.toggle('hidden', visibleRows.length > 0);
        }
        if (resetViewBtn) {
            const hasCompletenessFilters = hideIncompletePersona || hideIncompleteEmpresa;
            resetViewBtn.classList.toggle('hidden', !(hasCompletenessFilters || selectedTagFilterIds.size > 0));
        }
    };

    const syncTagFilterVisuals = () => {
        document.querySelectorAll('[data-client-tag-filter]').forEach((node) => {
            const id = parseInt(String(node.getAttribute('data-client-tag-filter') || '0'), 10);
            if (!Number.isFinite(id) || id <= 0) return;
            node.classList.toggle('ring-1', selectedTagFilterIds.has(id));
            node.classList.toggle('ring-tertiary/50', selectedTagFilterIds.has(id));
        });
        if (activeTagFiltersWrap) {
            activeTagFiltersWrap.innerHTML = '';
            activeTagFiltersWrap.classList.toggle('hidden', selectedTagFilterIds.size === 0);
            Array.from(selectedTagFilterIds).forEach((id) => {
                const sourceBtn = document.querySelector(`[data-client-tag-filter="${id}"]`);
                const label = sourceBtn ? String(sourceBtn.textContent || '').trim() : `Etiqueta #${id}`;
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'px-2 py-0.5 rounded border border-secondary/20 label-mono text-[9px] text-primary mr-1';
                chip.textContent = label;
                chip.addEventListener('click', () => {
                    selectedTagFilterIds.delete(id);
                    syncTagFilterVisuals();
                    applyGridVisibilityFilters();
                });
                activeTagFiltersWrap.appendChild(chip);
            });
        }
    };

    const getDateValue = (value) => {
        if (!value) {
            return 0;
        }
        const ts = Date.parse(value);
        return Number.isNaN(ts) ? 0 : ts;
    };

    const applyGridSort = () => {
        if (!gridBody || !gridSortSelect) {
            return;
        }
        const rows = Array.from(gridBody.querySelectorAll('tr[data-sort-name]'));
        if (rows.length <= 1) {
            return;
        }
        const mode = String(gridSortSelect.value || 'created_desc');
        rows.sort((a, b) => {
            if (mode === 'name_asc') {
                return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
            }
            if (mode === 'city_asc') {
                const byCity = String(a.dataset.sortCity || '').localeCompare(String(b.dataset.sortCity || ''));
                if (byCity !== 0) {
                    return byCity;
                }
                return String(a.dataset.sortName || '').localeCompare(String(b.dataset.sortName || ''));
            }
            return getDateValue(String(b.dataset.sortCreated || '')) - getDateValue(String(a.dataset.sortCreated || ''));
        });
        rows.forEach((row) => gridBody.appendChild(row));
    };

    gridSortSelect?.addEventListener('change', () => {
        applyGridSort();
        queueSaveGridPrefs();
    });
    gridRoot?.addEventListener('corelist:sort', (event) => {
        const value = String(event.detail?.value || '');
        if (!gridSortSelect || !Array.from(gridSortSelect.options).some((option) => option.value === value)) return;
        gridSortSelect.value = value;
        gridSortSelect.dispatchEvent(new Event('change'));
    });
    gridColToggles.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            applyGridColumns();
            queueSaveGridPrefs();
        });
    });
    gridFilterToggles.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            applyGridVisibilityFilters();
            queueSaveGridPrefs();
        });
    });
    document.querySelectorAll('[data-client-tag-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = parseInt(String(btn.getAttribute('data-client-tag-filter') || '0'), 10);
            if (!Number.isFinite(id) || id <= 0) return;
            if (selectedTagFilterIds.has(id)) selectedTagFilterIds.delete(id);
            else selectedTagFilterIds.add(id);
            syncTagFilterVisuals();
            applyGridVisibilityFilters();
        });
    });
    document.querySelectorAll('[data-client-tag-remove]').forEach((btn) => {
        btn.addEventListener('click', async (event) => {
            event.stopPropagation();
            const assignmentId = parseInt(String(btn.getAttribute('data-client-tag-remove') || '0'), 10);
            if (!Number.isFinite(assignmentId) || assignmentId <= 0) return;
            try {
                await postClientAction('remove_tag', { assignment_id: assignmentId });
                refreshClientsList();
            } catch (error) {
                alert(error?.message || 'No se pudo quitar la etiqueta.');
            }
        });
    });
    const getRowByClientId = (clientId) => document.querySelector(`tr[data-client-id="${clientId}"]`);
    const getAssignedTagIdsByClient = (clientId) => {
        const row = getRowByClientId(clientId);
        if (!row) return [];
        return String(row.getAttribute('data-client-tag-ids') || '').split(',').map((v) => parseInt(v, 10)).filter((v) => Number.isFinite(v) && v > 0);
    };
    const getAssignmentIdForClientTag = (clientId, tagId) => {
        const row = getRowByClientId(clientId);
        if (!row) return 0;
        const btn = row.querySelector(`[data-client-tag-remove][data-client-tag-id="${tagId}"]`);
        return parseInt(String(btn?.getAttribute('data-client-tag-remove') || '0'), 10) || 0;
    };
    document.querySelectorAll('[data-client-tag-assign-btn]').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.stopPropagation();
            const clientId = parseInt(String(btn.getAttribute('data-client-tag-assign-btn') || '0'), 10);
            if (!Number.isFinite(clientId) || clientId <= 0) return;
            const assigned = new Set(getAssignedTagIdsByClient(clientId));
            window.CorePines?.openAssignmentPicker?.({
                anchor: btn,
                title: 'Etiquetas',
                emptyMessage: 'Este espacio todavía no tiene etiquetas de cliente.',
                emptyAction: { label: 'Crear la primera etiqueta', onSelect: openTagsManager },
                items: tagsCatalog.map((tag) => ({
                    id: Number(tag.id || 0),
                    label: String(tag.name || 'Etiqueta'),
                    color: String(tag.color || '#3B82F6'),
                    selected: assigned.has(Number(tag.id || 0))
                })),
                onToggle: async (tag, shouldAssign) => {
                    try {
                        const tagId = Number(tag.id || 0);
                        if (shouldAssign) {
                            await postClientAction('assign_tag', { client_id: clientId, tag_id: tagId });
                        } else {
                            const assignmentId = getAssignmentIdForClientTag(clientId, tagId);
                            if (assignmentId <= 0) return;
                            await postClientAction('remove_tag', { assignment_id: assignmentId });
                        }
                        refreshClientsList();
                    } catch (error) {
                        alert(error?.message || 'No se pudo actualizar la etiqueta.');
                        throw error;
                    }
                }
            });
        });
    });
    resetViewBtn?.addEventListener('click', () => {
        selectedTagFilterIds.clear();
        gridFilterToggles.forEach((checkbox) => {
            checkbox.checked = false;
        });
        syncTagFilterVisuals();
        applyGridVisibilityFilters();
        queueSaveGridPrefs();
    });
    applyGridColumns();
    applyGridSort();
    syncTagFilterVisuals();
    applyGridVisibilityFilters();

    const inlinePost = async (id, field, value) => {
        const payload = new URLSearchParams();
        payload.set('id', String(id));
        payload.set('field', String(field));
        payload.set('value', String(value));
        const response = await fetch('router.php?view=clientes&action=update_inline', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'HX-Request': 'true',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: payload.toString()
        });
        return response.json();
    };

    const renderInlineButtonText = (btn, field, value) => {
        if (!(btn instanceof HTMLElement)) return;
        if (field === 'client_type') {
            const normalized = value === 'empresa' ? 'empresa' : 'persona';
            btn.textContent = normalized === 'empresa' ? 'EMPRESA' : (normalized === 'autonomo' ? 'AUTÓNOMO' : 'PERSONA');
            btn.classList.toggle('bg-indigo-500/10', normalized === 'empresa');
            btn.classList.toggle('text-indigo-700', normalized === 'empresa');
            btn.classList.toggle('border-indigo-500/30', normalized === 'empresa');
            btn.classList.toggle('bg-sky-500/10', normalized !== 'empresa');
            btn.classList.toggle('text-sky-700', normalized !== 'empresa');
            btn.classList.toggle('border-sky-500/30', normalized !== 'empresa');
            return;
        }
        btn.textContent = value && String(value).trim() !== '' ? String(value) : '---';
    };

    const openInlineEditor = (btn) => {
        if (!(btn instanceof HTMLElement)) return;
        const row = btn.closest('[data-client-row="1"]');
        if (!(row instanceof HTMLElement)) return;
        const id = parseInt(String(row.dataset.clientId || '0'), 10);
        if (!Number.isFinite(id) || id <= 0) return;
        const field = String(btn.getAttribute('data-field') || '').trim();
        const currentValue = String(btn.getAttribute('data-value') || '').trim();
        if (!field) return;

        let editor;
        if (field === 'client_type') {
            editor = document.createElement('select');
            editor.className = 'bg-neutral px-2 py-1 rounded-md text-xs border border-secondary/20 focus:border-tertiary outline-hidden';
            [['persona', 'Persona'], ['empresa', 'Empresa']].forEach(([value, label]) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                if (value === currentValue) option.selected = true;
                editor.appendChild(option);
            });
        } else {
            editor = document.createElement('input');
            editor.type = 'text';
            editor.value = currentValue;
            editor.className = 'w-full bg-neutral px-2 py-1 rounded-md text-xs border border-secondary/20 focus:border-tertiary outline-hidden';
        }

        const original = btn.cloneNode(true);
        btn.replaceWith(editor);
        editor.focus();
        if (editor instanceof HTMLInputElement) editor.select();

        let done = false;
        const restore = (nextValue, commitOk) => {
            if (done) return;
            done = true;
            const restored = original.cloneNode(true);
            if (commitOk && typeof nextValue === 'string') {
                restored.setAttribute('data-value', nextValue);
                renderInlineButtonText(restored, field, nextValue);
                if (field === 'city') {
                    row.dataset.sortCity = String(nextValue || '').toLowerCase();
                }
            }
            editor.replaceWith(restored);
        };
        const commit = async () => {
            const nextValue = String(editor.value || '').trim();
            if (nextValue === currentValue) {
                restore(currentValue, false);
                return;
            }
            editor.disabled = true;
            try {
                const result = await inlinePost(id, field, nextValue);
                if (!result || result.ok !== true) {
                    throw new Error((result && result.error) || 'No se pudo actualizar.');
                }
                restore(String(result.value || nextValue), true);
            } catch (error) {
                restore(currentValue, false);
            }
        };

        editor.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                commit();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                restore(currentValue, false);
            }
        });
        editor.addEventListener('blur', () => commit());
    };

    document.addEventListener('dblclick', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;
        const btn = target.closest('[data-inline-edit="1"]');
        if (!(btn instanceof HTMLElement)) return;
        if (!btn.closest('#clients-grid-body')) return;
        event.preventDefault();
        openInlineEditor(btn);
    });

    const postClientDelete = async (form) => {
        const actionRaw = String(form.getAttribute('hx-post') || form.getAttribute('action') || '').trim();
        if (!actionRaw) {
            throw new Error('Acción no disponible.');
        }
        const actionUrl = actionRaw.includes('?') ? (actionRaw + '&ajax=1') : (actionRaw + '?ajax=1');
        const response = await fetch(actionUrl, {
            method: 'POST',
            headers: {
                'HX-Request': 'true',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new FormData(form),
            credentials: 'same-origin'
        });
        const payload = await response.json().catch(() => ({ ok: false, error: 'Respuesta inválida.' }));
        if (!response.ok || !payload || payload.ok !== true) {
            throw new Error(String((payload && payload.error) || ('HTTP ' + response.status)));
        }
        return payload;
    };

    const decrementCounterText = (id, fallback = 0) => {
        const node = document.getElementById(id);
        if (!(node instanceof HTMLElement)) return;
        const current = parseInt(String(node.textContent || fallback), 10);
        if (!Number.isFinite(current)) return;
        node.textContent = String(Math.max(0, current - 1));
    };

    const updateClientCountersAfterDelete = (row) => {
        if (!(row instanceof HTMLElement)) return;
        decrementCounterText('clients-count-visible');
        decrementCounterText('clients-count-total');
        decrementCounterText('clients-count-all');
        const type = String(row.getAttribute('data-client-type') || '').trim().toLowerCase();
        if (type === 'empresa') {
            decrementCounterText('clients-count-empresa');
        } else {
            decrementCounterText('clients-count-persona');
        }
    };

    const previousClientDeleteSubmitHandler = window.__crmClientDeleteSubmitHandler;
    if (typeof previousClientDeleteSubmitHandler === 'function') {
        document.removeEventListener('submit', previousClientDeleteSubmitHandler, true);
    }
    const clientDeleteSubmitHandler = async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (!form.matches('[data-client-delete-form="1"]')) return;
        if (form.dataset.deleting === '1') {
            event.preventDefault();
            return;
        }
        event.preventDefault();
        const row = form.closest('[data-client-row="1"]');
        if (!(row instanceof HTMLElement)) {
            if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=clientes&modo=lista', { target: '#main-content', swap: 'innerHTML' });
            }
            return;
        }
        const ok = window.confirm('¿Seguro que quieres eliminar este cliente?');
        if (!ok) return;
        form.dataset.deleting = '1';
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = true;
        try {
            await postClientDelete(form);
            updateClientCountersAfterDelete(row);
            row.remove();
            applyGridVisibilityFilters();
        } catch (_) {
            if (window.htmx) {
                window.htmx.ajax('GET', 'router.php?view=clientes&modo=lista', { target: '#main-content', swap: 'innerHTML' });
            } else {
                window.location.reload();
            }
        } finally {
            form.dataset.deleting = '0';
            if (submitBtn instanceof HTMLButtonElement) submitBtn.disabled = false;
        }
    };
    window.__crmClientDeleteSubmitHandler = clientDeleteSubmitHandler;
    document.addEventListener('submit', clientDeleteSubmitHandler, true);

    const fields = {
        id: document.getElementById('client-id'),
        clientType: document.getElementById('client-type'),
        firstName: document.getElementById('client-first-name'),
        lastName1: document.getElementById('client-last-name1'),
        lastName2: document.getElementById('client-last-name2'),
        birthDate: document.getElementById('client-birth-date'),
        name: document.getElementById('client-name'),
        dni: document.getElementById('client-dni'),
        documentType: document.getElementById('client-document-type'),
        nationality: document.getElementById('client-nationality'),
        iban: document.getElementById('client-iban'),
        email: document.getElementById('client-email'),
        phone: document.getElementById('client-phone'),
        address: document.getElementById('client-address'),
        zipCode: document.getElementById('client-zip-code'),
        city: document.getElementById('client-city'),
        province: document.getElementById('client-province'),
        country: document.getElementById('client-country'),
        latitude: document.getElementById('client-latitude'),
        longitude: document.getElementById('client-longitude'),
        createdAt: document.getElementById('client-created-at'),
        representativeIds: document.getElementById('client-representative-ids')
    };
    const readCoreSelectValue = (select, fallback = '') => {
        const value = window.CoreSelect && typeof window.CoreSelect.getValue === 'function'
            ? window.CoreSelect.getValue(select)
            : select?.value;
        return String(Array.isArray(value) ? (value[0] || '') : (value || fallback));
    };
    const setAvatarStyleValue = (value) => {
        const target = String(value || 'initials').trim() || 'initials';
        const input = modalForm?.querySelector(`input[name="avatar_style"][value="${target}"]`)
            || modalForm?.querySelector('input[name="avatar_style"][value="initials"]');
        if (input instanceof HTMLInputElement) input.checked = true;
    };
    const portalPasswordInput = modalForm?.querySelector('input[name="portal_password"]') || null;
    const portalGeneratePasswordBtn = document.getElementById('client-generate-password');
    const portalTogglePasswordBtn = document.getElementById('client-toggle-password');
    const portalPasswordLabel = document.getElementById('client-portal-password-label');
    const portalEmailInput = document.getElementById('client-email');
    const portalSkipWelcomeCheckbox = modalForm?.querySelector('input[name="portal_skip_welcome_email"]') || null;
    const portalSilentRegistrationWrap = document.getElementById('client-silent-registration-wrap');
    const portalOptionsWrap = document.getElementById('client-portal-wrap');
    const clientNameWrap = document.getElementById('client-name-wrap');
    const repTagInput = document.getElementById('client-representative-tags');
    let repTagify = null;
    let repTagifySyncing = false;
    let clientFormReadOnly = false;
    const addressAutofillScript = document.getElementById('client-address-autofill-data');
    let addressAutofillIndex = {};
    if (addressAutofillScript && addressAutofillScript.textContent) {
        try {
            const parsed = JSON.parse(addressAutofillScript.textContent);
            if (parsed && typeof parsed === 'object') {
                addressAutofillIndex = parsed;
            }
        } catch (error) {
            addressAutofillIndex = {};
        }
    }
    const profileFields = {
        clientType: document.getElementById('profile-client-type'),
        name: document.getElementById('profile-name'),
        dni: document.getElementById('profile-dni'),
        email: document.getElementById('profile-email'),
        phone: document.getElementById('profile-phone'),
        address: document.getElementById('profile-address'),
        zipCode: document.getElementById('profile-zip-code'),
        city: document.getElementById('profile-city'),
        province: document.getElementById('profile-province'),
        country: document.getElementById('profile-country'),
        createdAt: document.getElementById('profile-created-at'),
        representatives: document.getElementById('profile-representatives'),
        customFields: document.getElementById('profile-custom-fields')
    };
    const customFieldLabelMap = (() => {
        const map = {};
        document.querySelectorAll('.client-custom-field').forEach((fieldWrap) => {
            const key = String(fieldWrap.getAttribute('data-custom-key') || '').trim();
            if (!key) return;
            const labelEl = fieldWrap.querySelector('label');
            const rawLabel = String(labelEl?.textContent || key).replace(/\s*\*+\s*$/, '').trim();
            map[key] = rawLabel || key;
        });
        return map;
    })();
    const renderProfileCustomFields = (customFields) => {
        if (!profileFields.customFields) return;
        const entries = customFields && typeof customFields === 'object' ? Object.entries(customFields) : [];
        if (!entries.length) {
            profileFields.customFields.innerHTML = '<p class="text-secondary">---</p>';
            return;
        }
        const html = entries.map(([key, value]) => {
            let valueLabel = '---';
            if (Array.isArray(value)) {
                valueLabel = value.length ? value.join(', ') : '---';
            } else if (typeof value === 'boolean') {
                valueLabel = value ? 'Sí' : 'No';
            } else if (value !== null && typeof value === 'object') {
                valueLabel = JSON.stringify(value);
            } else if (value !== null && String(value).trim() !== '') {
                valueLabel = String(value);
            }
            const label = customFieldLabelMap[String(key)] || String(key);
            return `<p><span class="label-mono text-[10px] text-secondary">${label}:</span> ${valueLabel}</p>`;
        }).join('');
        profileFields.customFields.innerHTML = html;
    };

    const closeModal = () => {
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal('client-modal');
        }
    };
    const ensureModalControls = async () => {
        if (!window.CoreSelect || typeof window.CoreSelect.mount !== 'function') return;
        try {
            await window.CoreSelect.mount(modal);
        } catch (_) {
            // El select nativo sigue siendo funcional si el enriquecimiento no carga.
        }
    };
    const openModal = (initialFocus = '#client-type') => {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('client-modal', { initialFocus });
        }
    };
    const setFormAction = (url) => {
        modalForm.setAttribute('hx-post', url);
        if (window.htmx && typeof window.htmx.process === 'function') {
            window.htmx.process(modalForm);
        }
    };
    const showContextualFeedback = (message, ok) => {
        if (!contextualFeedback) return;
        contextualFeedback.hidden = false;
        contextualFeedback.textContent = String(message || 'No se pudo crear el cliente.');
        contextualFeedback.classList.remove('border-red-500/30', 'bg-red-500/10', 'text-red-700', 'border-emerald-500/30', 'bg-emerald-500/10', 'text-emerald-700');
        contextualFeedback.classList.add(ok ? 'border-emerald-500/30' : 'border-red-500/30', ok ? 'bg-emerald-500/10' : 'bg-red-500/10', ok ? 'text-emerald-700' : 'text-red-700');
    };

    const showFormMode = () => {
        formWrap.hidden = false;
        profileWrap.hidden = true;
    };

    const showProfileMode = () => {
        profileWrap.hidden = false;
        formWrap.hidden = true;
    };

    const setReadOnly = (readOnly) => {
        clientFormReadOnly = Boolean(readOnly);
        [fields.clientType, fields.firstName, fields.lastName1, fields.lastName2, fields.birthDate, fields.name, fields.dni, fields.documentType, fields.nationality, fields.iban, fields.email, fields.phone, fields.address, fields.zipCode, fields.city, fields.province, fields.country, fields.latitude, fields.longitude, fields.representativeIds].forEach((el) => {
            el.disabled = readOnly;
        });
        if (portalPasswordInput) {
            portalPasswordInput.disabled = readOnly;
        }
        if (portalSkipWelcomeCheckbox) {
            portalSkipWelcomeCheckbox.disabled = readOnly;
        }
        modalForm?.querySelectorAll('.custom-field input, .custom-field select, .custom-field textarea').forEach((el) => {
            el.disabled = readOnly;
        });
        if (repTagify && typeof repTagify.setReadonly === 'function') repTagify.setReadonly(readOnly);
        submitButton.classList.toggle('hidden', readOnly);
    };

    const setRepresentativeVisibility = (clientType) => {
        const normalizedType = ['persona', 'autonomo', 'empresa'].includes(String(clientType || '').toLowerCase())
            ? String(clientType || '').toLowerCase()
            : 'persona';
        const isCompany = normalizedType === 'empresa';
        const isAutonomo = normalizedType === 'autonomo';
        if (representativesWrap) representativesWrap.hidden = !isCompany;
        if (portalOptionsWrap) portalOptionsWrap.hidden = isCompany;
        if (clientNameWrap) clientNameWrap.hidden = !isCompany;
        fields.representativeIds.required = false;
        if (firstNameWrap) firstNameWrap.hidden = isCompany;
        if (lastName1Wrap) lastName1Wrap.hidden = isCompany;
        if (lastName2Wrap) lastName2Wrap.hidden = isCompany;
        if (birthDateWrap) birthDateWrap.hidden = isCompany;
        if (nameLabel) nameLabel.textContent = isCompany ? 'Razón social' : 'Nombre completo (auto)';
        if (dniLabel) dniLabel.textContent = isCompany ? 'CIF' : (isAutonomo ? 'NIF' : 'DNI/NIE');
        if (fields.firstName) fields.firstName.required = !isCompany;
        if (fields.name) fields.name.required = isCompany;
        if (fields.dni) fields.dni.required = isCompany;
        if (fields.email) fields.email.required = !isCompany;
        if (portalPasswordInput && !fields.id?.value) portalPasswordInput.required = !isCompany;
        if (isCompany) {
            window.requestAnimationFrame(() => {
                initRepresentativeTagify();
                if (!clientFormReadOnly && repTagify) {
                    repTagify.setReadonly(false);
                    repTagify.settings.userInput = true;
                    repTagify.DOM.scope?.removeAttribute('readonly');
                    if (repTagify.DOM.input) {
                        repTagify.DOM.input.contentEditable = 'true';
                        repTagify.DOM.input.tabIndex = 0;
                    }
                }
            });
            if (portalPasswordInput) {
                portalPasswordInput.value = '';
            }
            if (portalSkipWelcomeCheckbox) {
                portalSkipWelcomeCheckbox.checked = true;
            }
        }
        syncIdentityDocumentFields(normalizedType);
    };

    const syncIdentityDocumentFields = (partyType = '', documentType = undefined) => {
        const nationalityWrap = modalForm?.querySelector('[data-identity-nationality-field="1"]');
        if (!window.CoreIdentityProfile || typeof window.CoreIdentityProfile.apply !== 'function') return null;
        return window.CoreIdentityProfile.apply({
            partyType: fields.clientType,
            documentType: fields.documentType,
            nationalityWrap,
            nationality: fields.nationality,
            identifierLabel: dniLabel,
            identifierInput: fields.dni,
        }, {
            partyType: partyType || readCoreSelectValue(fields.clientType, 'persona'),
            documentType: typeof documentType === 'undefined'
                ? readCoreSelectValue(fields.documentType, '')
                : documentType,
        });
    };

    const representativeWhitelist = () => {
        return Array.from(fields.representativeIds?.options || []).map((option) => {
            const name = String(option.dataset.name || option.textContent || '').trim();
            const email = String(option.dataset.email || '').trim();
            return {
                id: String(option.value || ''),
                value: String(option.value || ''),
                name,
                email,
                searchBy: `${name} ${email}`.trim()
            };
        }).filter((item) => item.id !== '' && item.value !== '');
    };

    const syncRepresentativeTagifyFromSelect = () => {
        if (!repTagify) return;
        const selectedIds = new Set(
            Array.from(fields.representativeIds?.options || [])
                .filter((option) => option.selected)
                .map((option) => String(option.value))
        );
        const selectedTags = representativeWhitelist().filter((item) => selectedIds.has(item.id));
        repTagifySyncing = true;
        repTagify.removeAllTags();
        if (selectedTags.length > 0) repTagify.addTags(selectedTags);
        window.requestAnimationFrame(() => {
            repTagify.getTagElms().forEach((tagElement) => {
                const tagData = tagElement.__tagifyTagData || {};
                const label = String(tagData.name || '').trim();
                const textElement = tagElement.querySelector('.tagify__tag-text');
                if (label !== '' && textElement) textElement.textContent = label;
            });
        });
        repTagifySyncing = false;
    };

    const syncRepresentativeSelectFromTagify = () => {
        if (repTagifySyncing || !repTagify) return;
        const selectedIds = new Set(
            (repTagify.value || [])
                .map((tag) => String(tag?.id || ''))
                .filter((id) => id !== '')
        );
        Array.from(fields.representativeIds?.options || []).forEach((option) => {
            option.selected = selectedIds.has(String(option.value));
        });
    };

    const initRepresentativeTagify = () => {
        if (repTagify || !repTagInput || !window.CoreTagify) return;
        repTagify = window.CoreTagify.initInput(repTagInput, {
            whitelist: representativeWhitelist(),
            tagTextProp: 'name',
            maxTags: 20,
            dropdownEnabled: 1
        });
        if (!repTagify) return;
        repTagify.settings.enforceWhitelist = true;
        repTagify.settings.dropdown.enabled = 1;
        repTagify.settings.dropdown.mapValueTo = 'name';
        repTagify.on('change', syncRepresentativeSelectFromTagify);
        syncRepresentativeTagifyFromSelect();
    };

    const setRepresentativeSelection = (ids) => {
        const targetIds = new Set(ids.map((value) => String(value)));
        Array.from(fields.representativeIds.options).forEach((option) => {
            option.selected = targetIds.has(option.value);
        });
        syncRepresentativeTagifyFromSelect();
    };
    const setSingleSelectValue = (select, value, fallback = '') => {
        if (!(select instanceof HTMLSelectElement)) return;
        const target = String(value ?? '').trim();
        const options = window.CoreSelect && typeof window.CoreSelect.getOptions === 'function'
            ? window.CoreSelect.getOptions(select)
            : Array.from(select.options || []);
        const matched = target !== '' && options.some((option) => String(option.value || '') === target);
        const nextValue = matched ? target : String(fallback || '');
        if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
            window.CoreSelect.setValue(select, nextValue, { disableEvent: true });
        } else {
            select.value = nextValue;
        }
    };

    const customFieldNameToKey = (name) => {
        const match = String(name || '').match(/^custom_fields\[([a-zA-Z0-9_]+)\](\[\])?$/);
        return match ? String(match[1]) : '';
    };

    const setDatepickerFieldValue = (field, value) => {
        if (!(field instanceof HTMLInputElement)) return;
        if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
            window.CoreDatepicker.setValue(field, value, false);
            return;
        }
        const nextValue = String(value || '').trim();
        field.value = nextValue;
        const picker = field._coreDatepickerInstance;
        if (!picker) return;
        if (nextValue === '' && typeof picker.clear === 'function') {
            picker.clear();
        } else if (nextValue !== '' && typeof picker.setDate === 'function') {
            picker.setDate(nextValue, false);
        }
    };

    const resetCustomFields = () => {
        if (!modalForm) {
            return;
        }
        const inputs = modalForm.querySelectorAll('input[name^="custom_fields["], textarea[name^="custom_fields["], select[name^="custom_fields["]');
        inputs.forEach((input) => {
            if (!(input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement || input instanceof HTMLSelectElement)) {
                return;
            }
            if (input instanceof HTMLInputElement && input.type === 'hidden') {
                return;
            }
            if (input instanceof HTMLInputElement && input.type === 'checkbox') {
                input.checked = false;
                return;
            }
            if (input instanceof HTMLSelectElement && input.multiple) {
                Array.from(input.options).forEach((option) => {
                    option.selected = false;
                });
                return;
            }
            if (input instanceof HTMLInputElement && input.hasAttribute('data-core-datepicker')) {
                setDatepickerFieldValue(input, '');
            } else {
                input.value = '';
            }
        });
        syncIdentityDocumentFields();
    };

    const applyCustomFields = (customFields) => {
        if (!modalForm || !customFields || typeof customFields !== 'object') {
            return;
        }
        const inputs = modalForm.querySelectorAll('input[name^="custom_fields["], textarea[name^="custom_fields["], select[name^="custom_fields["]');
        inputs.forEach((input) => {
            if (!(input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement || input instanceof HTMLSelectElement)) {
                return;
            }
            if (input instanceof HTMLInputElement && input.type === 'hidden') {
                return;
            }
            const key = customFieldNameToKey(input.name);
            if (!key || !(key in customFields)) {
                return;
            }
            const rawValue = customFields[key];
            if (input instanceof HTMLInputElement && input.type === 'checkbox') {
                input.checked = rawValue === true || rawValue === 1 || rawValue === '1' || rawValue === 'true';
                return;
            }
            if (input instanceof HTMLSelectElement && input.multiple) {
                const selectedValues = Array.isArray(rawValue) ? rawValue.map((v) => String(v)) : [];
                const selectedSet = new Set(selectedValues);
                Array.from(input.options).forEach((option) => {
                    option.selected = selectedSet.has(String(option.value));
                });
                return;
            }
            if (rawValue === null || typeof rawValue === 'undefined') {
                if (input instanceof HTMLInputElement && input.hasAttribute('data-core-datepicker')) {
                    setDatepickerFieldValue(input, '');
                } else {
                    input.value = '';
                }
                return;
            }
            if (Array.isArray(rawValue) || (typeof rawValue === 'object' && rawValue !== null)) {
                input.value = JSON.stringify(rawValue);
                return;
            }
            if (input instanceof HTMLInputElement && input.hasAttribute('data-core-datepicker')) {
                setDatepickerFieldValue(input, rawValue);
            } else {
                input.value = String(rawValue);
            }
        });
        if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
            window.CoreSelect.sync(modalForm);
        }
        syncIdentityDocumentFields();
    };

    const resetForm = () => {
        fields.id.value = '';
        setSingleSelectValue(fields.clientType, 'persona', 'persona');
        fields.firstName.value = '';
        fields.lastName1.value = '';
        fields.lastName2.value = '';
        setDatepickerFieldValue(fields.birthDate, '');
        fields.name.value = '';
        fields.dni.value = '';
        setSingleSelectValue(fields.documentType, '', '');
        fields.nationality.value = '';
        fields.iban.value = '';
        fields.email.value = '';
        fields.phone.value = '';
        fields.address.value = '';
        fields.zipCode.value = '';
        fields.city.value = '';
        fields.province.value = '';
        fields.country.value = 'España';
        fields.latitude.value = '';
        fields.longitude.value = '';
        fields.createdAt.value = '';
        setAvatarStyleValue('initials');
        if (portalPasswordInput) {
            portalPasswordInput.value = '';
        }
        if (portalSkipWelcomeCheckbox) {
            portalSkipWelcomeCheckbox.checked = false;
        }
        resetCustomFields();
        setRepresentativeSelection([]);
        setRepresentativeVisibility('persona');
    };

    const parseRepresentativeIds = (raw) => {
        if (!raw) return [];
        return raw
            .split(',')
            .map((value) => value.trim())
            .filter((value) => /^\d+$/.test(value))
            .map((value) => Number(value));
    };

    const normalizeAddressKey = (value) => {
        return String(value || '').trim().toLocaleLowerCase('es-ES');
    };

    const tryAutofillAddressMeta = () => {
        const key = normalizeAddressKey(fields.address?.value || '');
        if (!key) {
            return;
        }
        const meta = addressAutofillIndex[key];
        if (!meta || typeof meta !== 'object') {
            return;
        }
        if (typeof meta.zip_code === 'string' && meta.zip_code.trim() !== '') {
            fields.zipCode.value = meta.zip_code;
        }
        if (typeof meta.city === 'string' && meta.city.trim() !== '') {
            fields.city.value = meta.city;
        }
        if (typeof meta.province === 'string' && meta.province.trim() !== '') {
            fields.province.value = meta.province;
        }
    };

    const populateFromDataset = (data) => {
        fields.id.value = data.id || '';
        let resolvedType = 'persona';
        {
            const t = String(data.clientType || 'persona').toLowerCase();
            resolvedType = (t === 'empresa' || t === 'autonomo') ? t : 'persona';
            setSingleSelectValue(fields.clientType, resolvedType, 'persona');
        }
        fields.firstName.value = data.firstName || '';
        fields.lastName1.value = data.lastName1 || '';
        fields.lastName2.value = data.lastName2 || '';
        setDatepickerFieldValue(fields.birthDate, data.birthDate || '');
        fields.name.value = data.name || '';
        fields.dni.value = data.dni || '';
        setSingleSelectValue(fields.documentType, data.documentType || '', '');
        fields.nationality.value = data.nationality || '';
        fields.iban.value = data.iban || '';
        fields.email.value = data.email || '';
        fields.phone.value = data.phone || '';
        fields.address.value = data.address || '';
        fields.zipCode.value = data.zipCode || '';
        fields.city.value = data.city || '';
        fields.province.value = data.province || '';
        fields.country.value = data.country || 'España';
        fields.latitude.value = data.latitude || '';
        fields.longitude.value = data.longitude || '';
        fields.createdAt.value = data.createdAt || '';
        setAvatarStyleValue(data.avatarStyle || 'initials');
        const repIds = parseRepresentativeIds(data.representativeIds || '');
        setRepresentativeSelection(repIds);
        setRepresentativeVisibility(resolvedType);
        let customFields = {};
        if (typeof data.customFields === 'string' && data.customFields.trim() !== '') {
            try {
                const parsed = JSON.parse(data.customFields);
                if (parsed && typeof parsed === 'object') {
                    customFields = parsed;
                }
            } catch (error) {
                customFields = {};
            }
        }
        applyCustomFields(customFields);
        setSingleSelectValue(fields.clientType, resolvedType, 'persona');
        setSingleSelectValue(fields.documentType, resolvedType === 'empresa' ? 'cif' : (data.documentType || ''), '');
        setRepresentativeVisibility(resolvedType);
        renderProfileCustomFields(customFields);

        const profileClientType = readCoreSelectValue(fields.clientType, 'persona');
        profileFields.clientType.textContent = profileClientType === 'empresa' ? 'Empresa' : (profileClientType === 'autonomo' ? 'Autónomo' : 'Persona');
        profileFields.name.textContent = data.name || '---';
        profileFields.dni.textContent = data.dni || '---';
        profileFields.email.textContent = data.email || '---';
        profileFields.phone.textContent = data.phone || '---';
        profileFields.address.textContent = data.address || '---';
        profileFields.zipCode.textContent = data.zipCode || '---';
        profileFields.city.textContent = data.city || '---';
        profileFields.province.textContent = data.province || '---';
        profileFields.country.textContent = data.country || 'España';
        profileFields.createdAt.textContent = data.createdAt || '---';
        profileFields.representatives.textContent = data.clientType === 'empresa'
            ? (data.representativeNames || 'Sin representantes')
            : 'No aplica';
        if (openFullButton) {
            openFullButton.dataset.clientId = data.id || '';
        }
    };

    const openCreate = async () => {
        await ensureModalControls();
        resetForm();
        if (contextualFeedback) contextualFeedback.hidden = true;
        showFormMode();
        setReadOnly(false);
        modalTitle.textContent = 'Crear Cliente';
        setFormAction(clientCreateActionUrl);
        if (contextualCreate) {
            modalForm.setAttribute('hx-target', '#client-contextual-response-sink');
            modalForm.setAttribute('hx-swap', 'none');
        }
        if (createdAtWrap) createdAtWrap.hidden = true;
        if (portalPasswordInput) {
            portalPasswordInput.required = readCoreSelectValue(fields.clientType, 'persona') !== 'empresa';
            portalPasswordInput.placeholder = 'Mínimo 8 caracteres';
        }
        if (portalPasswordLabel) portalPasswordLabel.innerHTML = 'Contraseña de acceso <span class="text-tertiary">*</span>';
        portalSilentRegistrationWrap?.classList.remove('hidden');
        openModal('#client-type');
    };

    if (contextualCreate) {
        modalForm?.addEventListener('htmx:afterRequest', (event) => {
            let payload = null;
            try {
                payload = JSON.parse(String(event.detail?.xhr?.responseText || ''));
            } catch (_) {
                payload = null;
            }
            if (!payload || payload.ok !== true || Number(payload.client_id || 0) <= 0) {
                showContextualFeedback(payload?.error || 'No se pudo crear el cliente.', false);
                return;
            }
            closeModal();
            modal.dispatchEvent(new CustomEvent('crm:client-created', {
                bubbles: true,
                detail: {
                    id: Number(payload.client_id),
                    name: String(payload.client_name || ''),
                    email: String(payload.client_email || ''),
                    phone: String(modalForm.querySelector('[name="phone"]')?.value || ''),
                    message: String(payload.message || 'Cliente creado y seleccionado.')
                }
            }));
        });
    }

    const syncPortalUsernamePreview = () => {
        return String(portalEmailInput?.value || '').trim();
    };
    const syncFullNameFromParts = () => {
        const parts = [fields.firstName?.value || '', fields.lastName1?.value || '', fields.lastName2?.value || '']
            .map((v) => String(v).trim())
            .filter((v) => v !== '');
        if (parts.length > 0) {
            fields.name.value = parts.join(' ');
        }
        syncPortalUsernamePreview();
    };

    const openEdit = async (button) => {
        await ensureModalControls();
        resetForm();
        showFormMode();
        populateFromDataset(button.dataset);
        setReadOnly(false);
        modalTitle.textContent = 'Editar Cliente';
        setFormAction('router.php?view=clientes&action=update');
        if (createdAtWrap) createdAtWrap.hidden = false;
        if (portalPasswordInput) {
            portalPasswordInput.required = false;
            portalPasswordInput.placeholder = 'Dejar vacío para conservar la actual';
        }
        if (portalPasswordLabel) portalPasswordLabel.textContent = 'Cambiar contraseña';
        portalSilentRegistrationWrap?.classList.add('hidden');
        openModal('#client-type');
    };

    const openViewProfile = async (data) => {
        await ensureModalControls();
        resetForm();
        populateFromDataset(data);
        showProfileMode();
        modalTitle.textContent = 'Perfil de Cliente';
        openModal('#client-profile-close');
    };

    const bindClientRowContextMenus = () => {
        if (!window.CorePines || typeof window.CorePines.openContextMenu !== 'function') return;
        document.querySelectorAll('[data-client-row="1"]').forEach((row) => {
            if (!(row instanceof HTMLElement)) return;
            if (row.dataset.contextMenuBound === '1') return;
            row.dataset.contextMenuBound = '1';
            row.addEventListener('contextmenu', (event) => {
                const target = event.target instanceof Element ? event.target : null;
                if (target && target.closest('input,textarea,select,[contenteditable="true"]')) return;
                event.preventDefault();

                const open360Btn = row.querySelector('button[hx-get*="modo=detalle"]');
                const viewBtn = row.querySelector('[data-client-action="view"]');
                const editBtn = row.querySelector('[data-client-action="edit"]');
                const deleteForm = row.querySelector('form[data-client-delete-form="1"]');

                const items = [
                    {
                        label: 'Abrir 360',
                        onClick: () => {
                            if (open360Btn instanceof HTMLElement) open360Btn.click();
                        }
                    },
                    {
                        label: 'Ver ficha rápida',
                        onClick: () => {
                            if (viewBtn instanceof HTMLElement) void openViewProfile(viewBtn.dataset);
                        }
                    },
                    {
                        label: 'Editar',
                        onClick: () => {
                            if (editBtn instanceof HTMLElement) void openEdit(editBtn);
                        }
                    },
                    {
                        label: 'Eliminar',
                        danger: true,
                        onClick: () => {
                            if (!(deleteForm instanceof HTMLFormElement)) return;
                            if (typeof deleteForm.requestSubmit === 'function') deleteForm.requestSubmit();
                            else deleteForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                        }
                    }
                ];

                window.CorePines.openContextMenu({
                    x: event.clientX,
                    y: event.clientY,
                    items
                });
            });
        });
    };
    bindClientRowContextMenus();

    document.querySelectorAll('[data-client-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => { void openEdit(button); });
    });

    document.querySelectorAll('[data-client-action="view"]').forEach((button) => {
        button.addEventListener('click', () => { void openViewProfile(button.dataset); });
    });
    createButton?.addEventListener('click', () => { void openCreate(); });
    const openRepQuickModal = () => {
        if (!repQuickModal || readCoreSelectValue(fields.clientType, 'persona') !== 'empresa') return;
        repQuickModal.classList.remove('hidden');
        repQuickModal.classList.add('flex');
        document.body.classList.add('crm-overlay-active');
    };
    const closeRepQuickModal = () => {
        if (!repQuickModal) return;
        repQuickModal.classList.add('hidden');
        repQuickModal.classList.remove('flex');
        if (!modal.hidden) {
            document.body.classList.add('crm-overlay-active');
        } else {
            document.body.classList.remove('crm-overlay-active');
        }
    };
    repQuickAddBtn?.addEventListener('click', openRepQuickModal);
    repQuickClose?.addEventListener('click', closeRepQuickModal);
    repQuickCancel?.addEventListener('click', closeRepQuickModal);
    repQuickSubmit?.addEventListener('click', async () => {
        if (!repQuickForm) return;
        const firstName = String(repQuickForm.querySelector('input[name="first_name"]')?.value || '').trim();
        if (!firstName) return;
        repQuickSubmit.disabled = true;
        const fd = new FormData();
        ['client_type','first_name','last_name1','last_name2','dni','phone','email'].forEach((name) => {
            const el = repQuickForm.querySelector(`[name="${name}"]`);
            fd.append(name, String(el && 'value' in el ? el.value : '').trim());
        });
        try {
            const res = await fetch('router.php?view=clientes&action=create_representative&ajax=1', { method: 'POST', body: fd });
            const data = await res.json();
            if (!data || !data.ok) throw new Error(data?.error || 'No se pudo crear el representante');
            const repId = parseInt(String(data.id || '0'), 10);
            if (!Number.isInteger(repId) || repId <= 0) throw new Error('ID inválido');
            if (fields.representativeIds && !fields.representativeIds.querySelector(`option[value="${repId}"]`)) {
                const opt = document.createElement('option');
                opt.value = String(repId);
                opt.textContent = String(data.name || `Representante #${repId}`);
                opt.dataset.name = String(data.name || `Representante #${repId}`);
                opt.dataset.email = String(data.email || '');
                fields.representativeIds.appendChild(opt);
            }
            if (fields.representativeIds) {
                const target = fields.representativeIds.querySelector(`option[value="${repId}"]`);
                if (target) target.selected = true;
            }
            if (repTagify) repTagify.settings.whitelist = representativeWhitelist();
            syncRepresentativeTagifyFromSelect();
            closeRepQuickModal();
        } catch (error) {
            if (repQuickFeedback) {
                repQuickFeedback.classList.remove('hidden');
                repQuickFeedback.textContent = String(error?.message || 'Error creando representante');
            }
        } finally {
            repQuickSubmit.disabled = false;
        }
    });

    document.querySelectorAll('.rep-profile-open').forEach((button) => {
        button.addEventListener('click', () => { void openViewProfile(button.dataset); });
    });

    fields.clientType?.addEventListener('change', () => {
        setRepresentativeVisibility(readCoreSelectValue(fields.clientType, 'persona'));
    });
    modalForm?.addEventListener('change', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (target?.id === 'client-type' || target?.closest?.('#client-type')) {
            setRepresentativeVisibility(readCoreSelectValue(fields.clientType, 'persona'));
        }
        if (target?.closest('[data-identity-document-type-field="1"]')) {
            syncIdentityDocumentFields();
        }
    });
    [fields.firstName, fields.lastName1, fields.lastName2].forEach((el) => {
        el?.addEventListener('input', syncFullNameFromParts);
        el?.addEventListener('change', syncFullNameFromParts);
    });
    fields.name?.addEventListener('input', syncPortalUsernamePreview);
    portalEmailInput?.addEventListener('input', syncPortalUsernamePreview);
    portalEmailInput?.addEventListener('change', syncPortalUsernamePreview);
    portalGeneratePasswordBtn?.addEventListener('click', () => {
        if (!portalPasswordInput) return;
        const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%*';
        let generated = '';
        for (let i = 0; i < 14; i++) {
            generated += alphabet.charAt(Math.floor(Math.random() * alphabet.length));
        }
        portalPasswordInput.value = generated;
        portalPasswordInput.dispatchEvent(new Event('input', { bubbles: true }));
    });
    portalTogglePasswordBtn?.addEventListener('click', () => {
        if (!portalPasswordInput) return;
        const reveal = portalPasswordInput.type === 'password';
        portalPasswordInput.type = reveal ? 'text' : 'password';
        portalTogglePasswordBtn.setAttribute('aria-label', reveal ? 'Ocultar contraseña' : 'Mostrar contraseña');
        const icon = portalTogglePasswordBtn.querySelector('i');
        if (icon) icon.setAttribute('data-lucide', reveal ? 'eye-off' : 'eye');
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons({ nodes: [portalTogglePasswordBtn] });
        }
    });
    fields.address?.addEventListener('change', tryAutofillAddressMeta);
    fields.address?.addEventListener('blur', tryAutofillAddressMeta);
    fields.address?.addEventListener('input', () => {
        if (fields.latitude) fields.latitude.value = '';
        if (fields.longitude) fields.longitude.value = '';
        if (normalizeAddressKey(fields.address.value) in addressAutofillIndex) {
            tryAutofillAddressMeta();
        }
    });

    openFullButton?.addEventListener('click', () => {
        const clientId = openFullButton.dataset.clientId || '';
        if (!/^\d+$/.test(clientId)) {
            return;
        }
        closeModal();
        if (typeof window.crmOpenEntityDetail === 'function') {
            window.crmOpenEntityDetail('client', clientId);
        } else {
            window.location.href = `admin.php?view=cliente_ficha&id=${encodeURIComponent(clientId)}`;
        }
    });
    if (initialOpenEditId > 0) {
        const button = document.querySelector(`[data-client-action="edit"][data-id="${initialOpenEditId}"]`);
        if (button instanceof HTMLElement) {
            window.setTimeout(() => button.click(), 0);
        }
    } else if (initialOpenCreate) {
        window.setTimeout(() => { void openCreate(); }, 0);
    }
    syncPortalUsernamePreview();
})();
</script>

<script>
(function () {
    const modal = document.getElementById('client-invite-modal');
    if (!modal) return;

    const openModal = () => modal.classList.remove('hidden');
    const closeModal = () => modal.classList.add('hidden');

    document.getElementById('client-invite-button')?.addEventListener('click', openModal);
    document.getElementById('client-invite-close')?.addEventListener('click', closeModal);
    document.getElementById('client-invite-cancel')?.addEventListener('click', closeModal);
})();
</script>

<div id="clients-import-modal" class="hidden fixed inset-0 z-[90]">
    <div id="clients-import-backdrop" class="absolute inset-0 bg-primary/45"></div>
    <div class="relative h-full w-full flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="w-full max-w-2xl rounded-none sm:rounded-lg border border-secondary/20 bg-surface shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 flex items-center justify-between">
                <h3 class="text-xl font-display font-bold tracking-tight text-primary uppercase">Importar clientes CSV</h3>
                <button type="button" id="clients-import-close" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Cerrar</button>
            </div>
            <form
                hx-post="router.php?view=clientes&action=dataport_import&entity=clients"
                hx-target="#import-status"
                hx-swap="innerHTML"
                hx-encoding="multipart/form-data"
                hx-on::after-request="document.getElementById('clients-import-modal')?.classList.add('hidden')"
                enctype="multipart/form-data"
                class="p-6 space-y-4"
            >
                <input id="clients-import-file" type="file" name="file" accept=".csv,text/csv" required data-core-filepond data-core-filepond-allow-image-preview="false" data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="16MB" data-core-filepond-label-idle="Arrastra el CSV de clientes o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" data-core-filepond-expected-types="Solo CSV" class="<?php echo ui_field_classes('file'); ?>">
                <div class="flex items-center justify-end gap-2">
                    <button type="button" id="clients-import-cancel" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Importar CSV</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('clients-import-modal');
    if (!(modal instanceof HTMLElement)) return;
    const openModal = () => {
        modal.classList.remove('hidden');
        if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreFilePond.mount(modal));
        }
    };
    const closeModal = () => modal.classList.add('hidden');
    document.querySelectorAll('[data-clients-import-open="1"]').forEach((button) => button.addEventListener('click', openModal));
    document.getElementById('clients-import-close')?.addEventListener('click', closeModal);
    document.getElementById('clients-import-cancel')?.addEventListener('click', closeModal);
})();
</script>
<script>
(function () {
    const modal = document.getElementById('portal-password-modal');
    const form = document.getElementById('portal-password-form');
    const clientIdInput = document.getElementById('portal-password-client-id');
    const clientNameEl = document.getElementById('portal-password-client-name');
    const passwordInput = document.getElementById('portal-password-new-password');
    const closeBtn = document.getElementById('portal-password-close');
    const cancelBtn = document.getElementById('portal-password-cancel');
    const backdrop = document.getElementById('portal-password-backdrop');
    const triggers = Array.from(document.querySelectorAll('[data-portal-password-trigger]'));

    if (!modal || !form || !clientIdInput || !clientNameEl || !passwordInput) {
        return;
    }

    const openModal = () => modal.classList.remove('hidden');
    const closeModal = (resetForm = true) => {
        modal.classList.add('hidden');
        if (resetForm) {
            clientIdInput.value = '';
            clientNameEl.textContent = '---';
            passwordInput.value = '';
        }
    };

    triggers.forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const clientId = String(trigger.getAttribute('data-client-id') || '').trim();
            const clientName = String(trigger.getAttribute('data-client-name') || 'Cliente').trim();
            const actionUrl = String(trigger.getAttribute('data-action-url') || '').trim();
            if (!/^\d+$/.test(clientId) || actionUrl === '') {
                return;
            }
            clientIdInput.value = clientId;
            clientNameEl.textContent = clientName !== '' ? clientName : 'Cliente';
            form.setAttribute('hx-post', actionUrl);
            if (window.htmx && typeof window.htmx.process === 'function') {
                window.htmx.process(form);
            }
            openModal();
            setTimeout(() => passwordInput.focus(), 10);
        });
    });

    form.addEventListener('submit', () => {
        closeModal(false);
    });
    form.addEventListener('htmx:afterRequest', () => {
        closeModal(true);
    });
    closeBtn?.addEventListener('click', closeModal);
    cancelBtn?.addEventListener('click', closeModal);
})();
</script>
