<?php

require_once dirname(__DIR__, 2) . '/src/Forms/lib.php';

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

formularios_ensure_schema($pdo);

$forms = formularios_get_forms($pdo);
$staffUsers = formularios_get_staff_users($pdo);
$statusOptions = formularios_form_status_options();
$currentUser = $GLOBALS['current_user'] ?? (function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null);
$formulariosPermissions = formularios_permissions($pdo, is_array($currentUser) ? $currentUser : null);
$canOpenSubmissions = $formulariosPermissions['submissions_view'] || $formulariosPermissions['submissions_edit'] || $formulariosPermissions['submissions_gestionar'];
$canOpenBuilder = $formulariosPermissions['builder_view'] || $formulariosPermissions['builder_create'] || $formulariosPermissions['builder_edit'] || $formulariosPermissions['builder_gestionar'];
$canCreateForms = $formulariosPermissions['builder_create'] || $formulariosPermissions['builder_gestionar'];
$canEditForms = $formulariosPermissions['builder_edit'] || $formulariosPermissions['builder_gestionar'];
$canManageForms = $formulariosPermissions['manage_gestionar'];
$canReassignForms = $formulariosPermissions['manage_edit'] || $formulariosPermissions['manage_gestionar'];
$canChangeFormStatus = $formulariosPermissions['manage_gestionar'];
$canDeleteForms = $formulariosPermissions['manage_delete'] || $formulariosPermissions['manage_gestionar'];
$canShareForms = $formulariosPermissions['manage_gestionar'];

$formsStatusFilterOptions = ['' => 'Todos los estados'];
foreach ($statusOptions as $statusKey => $statusMeta) {
    $formsStatusFilterOptions[(string) $statusKey] = (string) ($statusMeta['label'] ?? ucfirst((string) $statusKey));
}
$formsOwnerFilterOptions = ['' => 'Todos los responsables', '0' => 'Sin asignar'];
foreach ($staffUsers as $user) {
    $formsOwnerFilterOptions[(string) ((int) ($user['id'] ?? 0))] = (string) ($user['name'] ?? 'Usuario');
}
$formsLinkFilterOptions = ['' => 'Todos los enlaces', '1' => 'Con enlace', '0' => 'Sin enlace'];

$formsSearch = trim((string) ($_GET['search'] ?? ''));
$formsStatusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if (!array_key_exists($formsStatusFilter, $formsStatusFilterOptions)) {
    $formsStatusFilter = '';
}
$formsOwnerFilter = trim((string) ($_GET['owner'] ?? ''));
if (!array_key_exists($formsOwnerFilter, $formsOwnerFilterOptions)) {
    $formsOwnerFilter = '';
}
$formsLinkFilter = trim((string) ($_GET['link'] ?? ''));
if (!array_key_exists($formsLinkFilter, $formsLinkFilterOptions)) {
    $formsLinkFilter = '';
}
$formsSort = strtolower(trim((string) ($_GET['sort'] ?? 'updated_desc')));
if (!in_array($formsSort, ['updated_desc', 'name_asc', 'status_asc', 'responses_desc'], true)) {
    $formsSort = 'updated_desc';
}
$formsPerPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($formsPerPage, [10, 25, 50, 100], true)) {
    $formsPerPage = 25;
}
$formsPage = max(1, (int) ($_GET['page'] ?? 1));
$formsSearchNeedle = mb_strtolower($formsSearch, 'UTF-8');
$formsFilteredRows = [];

foreach ($forms as $form) {
    $links = formularios_get_public_links($pdo, (int) ($form['id'] ?? 0));
    $mainLink = $links[0] ?? null;
    $publicUrl = $mainLink ? formularios_public_url((string) ($mainLink['token'] ?? '')) : '';
    $statusKey = strtolower(trim((string) ($form['status'] ?? 'draft')));
    $ownerId = (int) ($form['owner_user_id'] ?? 0);
    $searchBlob = mb_strtolower(trim((string) (($form['name'] ?? '') . ' ' . ($form['description'] ?? ''))), 'UTF-8');

    if ($formsSearchNeedle !== '' && !str_contains($searchBlob, $formsSearchNeedle)) {
        continue;
    }
    if ($formsStatusFilter !== '' && $statusKey !== $formsStatusFilter) {
        continue;
    }
    if ($formsOwnerFilter !== '' && (string) $ownerId !== $formsOwnerFilter) {
        continue;
    }
    if ($formsLinkFilter !== '' && ($publicUrl !== '' ? '1' : '0') !== $formsLinkFilter) {
        continue;
    }

    $form['core_list_public_url'] = $publicUrl;
    $form['core_list_status'] = $statusKey;
    $formsFilteredRows[] = $form;
}

usort($formsFilteredRows, static function (array $left, array $right) use ($formsSort): int {
    if ($formsSort === 'name_asc') {
        return strcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
    }
    if ($formsSort === 'status_asc') {
        $statusCompare = strcasecmp((string) ($left['core_list_status'] ?? ''), (string) ($right['core_list_status'] ?? ''));
        return $statusCompare !== 0 ? $statusCompare : strcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
    }
    if ($formsSort === 'responses_desc') {
        return ((int) ($right['submissions_count'] ?? 0)) <=> ((int) ($left['submissions_count'] ?? 0));
    }
    return strcmp((string) ($right['updated_at'] ?? ''), (string) ($left['updated_at'] ?? ''));
});

$formsTotal = count($formsFilteredRows);
$formsTotalPages = max(1, (int) ceil($formsTotal / $formsPerPage));
if ($formsPage > $formsTotalPages) {
    $formsPage = $formsTotalPages;
}
$formsPageRows = array_slice($formsFilteredRows, ($formsPage - 1) * $formsPerPage, $formsPerPage);

$coreListDefinition = new ListDefinition(
    'formularios-manage',
    'Gestionar formularios',
    [
        new ListColumn('formulario', 'Formulario', static fn(array $row): string => '', sortValues: ['asc' => 'name_asc']),
        new ListColumn('asignado', 'Asignado a', static fn(array $row): string => ''),
        new ListColumn('estado', 'Estado', static fn(array $row): string => '', sortValues: ['asc' => 'status_asc']),
        new ListColumn('respuestas', 'Respuestas', static fn(array $row): string => '', sortValues: ['desc' => 'responses_desc']),
        new ListColumn('ultima', 'Última llegada', static fn(array $row): string => '', sortValues: ['desc' => 'updated_desc']),
        new ListColumn('enlace', 'Enlace principal', static fn(array $row): string => ''),
        new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', align: 'right'),
    ],
    [
        new ListFilter('status', 'Estado', 'select', $formsStatusFilterOptions),
        new ListFilter('owner', 'Asignado a', 'select', $formsOwnerFilterOptions),
        new ListFilter('link', 'Enlace', 'select', $formsLinkFilterOptions),
    ],
    search: ListSearch::server('search', 'Buscar por nombre o descripción...', ['form.name', 'form.description']),
    sort: new ListSort(['updated_desc' => 'Actualizado', 'name_asc' => 'Nombre', 'status_asc' => 'Estado', 'responses_desc' => 'Respuestas'], 'updated_desc'),
    pagination: ListPagination::paged([10, 25, 50, 100], 25),
    navigation: new ListNavigation('router.php?view=formularios_manage', 'admin.php?view=formularios_manage'),
    surface: new ListSurface('formularios-manage', 'formularios-manage-grid-v2', contractVersion: 'v2')
);
$coreListState = new ListState(
    search: $formsSearch,
    filters: ['status' => $formsStatusFilter, 'owner' => $formsOwnerFilter, 'link' => $formsLinkFilter],
    sort: $formsSort,
    page: $formsPage,
    perPage: $formsPerPage
);
$coreListResult = new ListResult($formsPageRows, $formsTotal, 'No hay formularios para los filtros actuales.');
$formsListStateQuery = http_build_query([
    'view' => 'formularios_manage',
    'search' => $formsSearch,
    'status' => $formsStatusFilter,
    'owner' => $formsOwnerFilter,
    'link' => $formsLinkFilter,
    'sort' => $formsSort,
    'page' => $formsPage,
    'per_page' => $formsPerPage,
]);
$coreListSurfaceExtraAttributes = [
    'data-formularios-manage-reload' => 'router.php?' . $formsListStateQuery,
    'data-formularios-manage-push-url' => 'admin.php?' . $formsListStateQuery,
];
?>

<style>
    /*
     * SOLO GEOMETRIA. El color de esta pildora salia de aqui -tres reglas
     * `.status-*` con `rgba()` escritos a mano-, y por eso el MISMO estado se
     * veia de dos colores segun el permiso: quien no puede cambiarlo ve el
     * `<span>` de al lado, que ya salia de `ui_badge_classes()`. Ahora el
     * color de los dos sale de `formularios_form_status_options()` y esta
     * hoja conserva lo que la primitiva no da: la capsula de 152 px con
     * versalitas de 10 px que sostiene el ancho de la columna.
     *
     * Ojo con la cascada: esta hoja NO esta en ninguna capa, asi que gana a
     * `@layer utilities`. Cualquier propiedad de color que vuelva aqui
     * volveria a pisar a la primitiva en silencio.
     */
    .formularios-status-badge {
        appearance: none;
        display: inline-flex;
        min-width: 152px;
        padding: 8px 14px;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .08em;
        line-height: 1;
        text-transform: uppercase;
        cursor: pointer;
        outline: none;
        transition: transform .18s ease, filter .18s ease, box-shadow .18s ease;
    }
    .formularios-status-badge:hover {
        transform: translateY(-1px);
        filter: brightness(1.02);
    }
    .formularios-status-badge:focus {
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-tertiary, #2563eb) 16%, transparent);
    }
    .formularios-row-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        opacity: 1;
        transition: opacity .18s ease;
    }
    .formularios-row-action-btn {
        width: 38px;
        height: 38px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(148,163,184,.16);
        border-radius: 10px;
        background: rgba(248,250,252,.96);
        color: #64748b;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .04);
        transition: color .18s ease, border-color .18s ease, background-color .18s ease, transform .18s ease, opacity .18s ease, box-shadow .18s ease;
    }
    .formularios-row-action-btn:hover {
        color: #0f172a;
        border-color: rgba(59,130,246,.22);
        background: #fff;
        transform: translateY(-1px);
        box-shadow: 0 12px 28px rgba(15, 23, 42, .08);
    }
    .formularios-row-action-btn.is-cta {
        background: var(--color-tertiary, #0f172a);
        border-color: transparent;
        color: var(--color-on_primary, #fff);
    }
    .formularios-row-action-btn.is-cta:hover {
        color: var(--color-on_primary, #fff);
        background: color-mix(in srgb, var(--color-tertiary, #0f172a) 90%, white);
        border-color: transparent;
    }
    .formularios-row-action-btn.is-mail:hover {
        color: #0f766e;
        border-color: rgba(13, 148, 136, .26);
        background: rgba(240, 253, 250, .96);
    }
    .formularios-row-action-btn.is-danger:hover {
        color: #dc2626;
        border-color: rgba(220,38,38,.22);
        background: #fff5f5;
    }
    @media (min-width: 768px) {
        .formularios-row-actions {
            opacity: 0;
        }
        .group:hover .formularios-row-actions,
        .group:focus-within .formularios-row-actions {
            opacity: 1;
        }
    }
</style>

<div class="space-y-6">
    <section class="rounded-2xl border border-slate-200 bg-white p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase">Core · Formularios</p>
                <h1 class="text-2xl font-bold text-primary">Gestionar formularios</h1>
                <p class="text-sm text-secondary mt-2">Crea, publica y ordena tus tipos de formulario con el mismo patrón operativo de tablas del CRM.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 justify-end">
                <?php if ($canOpenSubmissions): ?>
                <button
                    hx-get="router.php?view=formularios_submissions"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=formularios_submissions"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >
                    <i data-lucide="inbox" class="w-4 h-4"></i>Ver respuestas
                </button>
                <?php endif; ?>
                <?php if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso') && $gestor_modulos->tienePermiso('crm_core', 'configuracion_campos.ver', isset($current_group_id) ? (int) $current_group_id : null)): ?>
                <button
                    type="button"
                    hx-get="router.php?view=configuracion_campos&from=formularios&entity_type=form"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=configuracion_campos&entity_type=form"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >
                    <i data-lucide="list" class="w-4 h-4"></i>Zona de campos
                </button>
                <?php endif; ?>
                <?php if ($canCreateForms && $canOpenBuilder): ?>
                <button
                    hx-get="router.php?view=formularios_builder"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=formularios_builder"
                    class="<?php echo ui_button_classes('primary', 'md'); ?>"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>Nuevo formulario
                </button>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php ob_start(); ?>
                    <?php foreach ($formsPageRows as $form): ?>
                        <?php
                        $jsonAttrFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP;
                        $publicUrl = (string) ($form['core_list_public_url'] ?? '');
                        $htmlSnippet = $publicUrl !== '' ? formularios_public_embed_iframe_html($publicUrl, (string) ($form['name'] ?? 'Formulario')) : '';
                        $phpSnippet = $publicUrl !== '' ? formularios_public_embed_php_snippet($publicUrl, (string) ($form['name'] ?? 'Formulario')) : '';
                        $jsSnippet = $publicUrl !== '' ? formularios_public_embed_js_snippet($publicUrl, (string) ($form['name'] ?? 'Formulario'), 920, 'crm-formulario-' . (int) $form['id']) : '';
                        $formName = (string) ($form['name'] ?? 'Formulario');
                        $formNameJson = json_encode($formName, $jsonAttrFlags);
                        $publicUrlJson = json_encode((string) $publicUrl, $jsonAttrFlags);
                        $htmlSnippetJson = json_encode((string) $htmlSnippet, $jsonAttrFlags);
                        $phpSnippetJson = json_encode((string) $phpSnippet, $jsonAttrFlags);
                        $jsSnippetJson = json_encode((string) $jsSnippet, $jsonAttrFlags);
                        $openEmbedJs = 'formulariosOpenEmbedModal(' . $formNameJson . ', ' . $publicUrlJson . ', ' . $htmlSnippetJson . ', ' . $phpSnippetJson . ', ' . $jsSnippetJson . ')';
                        $openEmailJs = 'formulariosOpenEmailModal(' . (int) $form['id'] . ', ' . $formNameJson . ', ' . $publicUrlJson . ')';
                        $statusKey = strtolower(trim((string) ($form['status'] ?? 'draft')));
                        $statusMeta = $statusOptions[$statusKey] ?? $statusOptions['draft'];
                        $ownerId = (int) ($form['owner_user_id'] ?? 0);
                        $searchBlob = mb_strtolower(trim((string) (($form['name'] ?? '') . ' ' . ($form['description'] ?? ''))));
                        ?>
                        <tr
                            data-core-list-row="<?php echo (int) ($form['id'] ?? 0); ?>"
                            class="group hover:bg-neutral/30 transition-all duration-200"
                            data-row-search="<?php echo s($searchBlob); ?>"
                            data-row-status="<?php echo s($statusKey); ?>"
                            data-row-owner="<?php echo $ownerId; ?>"
                            data-row-link="<?php echo $publicUrl !== '' ? '1' : '0'; ?>"
                            data-row-updated="<?php echo s((string) ($form['updated_at'] ?? '')); ?>"
                            data-row-name="<?php echo s(mb_strtolower((string) ($form['name'] ?? ''))); ?>"
                            data-row-responses="<?php echo (int) ($form['submissions_count'] ?? 0); ?>"
                        >
                            <td data-core-list-column="formulario" class="px-6 py-5 align-top">
                                <div class="space-y-2">
                                    <?php if ($canOpenBuilder): ?>
                                    <button
                                        hx-get="router.php?view=formularios_builder&id=<?php echo (int) $form['id']; ?>"
                                        hx-target="#main-content"
                                        hx-push-url="admin.php?view=formularios_builder&id=<?php echo (int) $form['id']; ?>"
                                        class="block text-[1.05rem] font-semibold text-primary transition hover:text-tertiary text-left"
                                    ><?php echo s((string) ($form['name'] ?? 'Formulario')); ?></button>
                                    <?php else: ?>
                                    <p class="text-[1.05rem] font-semibold text-primary"><?php echo s((string) ($form['name'] ?? 'Formulario')); ?></p>
                                    <?php endif; ?>
                                    <p class="text-sm text-secondary"><?php echo s(trim((string) ($form['description'] ?? '')) !== '' ? (string) ($form['description'] ?? '') : 'Sin descripción todavía.'); ?></p>
                                </div>
                            </td>
                            <td data-core-list-column="asignado" class="px-6 py-5 align-top">
                                <?php if ($canReassignForms): ?>
                                <select
                                    data-core-select
                                    data-core-select-placeholder="Responsable"
                                    class="min-w-[220px] <?php echo ui_field_classes('select'); ?>"
                                    onchange="formulariosUpdateFormMeta(<?php echo (int) $form['id']; ?>, { owner_user_id: this.value }); this.closest('tr').dataset.rowOwner = this.value || '0';"
                                >
                                    <option value="0" <?php echo $ownerId <= 0 ? 'selected' : ''; ?>>Sin asignar</option>
                                    <?php foreach ($staffUsers as $user): ?>
                                        <option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo $ownerId === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <p class="text-sm text-primary"><?php echo s((string) ($form['owner_name'] ?? 'Sin asignar')); ?></p>
                                <?php endif; ?>
                            </td>
                            <td data-core-list-column="estado" class="px-6 py-5 align-top">
                                <?php if ($canChangeFormStatus): ?>
                                <select
                                    class="formularios-status-badge <?php echo s((string) ($statusMeta['skin'] ?? '')); ?>"
                                    onchange="formulariosUpdateFormMeta(<?php echo (int) $form['id']; ?>, { status: this.value }); this.closest('tr').dataset.rowStatus = this.value || 'draft'; formulariosManageUpdateStatusBadge(this);"
                                >
                                    <?php foreach ($statusOptions as $optionKey => $optionMeta): ?>
                                        <option value="<?php echo s($optionKey); ?>" <?php echo $statusKey === $optionKey ? 'selected' : ''; ?>><?php echo s((string) ($optionMeta['label'] ?? ucfirst($optionKey))); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <span class="<?php echo s((string) ($statusMeta['class'] ?? ui_badge_classes('slate', 'soft', 'sm'))); ?>">
                                    <?php echo s((string) ($statusMeta['label'] ?? 'Borrador')); ?>
                                </span>
                                <?php endif; ?>
                            </td>
                            <td data-core-list-column="respuestas" class="px-6 py-5 text-sm text-primary"><?php echo (int) ($form['submissions_count'] ?? 0); ?></td>
                            <td data-core-list-column="ultima" class="px-6 py-5 text-sm text-secondary"><?php echo s((string) (($form['last_submission_at'] ?? '') !== '' ? $form['last_submission_at'] : 'Sin envíos')); ?></td>
                            <td data-core-list-column="enlace" class="px-6 py-5 text-sm">
                                <?php if ($publicUrl !== ''): ?>
                                    <?php if ($canShareForms): ?>
                                    <button type="button" class="<?php echo ui_button_classes('primary', 'md'); ?>" onclick='navigator.clipboard.writeText(<?php echo json_encode($publicUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>); formulariosToast("success", "Enlace copiado.");'>
                                        <i data-lucide="copy" class="w-4 h-4"></i>
                                        <span class="label-mono text-[10px] uppercase tracking-[0.18em]">Copiar</span>
                                    </button>
                                    <?php else: ?>
                                    <span class="text-secondary">Enlace activo</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($canShareForms): ?>
                                    <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" onclick="formulariosCreateLink(<?php echo (int) $form['id']; ?>)">
                                        <i data-lucide="link" class="w-4 h-4"></i>
                                        <span class="label-mono text-[10px] uppercase tracking-[0.18em]">Crear enlace</span>
                                    </button>
                                    <?php else: ?>
                                    <span class="text-secondary">Sin enlace</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td data-core-list-column="acciones" class="px-6 py-5">
                                <div class="formularios-row-actions">
                                    <?php if ($publicUrl !== '' && $canShareForms): ?>
                                        <button
                                            type="button"
                                            class="formularios-row-action-btn"
                                            title="Copiar snippet embebible"
                                            onclick="<?php echo s($openEmbedJs); ?>"
                                        ><i data-lucide="code-2" class="w-4 h-4"></i></button>
                                    <?php endif; ?>
                                    <?php if ($canOpenBuilder && $canEditForms): ?>
                                    <button
                                        hx-get="router.php?view=formularios_builder&id=<?php echo (int) $form['id']; ?>"
                                        hx-target="#main-content"
                                        hx-push-url="admin.php?view=formularios_builder&id=<?php echo (int) $form['id']; ?>"
                                        class="formularios-row-action-btn"
                                        title="Editar formulario"
                                    ><i data-lucide="square-pen" class="w-4 h-4"></i></button>
                                    <?php endif; ?>
                                    <?php if ($canShareForms): ?>
                                    <button
                                        type="button"
                                        class="formularios-row-action-btn"
                                        title="<?php echo $publicUrl !== '' ? 'Regenerar enlace' : 'Crear enlace'; ?>"
                                        onclick="formulariosCreateLink(<?php echo (int) $form['id']; ?>)"
                                    ><i data-lucide="link" class="w-4 h-4"></i></button>
                                    <button
                                        type="button"
                                        class="formularios-row-action-btn is-mail"
                                        title="Enviar por correo"
                                        onclick="<?php echo s($openEmailJs); ?>"
                                    ><i data-lucide="mail" class="w-4 h-4"></i></button>
                                    <?php endif; ?>
                                    <?php if ($canDeleteForms): ?>
                                    <button
                                        type="button"
                                        class="formularios-row-action-btn is-danger"
                                        title="Archivar"
                                        onclick="formulariosArchiveForm(<?php echo (int) $form['id']; ?>)"
                                    ><i data-lucide="archive" class="w-4 h-4"></i></button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
    <div class="grid gap-3 sm:grid-cols-2">
        <label class="space-y-2 text-sm text-secondary">Estado
            <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                <?php foreach ($formsStatusFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $formsStatusFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="space-y-2 text-sm text-secondary">Asignado a
            <select name="owner" data-core-select class="<?php echo ui_field_classes('select'); ?>">
                <?php foreach ($formsOwnerFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $formsOwnerFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="space-y-2 text-sm text-secondary">Enlace
            <select name="link" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                <?php foreach ($formsLinkFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $formsLinkFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
        </label>
    </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php
    // CRMUI-040: 7 columnas flexibles sin anchos fijos; ancho de confort reducido de 1200 a 900px.
    $coreListTableClass = 'w-full min-w-[900px] border-collapse text-left';
    $coreListTableBodyClass = 'divide-y divide-secondary/10 bg-white';
    $coreListModeNavHtml = '';
    include dirname(__DIR__) . '/partials/core_list_complete.php';
    ?>
</div>

<div id="formularios-email-modal" class="fixed inset-0 z-[90] hidden">
    <div class="absolute inset-0 bg-slate-950/45 backdrop-blur-xs" data-email-modal-close="1"></div>
    <div class="relative z-[91] flex min-h-full items-center justify-center p-4">
        <div class="w-full max-w-lg rounded-3xl border border-secondary/10 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-secondary/10 px-6 py-5">
                <div>
                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Enviar formulario</p>
                    <h3 class="mt-2 text-xl font-semibold text-primary" id="formularios-email-title">Invitar por correo</h3>
                    <p class="mt-2 text-sm text-secondary">Se enviará un correo HTML con el botón directo al formulario público.</p>
                </div>
                <button type="button" class="<?php echo ui_button_classes('secondary', 'md', true); ?>" data-email-modal-close="1">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <form id="formularios-email-form" class="space-y-5 px-6 py-6">
                <input type="hidden" name="form_id" id="formularios-email-form-id" value="0">
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 px-4 py-3">
                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Formulario</p>
                    <p id="formularios-email-form-name" class="mt-2 text-base font-semibold text-primary">Formulario</p>
                </div>
                <label class="block">
                    <span class="label-mono mb-2 block text-[10px] uppercase tracking-[0.18em] text-secondary">Correo destinatario</span>
                    <input id="formularios-email-input" name="email" type="email" required placeholder="cliente@dominio.com" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <div id="formularios-email-public-url-wrap" class="hidden rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-3">
                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-emerald-700">Enlace actual</p>
                    <p id="formularios-email-public-url" class="mt-2 break-all text-sm text-emerald-900"></p>
                </div>
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                    <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-email-modal-close="1">Cancelar</button>
                    <button type="submit" id="formularios-email-submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                        <i data-lucide="send" class="w-4 h-4"></i>
                        <span>Enviar correo</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="formularios-embed-modal" class="fixed inset-0 z-[90] hidden">
    <div class="absolute inset-0 bg-slate-950/45 backdrop-blur-xs" data-embed-modal-close="1"></div>
    <div class="relative z-[91] flex min-h-full items-center justify-center p-4">
        <div class="w-full max-w-6xl rounded-3xl border border-secondary/10 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-secondary/10 px-6 py-5">
                <div>
                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Integración externa</p>
                    <h3 class="mt-2 text-xl font-semibold text-primary" id="formularios-embed-title">Snippet embebible</h3>
                    <p class="mt-2 text-sm text-secondary">Copia y pega el formulario en una web HTML o PHP externa usando su enlace público.</p>
                </div>
                <button type="button" class="<?php echo ui_button_classes('secondary', 'md', true); ?>" data-embed-modal-close="1">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="space-y-5 px-6 py-6">
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 px-4 py-3">
                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">URL pública</p>
                    <p id="formularios-embed-public-url" class="mt-2 break-all text-sm text-primary"></p>
                </div>
                <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">HTML</p>
                                <p class="text-sm text-secondary mt-1">Ideal para webs estáticas o CMS que acepten código embebido.</p>
                            </div>
                            <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-copy-target="formularios-embed-html">Copiar HTML</button>
                        </div>
                        <textarea id="formularios-embed-html" readonly rows="11" class="text-xs <?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?>"></textarea>
                    </div>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">PHP</p>
                                <p class="text-sm text-secondary mt-1">Útil si prefieres definir la URL del formulario en una variable PHP.</p>
                            </div>
                            <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-copy-target="formularios-embed-php">Copiar PHP</button>
                        </div>
                        <textarea id="formularios-embed-php" readonly rows="11" class="text-xs <?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?>"></textarea>
                    </div>
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">JavaScript</p>
                                <p class="text-sm text-secondary mt-1">Genera el iframe desde un contenedor, útil cuando insertas bloques por script.</p>
                            </div>
                            <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-copy-target="formularios-embed-js">Copiar JS</button>
                        </div>
                        <textarea id="formularios-embed-js" readonly rows="11" class="text-xs <?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?>"></textarea>
                    </div>
                </div>
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-sm text-emerald-900">
                    Si la web contenedora es estrecha, deja el <code>width:100%</code> y ajusta solo el <code>min-height</code>.
                </div>
            </div>
        </div>
    </div>
</div>

<?php
    // Viaja como dato y no como isla PHP dentro de un literal JavaScript: asi
    // un fragmento HTMX siempre entrega un script completo y verificable. Es
    // el mismo criterio que `views/formularios/submissions.php`.
    $formulariosManageStatusSkins = [];
    foreach ($statusOptions as $statusOptionKey => $statusOptionMeta) {
        $formulariosManageStatusSkins[(string) $statusOptionKey] = (string) ($statusOptionMeta['skin'] ?? '');
    }
?>
<script type="application/json" id="formularios-manage-status-skin-json"><?php echo json_encode(
    $formulariosManageStatusSkins,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
); ?></script>

<script>
function parseFormulariosJson(text) {
    const raw = String(text == null ? '' : text).trim();
    if (!raw) {
        throw new Error('Respuesta vacia.');
    }
    try {
        return JSON.parse(raw);
    } catch (error) {
        const start = raw.indexOf('{');
        const end = raw.lastIndexOf('}');
        if (start !== -1 && end !== -1 && end > start) {
            return JSON.parse(raw.slice(start, end + 1));
        }
        throw error;
    }
}

function formulariosToast(type, message) {
    if (window.CorePines && typeof window.CorePines.toast === 'function') {
        window.CorePines.toast({ type: type, message: message });
        return;
    }
    if (message) {
        alert(message);
    }
}

function formulariosRequest(url, payload) {
    const fd = new FormData();
    Object.keys(payload || {}).forEach(function (key) {
        const value = payload[key];
        fd.append(key, value == null ? '' : String(value));
    });
    return fetch(url, {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (response) {
        return response.text();
    }).then(parseFormulariosJson);
}

function formulariosReloadManage() {
    if (typeof window.formulariosManageRefresh === 'function') {
        window.formulariosManageRefresh();
        return;
    }
    if (window.CRMSpaces && typeof window.CRMSpaces.reload === 'function' && window.CRMSpaces.reload('router.php?view=formularios_manage')) {
        return;
    }
    if (typeof window.crmReloadMainContent === 'function' && window.crmReloadMainContent('router.php?view=formularios_manage', 'admin.php?view=formularios_manage')) {
        return;
    }
    window.location.reload();
}

function formulariosArchiveForm(id) {
    if (!window.confirm('Se archivará el formulario. Las respuestas históricas seguirán vivas. ¿Continuar?')) return;
    formulariosRequest('router.php?view=formularios_manage&action=delete_form&ajax=1', { id: id })
        .then(function (data) {
            if (data && data.ok) {
                formulariosToast('success', data.msg || 'Formulario archivado.');
                formulariosReloadManage();
                return;
            }
            formulariosToast('error', (data && (data.msg || data.error)) || 'No se pudo archivar.');
        })
        .catch(function () {
            formulariosToast('error', 'No se pudo archivar.');
        });
}

function formulariosCreateLink(formId) {
    const sourceLabel = window.prompt('Procedencia del enlace (opcional):', 'General');
    if (sourceLabel === null) {
        return;
    }
    formulariosRequest('router.php?view=formularios_manage&action=save_public_link&ajax=1', {
        form_id: formId,
        source_label: sourceLabel
    }).then(function (data) {
        if (data && data.ok && data.public_url) {
            navigator.clipboard.writeText(data.public_url);
            formulariosToast('success', 'Enlace creado y copiado.');
            formulariosReloadManage();
            return;
        }
        formulariosToast('error', (data && (data.msg || data.error)) || 'No se pudo crear el enlace.');
    }).catch(function () {
        formulariosToast('error', 'No se pudo crear el enlace.');
    });
}

function formulariosUpdateFormMeta(id, payload) {
    const requestPayload = Object.assign({ id: id }, payload || {});
    return formulariosRequest('router.php?view=formularios_manage&action=update_form_meta&ajax=1', requestPayload)
        .then(function (data) {
            if (data && data.ok) {
                formulariosToast('success', data.msg || 'Formulario actualizado.');
                if (typeof window.formulariosManageRefresh === 'function') {
                    window.formulariosManageRefresh();
                }
                return data;
            }
            formulariosToast('error', (data && (data.msg || data.error)) || 'No se pudo actualizar.');
            return data;
        })
        .catch(function () {
            formulariosToast('error', 'No se pudo actualizar.');
            return null;
        });
}

/*
 * El repintado usa LOS MISMOS colores que el servidor, publicados como dato
 * JSON por `formularios_form_status_options()`. Antes intercambiaba
 * `status-draft`/`status-published`/`status-archived`, tres modificadores que
 * solo existian en el `<style>` de esta vista.
 */
function formulariosManageStatusSkins() {
    const node = document.getElementById('formularios-manage-status-skin-json');
    if (!node) {
        return {};
    }
    try {
        const parsed = parseFormulariosJson(node.textContent || '{}');
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (error) {
        return {};
    }
}

function formulariosManageUpdateStatusBadge(selectNode) {
    if (!selectNode) {
        return;
    }
    const skins = formulariosManageStatusSkins();
    Object.keys(skins).forEach(function (key) {
        String(skins[key] || '').split(/\s+/).filter(Boolean).forEach(function (token) {
            selectNode.classList.remove(token);
        });
    });
    const siguiente = String(skins[String(selectNode.value || 'draft')] || '');
    siguiente.split(/\s+/).filter(Boolean).forEach(function (token) {
        selectNode.classList.add(token);
    });
}

function formulariosOpenEmailModal(formId, formName, publicUrl) {
    const modal = document.getElementById('formularios-email-modal');
    const formIdInput = document.getElementById('formularios-email-form-id');
    const formNameNode = document.getElementById('formularios-email-form-name');
    const emailInput = document.getElementById('formularios-email-input');
    const titleNode = document.getElementById('formularios-email-title');
    const urlWrap = document.getElementById('formularios-email-public-url-wrap');
    const urlNode = document.getElementById('formularios-email-public-url');
    if (!modal || !formIdInput || !formNameNode || !emailInput || !titleNode || !urlWrap || !urlNode) {
        return;
    }
    formIdInput.value = String(formId || 0);
    formNameNode.textContent = String(formName || 'Formulario');
    titleNode.textContent = 'Enviar "' + String(formName || 'Formulario') + '"';
    emailInput.value = '';
    urlNode.textContent = String(publicUrl || '');
    urlWrap.classList.toggle('hidden', !publicUrl);
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    window.requestAnimationFrame(function () {
        emailInput.focus();
    });
}

function formulariosCloseEmailModal() {
    const modal = document.getElementById('formularios-email-modal');
    const form = document.getElementById('formularios-email-form');
    if (modal) {
        modal.classList.add('hidden');
    }
    if (form) {
        form.reset();
    }
    document.body.classList.remove('overflow-hidden');
}

function formulariosOpenEmbedModal(formName, publicUrl, htmlSnippet, phpSnippet, jsSnippet) {
    const modal = document.getElementById('formularios-embed-modal');
    const titleNode = document.getElementById('formularios-embed-title');
    const urlNode = document.getElementById('formularios-embed-public-url');
    const htmlNode = document.getElementById('formularios-embed-html');
    const phpNode = document.getElementById('formularios-embed-php');
    const jsNode = document.getElementById('formularios-embed-js');
    if (!modal || !titleNode || !urlNode || !htmlNode || !phpNode || !jsNode) {
        return;
    }
    titleNode.textContent = 'Integrar "' + String(formName || 'Formulario') + '"';
    urlNode.textContent = String(publicUrl || '');
    htmlNode.value = String(htmlSnippet || '');
    phpNode.value = String(phpSnippet || '');
    jsNode.value = String(jsSnippet || '');
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
    }
}

function formulariosCloseEmbedModal() {
    const modal = document.getElementById('formularios-embed-modal');
    if (modal) {
        modal.classList.add('hidden');
    }
    document.body.classList.remove('overflow-hidden');
}

(function () {
    const root = document.querySelector('[data-core-list="formularios-manage"]');
    if (!root) {
        return;
    }

    const emailModal = document.getElementById('formularios-email-modal');
    const emailForm = document.getElementById('formularios-email-form');
    const emailSubmit = document.getElementById('formularios-email-submit');
    const embedModal = document.getElementById('formularios-embed-modal');

    if (emailModal) {
        emailModal.querySelectorAll('[data-email-modal-close="1"]').forEach(function (node) {
            node.addEventListener('click', formulariosCloseEmailModal);
        });
    }

    if (embedModal) {
        embedModal.querySelectorAll('[data-embed-modal-close="1"]').forEach(function (node) {
            node.addEventListener('click', formulariosCloseEmbedModal);
        });
        embedModal.querySelectorAll('[data-copy-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                const targetId = String(button.getAttribute('data-copy-target') || '');
                const targetNode = targetId ? document.getElementById(targetId) : null;
                if (!targetNode) {
                    return;
                }
                navigator.clipboard.writeText(String(targetNode.value || ''))
                    .then(function () {
                        formulariosToast('success', 'Snippet copiado.');
                    })
                    .catch(function () {
                        formulariosToast('error', 'No se pudo copiar el snippet.');
                    });
            });
        });
    }

    if (emailForm) {
        emailForm.addEventListener('submit', function (event) {
            event.preventDefault();
            if (emailSubmit) {
                emailSubmit.disabled = true;
            }
            const payload = {
                form_id: document.getElementById('formularios-email-form-id') ? document.getElementById('formularios-email-form-id').value : '0',
                email: document.getElementById('formularios-email-input') ? document.getElementById('formularios-email-input').value : ''
            };
            formulariosRequest('router.php?view=formularios_manage&action=send_public_link_email&ajax=1', payload)
                .then(function (data) {
                    if (data && data.ok) {
                        formulariosToast('success', data.msg || 'Correo enviado.');
                        formulariosCloseEmailModal();
                        return;
                    }
                    formulariosToast('error', (data && (data.msg || data.error)) || 'No se pudo enviar el correo.');
                })
                .catch(function () {
                    formulariosToast('error', 'No se pudo enviar el correo.');
                })
                .finally(function () {
                    if (emailSubmit) {
                        emailSubmit.disabled = false;
                    }
                });
        });
    }

    if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
    }

    window.formulariosManageRefresh = function () {
        const reloadUrl = String(root.dataset.formulariosManageReload || '');
        const pushUrl = String(root.dataset.formulariosManagePushUrl || '');
        const target = String(root.dataset.coreListTarget || '#main-content');
        const swap = String(root.dataset.coreListSwap || 'innerHTML');
        if (!reloadUrl) {
            return;
        }
        if (window.CRMSpaces && typeof window.CRMSpaces.reload === 'function' && window.CRMSpaces.reload(reloadUrl, pushUrl, { swap: swap })) {
            return;
        }
        if (window.htmx && typeof window.htmx.ajax === 'function') {
            window.htmx.ajax('GET', reloadUrl, { target: target, swap: swap });
            return;
        }
        window.location.href = pushUrl || reloadUrl;
    };
})();
</script>
