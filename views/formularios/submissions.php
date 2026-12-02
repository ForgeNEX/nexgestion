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

$submissions = formularios_get_submissions($pdo, ['include_payload' => false]);
$forms = formularios_get_form_options($pdo);
$staffUsers = formularios_get_staff_users($pdo);
$statusOptions = formularios_submission_status_options($pdo);
$currentUser = $GLOBALS['current_user'] ?? (function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null);
$currentUserId = (int) ($currentUser['id'] ?? 0);
$formulariosPermissions = formularios_permissions(
    $pdo,
    is_array($currentUser) ? $currentUser : null,
    isset($gestor_modulos) && $gestor_modulos instanceof \App\Modulos\GestorModulos ? $gestor_modulos : null
);
$canOpenManage = $formulariosPermissions['manage_view'] || $formulariosPermissions['manage_edit'] || $formulariosPermissions['manage_gestionar'];
$canOpenBuilder = $formulariosPermissions['builder_view'] || $formulariosPermissions['builder_create'] || $formulariosPermissions['builder_edit'] || $formulariosPermissions['builder_gestionar'];
$canCreateForms = $formulariosPermissions['builder_create'] || $formulariosPermissions['builder_gestionar'];
$canEditSubmissions = $formulariosPermissions['submissions_edit'] || $formulariosPermissions['submissions_gestionar'];
$canDeleteSubmissions = $formulariosPermissions['submissions_delete'] || $formulariosPermissions['submissions_gestionar'];
$canManageSubmissionStatuses = $formulariosPermissions['submissions_gestionar'];
$canBulkEditSubmissions = $canEditSubmissions || $canDeleteSubmissions;
$formQuickView = strtolower(trim((string) ($_GET['quick_view'] ?? '')));
if (!in_array($formQuickView, ['all', 'unassigned', 'today', 'pending', 'mine'], true)) {
    $formQuickView = 'all';
}

$submissionFormOptions = ['' => 'Todos los formularios'];
foreach ($forms as $form) {
    $submissionFormOptions[(string) ((int) ($form['id'] ?? 0))] = (string) ($form['name'] ?? 'Formulario');
}
$submissionStatusOptions = ['' => 'Todos los estados'];
foreach ($statusOptions as $statusKey => $statusMeta) {
    $submissionStatusOptions[(string) $statusKey] = (string) ($statusMeta['label'] ?? ucfirst((string) $statusKey));
}
$submissionAssigneeOptions = ['' => 'Todos los asignados', '0' => 'Sin asignar'];
foreach ($staffUsers as $user) {
    $submissionAssigneeOptions[(string) ((int) ($user['id'] ?? 0))] = (string) ($user['name'] ?? 'Usuario');
}
$submissionRelationOptions = [
    '' => 'Todas las relaciones',
    'matched_client' => 'Cliente',
    'matched_prospect' => 'Prospecto',
    'needs_review' => 'Revisión',
    'unmatched' => 'Sin vincular',
];
$submissionSearch = trim((string) ($_GET['search'] ?? ''));
$submissionFormFilter = trim((string) ($_GET['form'] ?? ''));
if (!array_key_exists($submissionFormFilter, $submissionFormOptions)) $submissionFormFilter = '';
$submissionStatusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if (!array_key_exists($submissionStatusFilter, $submissionStatusOptions)) $submissionStatusFilter = '';
$submissionAssigneeFilter = trim((string) ($_GET['assignee'] ?? ''));
if (!array_key_exists($submissionAssigneeFilter, $submissionAssigneeOptions)) $submissionAssigneeFilter = '';
$submissionRelationFilter = strtolower(trim((string) ($_GET['relation'] ?? '')));
if (!array_key_exists($submissionRelationFilter, $submissionRelationOptions)) $submissionRelationFilter = '';
$submissionSort = strtolower(trim((string) ($_GET['sort'] ?? 'date_desc')));
if (!in_array($submissionSort, ['date_desc', 'form_asc', 'status_asc', 'name_asc'], true)) $submissionSort = 'date_desc';
$submissionPerPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($submissionPerPage, [10, 25, 50, 100], true)) $submissionPerPage = 25;
$submissionPage = max(1, (int) ($_GET['page'] ?? 1));
$submissionSearchNeedle = mb_strtolower($submissionSearch, 'UTF-8');
$submissionToday = date('Y-m-d');
$filteredSubmissions = [];

foreach ($submissions as $submission) {
    $summary = json_decode((string) ($submission['summary_json'] ?? '{}'), true);
    $summary = is_array($summary) ? $summary : [];
    $nameValue = (string) (($summary['name'] ?? '') !== '' ? $summary['name'] : ($submission['submitter_name'] ?? ''));
    $emailValue = (string) ($submission['submitter_email'] ?? '');
    $sourceValue = (string) (($submission['source_label'] ?? '') !== '' ? $submission['source_label'] : 'General');
    $statusKey = strtolower(trim((string) ($submission['status'] ?? 'received')));
    $assignedUserId = (int) ($submission['assigned_user_id'] ?? 0);
    $relationKey = strtolower(trim((string) ($submission['relation_status'] ?? 'unmatched')));
    $searchBlob = mb_strtolower(trim($nameValue . ' ' . $emailValue . ' ' . (string) ($submission['form_name'] ?? '') . ' ' . $sourceValue), 'UTF-8');
    $submittedDay = substr((string) ($submission['submitted_at'] ?? ''), 0, 10);
    $matchesQuickView = match ($formQuickView) {
        'unassigned' => $assignedUserId === 0,
        'today' => $submittedDay === $submissionToday,
        'pending' => !in_array($statusKey, ['reviewed', 'archived'], true),
        'mine' => $assignedUserId === $currentUserId,
        default => true,
    };
    if (
        !$matchesQuickView
        || ($submissionSearchNeedle !== '' && !str_contains($searchBlob, $submissionSearchNeedle))
        || ($submissionFormFilter !== '' && (string) ((int) ($submission['form_id'] ?? 0)) !== $submissionFormFilter)
        || ($submissionStatusFilter !== '' && $statusKey !== $submissionStatusFilter)
        || ($submissionAssigneeFilter !== '' && (string) $assignedUserId !== $submissionAssigneeFilter)
        || ($submissionRelationFilter !== '' && $relationKey !== $submissionRelationFilter)
    ) {
        continue;
    }
    $submission['core_list_summary'] = $summary;
    $submission['core_list_name'] = $nameValue;
    $submission['core_list_email'] = $emailValue;
    $submission['core_list_source'] = $sourceValue;
    $submission['core_list_status'] = $statusKey;
    $submission['core_list_assignee'] = $assignedUserId;
    $filteredSubmissions[] = $submission;
}

usort($filteredSubmissions, static function (array $left, array $right) use ($submissionSort): int {
    return match ($submissionSort) {
        'form_asc' => strcasecmp((string) ($left['form_name'] ?? ''), (string) ($right['form_name'] ?? '')),
        'status_asc' => strcasecmp((string) ($left['core_list_status'] ?? ''), (string) ($right['core_list_status'] ?? '')),
        'name_asc' => strcasecmp((string) ($left['core_list_name'] ?? ''), (string) ($right['core_list_name'] ?? '')),
        default => strcmp((string) ($right['submitted_at'] ?? ''), (string) ($left['submitted_at'] ?? '')),
    };
});
$submissionTotal = count($filteredSubmissions);
$submissionTotalPages = max(1, (int) ceil($submissionTotal / $submissionPerPage));
if ($submissionPage > $submissionTotalPages) $submissionPage = $submissionTotalPages;
$submissionPageRows = array_slice($filteredSubmissions, ($submissionPage - 1) * $submissionPerPage, $submissionPerPage);
?>

<div class="space-y-6">
    <?php
        /*
         * CoreHero en vez de cabecera propia. La que había aquí era un
         * `<section class="rounded-2xl border border-slate-200 bg-white p-6">`
         * escrito a mano, con `border-slate-200` y `bg-white` -matices de
         * Tailwind en vez de tokens del tema- reexpresando lo que el partial ya
         * resuelve: identidad, descripción, acento y slot de acciones. La piel
         * la pone ahora `views/partials/module_hero.php` y Theme V2; esta vista
         * sólo aporta textos y las acciones ya autorizadas.
         *
         * Las tres acciones conservan permiso, ruta, target y `hx-push-url`
         * intactos: el slot recibe HTML del dominio y el partial NO lo
         * reescapa, así que aquí no entra ningún dato de usuario sin escapar.
         */
        ob_start();
    ?>
        <?php if ($canOpenManage): ?>
        <button
            hx-get="router.php?view=formularios_manage"
            hx-target="#main-content"
            hx-push-url="admin.php?view=formularios_manage"
            class="<?php echo ui_button_classes('secondary', 'md'); ?>"
        >
            <i data-lucide="settings-2" class="w-4 h-4"></i>Gestionar formularios
        </button>
        <?php endif; ?>
        <?php if ($canOpenBuilder && $canCreateForms): ?>
        <button
            hx-get="router.php?view=formularios_builder"
            hx-target="#main-content"
            hx-push-url="admin.php?view=formularios_builder"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >
            <i data-lucide="plus" class="w-4 h-4"></i>Nuevo formulario
        </button>
        <?php endif; ?>
        <?php if ($canManageSubmissionStatuses): ?>
        <button
            type="button"
            onclick="formulariosOpenStatusesManager()"
            class="<?php echo ui_button_classes('secondary', 'md'); ?>"
        >
            <i data-lucide="tags" class="w-4 h-4"></i>Editar estados
        </button>
        <?php endif; ?>
    <?php
        $moduleHeroActionsHtml = trim((string) ob_get_clean());
        $moduleHeroKey = 'default';
        $moduleHeroTitle = 'Formularios recibidos';
        $moduleHeroDescription = 'Respuestas públicas con gestión inline de asignación, estado y acceso rápido al detalle.';
        $moduleHeroOnCanvas = true;
        include dirname(__DIR__) . '/partials/module_hero.php';
    ?>

    <?php ob_start(); ?>
    <?php
    /*
     * SELECCION UNICA. Las cinco vistas rapidas escriben el MISMO parametro
     * `quick_view` y el activo sale de comparar una sola variable: nunca hay
     * dos. Es una barra de pestanas, aunque se llame "filtro", asi que su
     * forma es `segment` sobre pista.
     *
     * El selector "Seleccionar pagina" que la acompana NO es parte de la
     * barra -es una casilla independiente, combinable con cualquier vista-,
     * asi que se queda fuera de la pista.
     */
    ?>
    <div class="flex flex-wrap items-center gap-2" id="submissions-quick-views">
        <?php if ($canBulkEditSubmissions): ?>
            <label class="inline-flex h-10 items-center gap-2 rounded-md border border-secondary/20 bg-surface px-3 label-mono text-[10px] text-primary">
                <input type="checkbox" data-core-list-bulk-select-all class="<?php echo ui_field_classes('choice'); ?>">
                Seleccionar página
            </label>
        <?php endif; ?>
        <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">
        <?php foreach (['all' => 'Todas', 'unassigned' => 'Sin asignar', 'today' => 'Nuevos hoy', 'pending' => 'Pendientes', 'mine' => 'Míos'] as $quickViewKey => $quickViewLabel): ?>
            <?php $quickViewUrl = 'router.php?' . http_build_query(['view' => 'formularios_submissions', 'quick_view' => $quickViewKey]); ?>
            <a href="admin.php?view=formularios_submissions&amp;quick_view=<?php echo s($quickViewKey); ?>" hx-get="<?php echo s($quickViewUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=formularios_submissions&amp;quick_view=<?php echo s($quickViewKey); ?>" <?php echo ui_selected_attribute($formQuickView === $quickViewKey, 'current'); ?> class="<?php echo ui_selectable_classes('segment'); ?> inline-flex items-center gap-1.5 rounded-md px-3 py-2 label-mono text-[10px] uppercase tracking-[0.08em]" data-quick-view="<?php echo s($quickViewKey); ?>"><?php echo s($quickViewLabel); ?></a>
        <?php endforeach; ?>
        </div>
    </div>
    <?php $coreListModeNavHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
    <?php if ($canBulkEditSubmissions): ?>
    <section id="submissions-bulk-bar" data-core-list-bulk-bar class="hidden rounded-2xl border border-slate-200 bg-white p-4">
        <div class="flex flex-col gap-3 xl:flex-row xl:items-end xl:justify-between">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase">Acciones masivas</p>
                <p class="text-sm text-primary mt-1"><span id="submissions-selected-count" data-core-list-bulk-count>0</span> respuestas seleccionadas</p>
            </div>
            <div class="grid grid-cols-1 gap-3 md:grid-cols-4 xl:min-w-[900px]">
                <?php if ($canEditSubmissions): ?>
                <div>
                    <label class="label-mono text-[10px] text-secondary uppercase" for="bulk-assignee">Asignado a</label>
                    <select id="bulk-assignee" class="mt-2 <?php echo ui_field_classes('select'); ?>">
                        <option value="">No cambiar</option>
                        <option value="0">Sin asignar</option>
                        <?php foreach ($staffUsers as $user): ?>
                            <option value="<?php echo (int) ($user['id'] ?? 0); ?>"><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary uppercase" for="bulk-status">Estado</label>
                    <select id="bulk-status" class="mt-2 <?php echo ui_field_classes('select'); ?>">
                        <option value="">No cambiar</option>
                        <?php foreach ($statusOptions as $statusKey => $statusMeta): ?>
                            <option value="<?php echo s($statusKey); ?>"><?php echo s((string) ($statusMeta['label'] ?? ucfirst($statusKey))); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="flex items-end">
                    <button type="button" id="bulk-apply-update" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">Aplicar cambios</button>
                </div>
                <?php if ($canDeleteSubmissions): ?>
                <div class="flex items-end">
                    <button type="button" id="bulk-apply-archive" class="<?php echo ui_button_classes('danger', 'md'); ?> w-full">Archivar seleccionadas</button>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <?php $coreListFeedbackHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
    <?php foreach ($submissionPageRows as $submission): ?>
                        <?php
                        $summary = (array) ($submission['core_list_summary'] ?? []);
                        $statusKey = (string) ($submission['core_list_status'] ?? 'received');
                        $statusMeta = $statusOptions[$statusKey] ?? reset($statusOptions);
                        $assignedUserId = (int) ($submission['core_list_assignee'] ?? 0);
                        $nameValue = (string) ($submission['core_list_name'] ?? '');
                        $emailValue = (string) ($submission['core_list_email'] ?? '');
                        $sourceValue = (string) ($submission['core_list_source'] ?? 'General');
                        $submittedAt = trim((string) ($submission['submitted_at'] ?? ''));
                        $submittedAtTimestamp = $submittedAt !== '' ? strtotime($submittedAt) : false;
                        $submittedDateLabel = $submittedAtTimestamp !== false ? date('d/m/Y', $submittedAtTimestamp) : ($submittedAt !== '' ? $submittedAt : '-');
                        $submittedTimeLabel = $submittedAtTimestamp !== false ? date('H:i', $submittedAtTimestamp) : '';
                        $profileEntity = '';
                        $profileId = 0;
                        if ((int) ($submission['client_id'] ?? 0) > 0) {
                            $profileEntity = 'client';
                            $profileId = (int) $submission['client_id'];
                        } elseif ((int) ($submission['prospect_id'] ?? 0) > 0) {
                            $profileEntity = 'prospect';
                            $profileId = (int) $submission['prospect_id'];
                        }
                        $profileAdminUrl = $profileEntity === 'client'
                            ? 'admin.php?view=clientes&modo=detalle&id=' . $profileId
                            : ($profileEntity === 'prospect' ? 'admin.php?view=prospectos&modo=detalle&id=' . $profileId : '');
                        $profileTitle = $profileEntity === 'client' ? 'Abrir ficha de cliente' : 'Abrir ficha de lead';
                        $pdfPath = trim((string) ($submission['pdf_path'] ?? ''));
                        $pdfUrl = $pdfPath !== '' ? formularios_submission_pdf_url($pdfPath, $pdo) : '';
                        ?>
                        <tr
                            class="group hover:bg-neutral/30 transition-all duration-200"
                            data-core-list-row="<?php echo (int) ($submission['id'] ?? 0); ?>"
                            data-submission-id="<?php echo (int) ($submission['id'] ?? 0); ?>"
                            data-row-status="<?php echo s($statusKey); ?>"
                            data-row-assignee="<?php echo $assignedUserId; ?>"
                        >
                            <?php if ($canBulkEditSubmissions): ?>
                            <td data-core-list-column="seleccion" class="px-4 py-3 align-top">
                                <input type="checkbox" data-core-list-bulk-select class="<?php echo ui_field_classes('choice'); ?>" value="<?php echo (int) ($submission['id'] ?? 0); ?>" aria-label="Seleccionar respuesta <?php echo (int) ($submission['id'] ?? 0); ?>">
                            </td>
                            <?php endif; ?>
                            <td data-grid-col="fecha" data-core-list-column="fecha" class="px-4 py-3 align-top label-mono text-[10px] text-primary">
                                <div><?php echo s($submittedDateLabel); ?></div>
                                <?php if ($submittedTimeLabel !== ''): ?><div class="mt-1 text-secondary"><?php echo s($submittedTimeLabel); ?></div><?php endif; ?>
                            </td>
                            <td data-grid-col="formulario" data-core-list-column="formulario" class="px-4 py-3 align-top">
                                <div class="space-y-1">
                                    <button
                                        type="button"
                                        class="text-left font-semibold text-primary transition hover:text-tertiary"
                                        onclick="formulariosOpenSubmissionDetailById(<?php echo (int) ($submission['id'] ?? 0); ?>)"
                                    ><?php echo s((string) ($submission['form_name'] ?? 'Formulario')); ?></button>
                                    <p class="label-mono text-[10px] text-secondary">#<?php echo (int) ($submission['id'] ?? 0); ?></p>
                                </div>
                            </td>
                            <td data-grid-col="remitente" data-core-list-column="remitente" class="px-4 py-3 align-top">
                                <div class="space-y-1">
                                    <?php if ($profileAdminUrl !== ''): ?>
                                    <a
                                        href="<?php echo s($profileAdminUrl); ?>"
                                        class="block w-fit max-w-[160px] truncate font-semibold text-primary underline decoration-dotted underline-offset-4 transition hover:text-tertiary"
                                        title="<?php echo s(($nameValue !== '' ? $nameValue . ' · ' : '') . $profileTitle); ?>"
                                        data-core-hover-card="1"
                                        data-hover-entity-type="<?php echo s($profileEntity); ?>"
                                        data-hover-entity-id="<?php echo $profileId; ?>"
                                    ><?php echo s($nameValue !== '' ? $nameValue : 'Sin nombre'); ?></a>
                                    <?php else: ?>
                                    <p class="max-w-[160px] truncate font-semibold text-primary" title="<?php echo s($nameValue !== '' ? $nameValue : 'Sin nombre'); ?>"><?php echo s($nameValue !== '' ? $nameValue : 'Sin nombre'); ?></p>
                                    <?php endif; ?>
                                    <p class="text-sm text-secondary truncate max-w-[160px]" title="<?php echo s($emailValue !== '' ? $emailValue : 'Sin correo'); ?>"><?php echo s($emailValue !== '' ? $emailValue : 'Sin correo'); ?></p>
                                </div>
                            </td>
                            <td data-grid-col="procedencia" data-core-list-column="procedencia" class="px-4 py-3 align-top label-mono text-[10px] text-secondary"><?php echo s($sourceValue); ?></td>
                            <td data-grid-col="sla" data-core-list-column="sla" class="px-4 py-3 align-top">
                                <span
                                    class="inline-flex rounded-xs border px-2 py-1 label-mono text-[9px]"
                                    data-sla-badge="1"
                                    data-sla-date="<?php echo s((string) ($submission['submitted_at'] ?? '')); ?>"
                                >--</span>
                            </td>
                            <td data-grid-col="asignado" data-core-list-column="asignado" class="w-[13%] px-4 py-3 align-top">
                                <?php if ($canEditSubmissions): ?>
                                <select
                                    data-core-select
                                    data-core-select-placeholder="Asignado a"
                                    data-submission-id="<?php echo (int) ($submission['id'] ?? 0); ?>"
                                    data-submission-assignee-select="1"
                                    data-current-assignee="<?php echo $assignedUserId; ?>"
                                    class="min-w-0 max-w-[180px] <?php echo ui_field_classes('select'); ?>"
                                    title="Cambiar responsable"
                                    aria-label="Responsable de la respuesta #<?php echo (int) ($submission['id'] ?? 0); ?>"
                                >
                                    <option value="0" <?php echo $assignedUserId === 0 ? 'selected' : ''; ?>>Sin asignar</option>
                                    <?php foreach ($staffUsers as $staffUser): ?>
                                        <?php $staffUserId = (int) ($staffUser['id'] ?? 0); ?>
                                        <?php if ($staffUserId > 0): ?>
                                        <option value="<?php echo $staffUserId; ?>" <?php echo $assignedUserId === $staffUserId ? 'selected' : ''; ?>><?php echo s((string) ($staffUser['name'] ?? 'Usuario')); ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <?php else: ?>
                                <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($submission['assigned_user_name'] ?? 'Sin asignar')); ?></p>
                                <?php endif; ?>
                            </td>
                            <td data-grid-col="estado" data-core-list-column="estado" class="w-[13%] px-4 py-3 align-top">
                                <?php if ($canEditSubmissions): ?>
                                <select
                                    data-submission-id="<?php echo (int) $submission['id']; ?>"
                                    data-submission-status-select="1"
                                    class="min-w-0 <?php echo ui_field_classes('select'); ?>"
                                    title="Cambiar estado"
                                >
                                    <?php foreach ($statusOptions as $optionKey => $optionMeta): ?>
                                        <option value="<?php echo s($optionKey); ?>" <?php echo $statusKey === $optionKey ? 'selected' : ''; ?>><?php echo s((string) ($optionMeta['label'] ?? ucfirst($optionKey))); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php endif; ?>
                                <?php if (!$canEditSubmissions): ?>
                                <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>" style="background: <?php echo s((string) ($statusMeta['bg'] ?? 'rgba(14, 165, 233, .12)')); ?>; color: <?php echo s((string) ($statusMeta['color'] ?? '#0369a1')); ?>; border-color: <?php echo s((string) ($statusMeta['border'] ?? 'rgba(14, 165, 233, .28)')); ?>;">
                                    <?php echo s((string) ($statusMeta['label'] ?? 'Recibido')); ?>
                                </span>
                                <?php endif; ?>
                            </td>
                            <td data-grid-col="acciones" data-core-list-column="acciones" class="px-4 py-3 align-top">
                                <div class="flex items-center justify-end gap-1 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                    <button
                                        type="button"
                                        class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                        title="<?php echo $pdfUrl !== '' ? 'Abrir PDF guardado' : 'Generar PDF'; ?>"
                                        onclick="formulariosOpenStoredSubmissionPdf(<?php echo (int) ($submission['id'] ?? 0); ?>, <?php echo s((string) json_encode($pdfUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>)"
                                    ><span data-core-icon="file-down"></span></button>
                                    <button
                                        type="button"
                                        class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                        title="Regenerar PDF"
                                        onclick="formulariosRegenerateSubmissionPdf(<?php echo (int) ($submission['id'] ?? 0); ?>)"
                                    ><span data-core-icon="refresh-cw"></span></button>
                                    <button
                                        type="button"
                                        class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                        title="Ver respuesta"
                                        onclick="formulariosOpenSubmissionDetailById(<?php echo (int) ($submission['id'] ?? 0); ?>)"
                                    ><span data-core-icon="panel-right-open"></span></button>
                                    <?php if ($canDeleteSubmissions): ?>
                                    <button
                                        type="button"
                                        class="<?php echo ui_button_classes('danger', 'sm', true); ?>"
                                        title="Archivar respuesta"
                                        onclick="formulariosDeleteSubmission(<?php echo (int) $submission['id']; ?>)"
                                    ><span data-core-icon="trash-2"></span></button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
    <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Formulario</span>
                <select name="form" data-core-select data-core-select-placeholder="Todos los formularios" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($submissionFormOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $submissionFormFilter === (string) $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Estado</span>
                <select name="status" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($submissionStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $submissionStatusFilter === (string) $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Asignado a</span>
                <select name="assignee" data-core-select data-core-select-placeholder="Todos los asignados" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($submissionAssigneeOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $submissionAssigneeFilter === (string) $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="label-mono text-[10px] text-secondary">Relación</span>
                <select name="relation" data-core-select data-core-select-search="false" class="mt-1 <?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($submissionRelationOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $submissionRelationFilter === (string) $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
            </label>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $submissionColumns = [];
        if ($canBulkEditSubmissions) {
            $submissionColumns[] = new ListColumn('seleccion', 'Selección', static fn(array $row): string => '', true, 'center');
        }
        $submissionColumns[] = new ListColumn('fecha', 'Fecha', static fn(array $row): string => '', sortValues: ['desc' => 'date_desc']);
        $submissionColumns[] = new ListColumn('formulario', 'Formulario', static fn(array $row): string => '', sortValues: ['asc' => 'form_asc']);
        $submissionColumns[] = new ListColumn('remitente', 'Remitente', static fn(array $row): string => '', sortValues: ['asc' => 'name_asc']);
        $submissionColumns[] = new ListColumn('procedencia', 'Procedencia', static fn(array $row): string => '');
        $submissionColumns[] = new ListColumn('sla', 'SLA', static fn(array $row): string => '');
        $submissionColumns[] = new ListColumn('asignado', 'Asignado a', static fn(array $row): string => '');
        $submissionColumns[] = new ListColumn('estado', 'Estado', static fn(array $row): string => '', sortValues: ['asc' => 'status_asc']);
        $submissionColumns[] = new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', true, 'right');
        $submissionNavigationQuery = http_build_query(['view' => 'formularios_submissions', 'quick_view' => $formQuickView]);
        $coreListDefinition = new ListDefinition(
            'formularios-submissions',
            'Formularios recibidos',
            $submissionColumns,
            [
                new ListFilter('form', 'Formulario', 'select', $submissionFormOptions),
                new ListFilter('status', 'Estado', 'select', $submissionStatusOptions),
                new ListFilter('assignee', 'Asignado a', 'select', $submissionAssigneeOptions),
                new ListFilter('relation', 'Relación', 'select', $submissionRelationOptions),
            ],
            search: ListSearch::server('search', 'Nombre, email, formulario o procedencia...', ['submission.name', 'submission.email', 'form.name', 'submission.source']),
            sort: new ListSort(['date_desc' => 'Fecha', 'form_asc' => 'Formulario', 'status_asc' => 'Estado', 'name_asc' => 'Remitente'], 'date_desc'),
            pagination: ListPagination::paged([10, 25, 50, 100], 25),
            navigation: new ListNavigation('router.php?' . $submissionNavigationQuery, 'admin.php?' . $submissionNavigationQuery),
            surface: new ListSurface('formularios-submissions', 'formularios-submissions-grid-v2', contractVersion: 'v2')
        );
        $coreListState = new ListState(
            search: $submissionSearch,
            filters: ['form' => $submissionFormFilter, 'status' => $submissionStatusFilter, 'assignee' => $submissionAssigneeFilter, 'relation' => $submissionRelationFilter],
            sort: $submissionSort,
            page: $submissionPage,
            perPage: $submissionPerPage
        );
        $coreListResult = new ListResult($submissionPageRows, $submissionTotal, 'No hay respuestas para los filtros actuales.');
        // CRMUI-040: 9 columnas flexibles sin anchos fijos; ancho de confort reducido de 1200 a 980px.
        //
        // El desbordamiento horizontal con dos filas NO lo causaba este mínimo,
        // sino el ancho INTRÍNSECO que exigían las celdas: medido sobre el
        // markup real eran 1282px -por encima de los 980 declarados-, así que
        // la tabla desbordaba en cualquier área de contenido menor que eso, por
        // ancha que fuera la ventana. Lo que empujaba, columna a columna:
        // Remitente 252 (`max-w-[220px]` del nombre y del correo), Acciones 184
        // (cuatro botones de icono con `gap-2`), Asignado 172 y Estado 164 (los
        // `min-w-` de sus dos desplegables). Selección 118, Procedencia 142 y
        // SLA 66 los manda la CABECERA -su rótulo más el relleno de CoreList-,
        // no la celda.
        //
        // El relleno horizontal de 16px NO es de esta vista ni de CoreList: lo
        // fija Theme V2 con `!important` para toda tabla
        // `[data-core-list-contract="v2"]`, y su propia doctrina dice que una
        // vista no declara su densidad. Por eso aquí sólo se corrigen los
        // topes y mínimos que sí son de la vista; el intrínseco baja de 1282 a
        // 1060 y las dos columnas de desplegable reparten el sobrante con
        // `w-[13%]` en vez de reservarlo con un mínimo en píxeles.
        $coreListTableClass = 'w-full min-w-[980px] border-collapse text-left';
        $coreListTableBodyAttributes = ['id' => 'submissions-grid-body'];
        $coreListTableBodyClass = 'divide-y divide-secondary/10 bg-white';
        $submissionReloadQuery = http_build_query([
            'view' => 'formularios_submissions',
            'quick_view' => $formQuickView,
            'search' => $submissionSearch,
            'form' => $submissionFormFilter,
            'status' => $submissionStatusFilter,
            'assignee' => $submissionAssigneeFilter,
            'relation' => $submissionRelationFilter,
            'sort' => $submissionSort,
            'page' => $submissionPage,
            'per_page' => $submissionPerPage,
        ]);
        $coreListSurfaceExtraAttributes = [
            'data-core-list-bulk-total' => (string) $submissionTotal,
            'data-formularios-submissions-reload' => 'router.php?' . $submissionReloadQuery,
            'data-formularios-submissions-push-url' => 'admin.php?' . $submissionReloadQuery,
        ];
        include dirname(__DIR__) . '/partials/core_list_complete.php';
    ?>
</div>

<?php
    // Los valores que necesita el editor dinámico viajan como datos JSON, no
    // como islas PHP dentro de un literal JavaScript. Así un fragmento HTMX
    // siempre entrega un script completo y verificable.
    $formulariosSubmissionUiConfig = [
        'field_text' => ui_field_classes('text'),
        'field_color' => ui_field_classes('color'),
        'field_choice' => ui_field_classes('choice'),
        'button_danger' => ui_button_classes('danger', 'md', true),
        'button_secondary' => ui_button_classes('secondary', 'md'),
        'button_primary' => ui_button_classes('primary', 'md'),
    ];
    $formulariosSubmissionJsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<script type="application/json" id="formularios-submission-statuses-json"><?php echo json_encode(array_values($statusOptions), $formulariosSubmissionJsonFlags); ?></script>
<script type="application/json" id="formularios-submission-ui-json"><?php echo json_encode($formulariosSubmissionUiConfig, $formulariosSubmissionJsonFlags); ?></script>

<script>
function parseFormulariosSubmissionJson(text) {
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

function escapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formulariosSubmissionStatusesMap() {
    const node = document.getElementById('formularios-submission-statuses-json');
    if (!node) {
        return {};
    }
    try {
        const list = JSON.parse(node.textContent || '[]');
        return Array.isArray(list) ? list.reduce(function (carry, item) {
            if (item && item.key) {
                carry[String(item.key)] = item;
            }
            return carry;
        }, {}) : {};
    } catch (error) {
        return {};
    }
}

function formulariosSubmissionUiConfig() {
    const node = document.getElementById('formularios-submission-ui-json');
    try {
        const config = JSON.parse(node ? (node.textContent || '{}') : '{}');
        return config && typeof config === 'object' ? config : {};
    } catch (error) {
        return {};
    }
}

function formulariosSubmissionToast(type, message) {
    if (window.CorePines && typeof window.CorePines.toast === 'function') {
        window.CorePines.toast({ type: type, message: message });
        return;
    }
    if (message) {
        alert(message);
    }
}

function formulariosSubmissionRequest(url, payload) {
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
    }).then(parseFormulariosSubmissionJson);
}

function formulariosReloadSubmissions() {
    if (typeof window.formulariosSubmissionsRefresh === 'function') {
        window.formulariosSubmissionsRefresh();
        return;
    }
    if (window.CRMSpaces && typeof window.CRMSpaces.reload === 'function' && window.CRMSpaces.reload('router.php?view=formularios_submissions')) {
        return;
    }
    if (typeof window.crmReloadMainContent === 'function' && window.crmReloadMainContent('router.php?view=formularios_submissions', 'admin.php?view=formularios_submissions')) {
        return;
    }
    window.location.reload();
}

function formulariosDeleteSubmission(id) {
    if (!window.confirm('Se archivará esta respuesta. ¿Continuar?')) return;
    formulariosSubmissionRequest('router.php?view=formularios_submissions&action=delete_submission&ajax=1', { id: id })
        .then(function (data) {
            if (data && data.ok) {
                formulariosSubmissionToast('success', data.msg || 'Respuesta archivada.');
                formulariosReloadSubmissions();
                return;
            }
            formulariosSubmissionToast('error', (data && (data.msg || data.error)) || 'No se pudo archivar la respuesta.');
        })
        .catch(function () {
            formulariosSubmissionToast('error', 'No se pudo archivar la respuesta.');
        });
}

function formulariosUpdateSubmissionMeta(id, payload) {
    const requestPayload = Object.assign({ id: id }, payload || {});
    return formulariosSubmissionRequest('router.php?view=formularios_submissions&action=update_submission_meta&ajax=1', requestPayload)
        .then(function (data) {
            if (data && data.ok) {
                formulariosSubmissionToast('success', data.msg || 'Respuesta actualizada.');
                return data;
            }
            formulariosSubmissionToast('error', (data && (data.msg || data.error)) || 'No se pudo actualizar.');
            const handledError = new Error((data && (data.msg || data.error)) || 'No se pudo actualizar.');
            handledError.toastHandled = true;
            throw handledError;
        })
        .catch(function (error) {
            if (!error || error.toastHandled !== true) {
                formulariosSubmissionToast('error', 'No se pudo actualizar.');
            }
            throw error;
        });
}

function formulariosOpenSubmissionDetail(title, html) {
    if (window.CorePines && typeof window.CorePines.openSlideover === 'function') {
        try {
            window.CorePines.openSlideover({
                title: title,
                html: html,
                width: 'xl'
            });
            return;
        } catch (error) {
        }
    }
    alert('No se pudo abrir el detalle.');
}

function formulariosOpenSubmissionDetailById(id) {
    const submissionId = Number(id || 0);
    if (submissionId <= 0) return;

    if (!(window.CorePines && typeof window.CorePines.openSlideover === 'function')) {
        formulariosSubmissionToast('error', 'El detalle no está disponible en esta carga.');
        return;
    }

    window.CorePines.openSlideover({
        title: 'Respuesta #' + submissionId,
        html: '<p class="py-8 text-center text-sm text-secondary">Cargando respuesta...</p>',
        width: 'xl'
    });

    fetch('router.php?view=formularios_submissions&action=submission_detail&ajax=1&id=' + encodeURIComponent(String(submissionId)), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
        .then(function (response) { return response.text(); })
        .then(parseFormulariosSubmissionJson)
        .then(function (data) {
            if (!data || !data.ok) {
                throw new Error((data && (data.msg || data.error)) || 'No se pudo cargar la respuesta.');
            }
            window.CorePines.openSlideover({ title: data.title || ('Respuesta #' + submissionId), html: data.html || '', width: 'xl' });
        })
        .catch(function (error) {
            formulariosSubmissionToast('error', error && error.message ? error.message : 'No se pudo cargar la respuesta.');
        });
}

function formulariosOpenStatusesManager() {
    const statusesMap = formulariosSubmissionStatusesMap();
    const uiConfig = formulariosSubmissionUiConfig();
    const statuses = Object.keys(statusesMap).map(function (key) {
        return Object.assign({}, statusesMap[key]);
    }).sort(function (a, b) {
        return Number(a.sort_order || 0) - Number(b.sort_order || 0);
    });

    if (!(window.CorePines && typeof window.CorePines.openSlideover === 'function')) {
        window.alert('El editor de estados no está disponible en esta carga.');
        return;
    }

    const wrap = document.createElement('div');
    wrap.className = 'space-y-4';

    const intro = document.createElement('div');
    intro.innerHTML = '<p class="text-sm text-secondary">Define los estados operativos de la bandeja. El primero marcado como predeterminado se usará en nuevas respuestas si el formulario no define otro.</p>';
    wrap.appendChild(intro);

    const list = document.createElement('div');
    list.className = 'space-y-3';
    wrap.appendChild(list);

    function renderRows() {
        list.innerHTML = '';
        statuses.forEach(function (status, index) {
            const row = document.createElement('div');
            row.className = 'rounded-2xl border border-slate-200 bg-white p-4 space-y-3';
            row.innerHTML =
                '<div class="grid grid-cols-1 gap-3 md:grid-cols-12">' +
                    '<div class="md:col-span-3"><label class="label-mono text-[10px] text-secondary uppercase">Clave</label><input data-role="key" class="mt-2 ' + escapeHtml(String(uiConfig.field_text || '')) + '" value="' + escapeHtml(String(status.key || '')) + '"></div>' +
                    '<div class="md:col-span-4"><label class="label-mono text-[10px] text-secondary uppercase">Etiqueta</label><input data-role="label" class="mt-2 ' + escapeHtml(String(uiConfig.field_text || '')) + '" value="' + escapeHtml(String(status.label || '')) + '"></div>' +
                    '<div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary uppercase">Color</label><input data-role="color" type="color" class="mt-2 h-11 ' + escapeHtml(String(uiConfig.field_color || '')) + '" value="' + escapeHtml(String(status.color || '#0ea5e9')) + '"></div>' +
                    '<div class="md:col-span-2 flex items-end"><label class="inline-flex items-center gap-2 text-sm text-primary"><input class="' + escapeHtml(String(uiConfig.field_choice || '')) + '" data-role="default" type="radio" name="formularios-default-status" ' + (status.is_default ? 'checked' : '') + '> Predeterminado</label></div>' +
                    '<div class="md:col-span-1 flex items-end justify-end"><button type="button" data-role="remove" class="' + escapeHtml(String(uiConfig.button_danger || '')) + '"><span data-core-icon="trash-2"></span></button></div>' +
                '</div>';
            row.querySelector('[data-role="key"]').addEventListener('input', function (event) {
                statuses[index].key = event.target.value;
            });
            row.querySelector('[data-role="label"]').addEventListener('input', function (event) {
                statuses[index].label = event.target.value;
            });
            row.querySelector('[data-role="color"]').addEventListener('input', function (event) {
                statuses[index].color = event.target.value;
            });
            row.querySelector('[data-role="default"]').addEventListener('change', function () {
                statuses.forEach(function (item, itemIndex) {
                    item.is_default = itemIndex === index;
                });
                renderRows();
            });
            row.querySelector('[data-role="remove"]').addEventListener('click', function () {
                statuses.splice(index, 1);
                if (!statuses.some(function (item) { return !!item.is_default; }) && statuses[0]) {
                    statuses[0].is_default = true;
                }
                renderRows();
            });
            list.appendChild(row);
        });
        if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
            window.CoreIcons.mount(list);
        }
    }

    const actions = document.createElement('div');
    actions.className = 'flex flex-wrap items-center justify-between gap-3 pt-2';
    actions.innerHTML =
        '<button type="button" data-role="add" class="' + escapeHtml(String(uiConfig.button_secondary || '')) + '"><span data-core-icon="plus"></span>Añadir estado</button>' +
        '<div class="flex items-center gap-2">' +
            '<button type="button" data-role="save" class="' + escapeHtml(String(uiConfig.button_primary || '')) + '"><span data-core-icon="save"></span>Guardar estados</button>' +
        '</div>';
    wrap.appendChild(actions);

    actions.querySelector('[data-role="add"]').addEventListener('click', function () {
        statuses.push({
            key: 'nuevo_estado_' + String(statuses.length + 1),
            label: 'Nuevo estado',
            color: '#64748b',
            sort_order: (statuses.length + 1) * 10,
            is_default: statuses.length === 0
        });
        renderRows();
    });

    actions.querySelector('[data-role="save"]').addEventListener('click', function () {
        const fd = new FormData();
        fd.append('statuses_json', JSON.stringify(statuses));
        fetch('router.php?view=formularios_submissions&action=save_submission_statuses&ajax=1', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (response) { return response.text(); })
            .then(parseFormulariosSubmissionJson)
            .then(function (data) {
                if (data && data.ok) {
                    formulariosSubmissionToast('success', data.msg || 'Estados guardados.');
                    formulariosReloadSubmissions();
                    return;
                }
                formulariosSubmissionToast('error', (data && (data.msg || data.error)) || 'No se pudieron guardar los estados.');
            })
            .catch(function () {
                formulariosSubmissionToast('error', 'No se pudieron guardar los estados.');
            });
    });

    window.CorePines.openSlideover({
        title: 'Estados de formularios',
        node: wrap,
        width: 'lg'
    });
    renderRows();
    if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
        window.CoreIcons.mount(wrap);
    }
}

function formulariosPdfSafeText(value) {
    if (Array.isArray(value)) {
        return value
            .map(function (item) { return String(item == null ? '' : item).trim(); })
            .filter(function (item) { return item !== ''; })
            .join(', ');
    }
    if (value && typeof value === 'object') {
        try {
            return JSON.stringify(value);
        } catch (error) {
            return '';
        }
    }
    return String(value == null ? '' : value).trim();
}

function formulariosPdfFieldValue(field, answers) {
    if (!field || typeof field !== 'object') {
        return '';
    }
    const fieldName = String(field.name || '').trim();
    if (!fieldName) {
        return '';
    }
    return answers && typeof answers === 'object' ? answers[fieldName] : '';
}

function formulariosLoadPdfLibs() {
    if (window.jspdf && typeof window.jspdf.jsPDF === 'function') {
        return Promise.resolve();
    }

    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            const existing = document.querySelector('script[src="' + src + '"]');
            if (existing) {
                existing.addEventListener('load', function () { resolve(); }, { once: true });
                existing.addEventListener('error', reject, { once: true });
                if (existing.dataset.loaded === '1') {
                    resolve();
                }
                return;
            }
            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.addEventListener('load', function () {
                script.dataset.loaded = '1';
                resolve();
            }, { once: true });
            script.addEventListener('error', reject, { once: true });
            document.head.appendChild(script);
        });
    }

    return loadScript('assets/vendor/jspdf/jspdf.umd.min.js');
}

function formulariosOpenStoredSubmissionPdf(id, existingUrl) {
    const currentUrl = String(existingUrl || '').trim();
    if (currentUrl !== '') {
        window.open(currentUrl, '_blank', 'noopener');
        return;
    }
    formulariosRegenerateSubmissionPdf(id, false);
}

function formulariosRegenerateSubmissionPdf(id, silentReload) {
    const shouldReload = silentReload !== false;
    formulariosSubmissionRequest('router.php?view=formularios_submissions&action=generate_submission_pdf&ajax=1', { id: id, force: 1 })
        .then(function (data) {
            if (data && data.ok && data.pdf_url) {
                formulariosSubmissionToast('success', data.msg || 'PDF preparado.');
                window.open(String(data.pdf_url), '_blank', 'noopener');
                if (shouldReload) {
                    formulariosReloadSubmissions();
                }
                return;
            }
            formulariosSubmissionToast('error', (data && (data.msg || data.error)) || 'No se pudo generar el PDF.');
        })
        .catch(function () {
            formulariosSubmissionToast('error', 'No se pudo generar el PDF.');
        });
}

function formulariosExportSubmissionPdf(payload) {
    formulariosLoadPdfLibs()
        .then(function () {
            if (!window.jspdf || typeof window.jspdf.jsPDF !== 'function') {
                throw new Error('jsPDF no disponible');
            }

            const doc = new window.jspdf.jsPDF({ unit: 'pt', format: 'a4' });
            const pageWidth = doc.internal.pageSize.getWidth();
            const pageHeight = doc.internal.pageSize.getHeight();
            const marginX = 42;
            const marginTop = 46;
            const contentWidth = pageWidth - (marginX * 2);
            let cursorY = marginTop;

            function ensureSpace(requiredHeight) {
                if ((cursorY + requiredHeight) <= (pageHeight - 42)) {
                    return;
                }
                doc.addPage();
                cursorY = marginTop;
            }

            function addTextBlock(text, options) {
                const settings = options || {};
                const fontSize = Number(settings.fontSize || 11);
                const color = settings.color || [15, 23, 42];
                const fontStyle = settings.fontStyle || 'normal';
                const topGap = Number(settings.topGap || 0);
                const bottomGap = Number(settings.bottomGap || 10);
                const lines = doc.splitTextToSize(String(text || ''), contentWidth);
                const lineHeight = fontSize * 1.35;

                cursorY += topGap;
                ensureSpace(lines.length * lineHeight + bottomGap + 6);
                doc.setFont('helvetica', fontStyle);
                doc.setFontSize(fontSize);
                doc.setTextColor(color[0], color[1], color[2]);
                doc.text(lines, marginX, cursorY);
                cursorY += (lines.length * lineHeight) + bottomGap;
            }

            function addDivider() {
                ensureSpace(20);
                doc.setDrawColor(226, 232, 240);
                doc.line(marginX, cursorY, pageWidth - marginX, cursorY);
                cursorY += 16;
            }

            const schema = Array.isArray(payload.schema) ? payload.schema : [];
            const answers = payload.answers && typeof payload.answers === 'object' ? payload.answers : {};
            const summary = payload.summary && typeof payload.summary === 'object' ? payload.summary : {};
            const relationText = payload.client_name
                ? ('Cliente: ' + payload.client_name)
                : (payload.prospect_name ? ('Prospecto: ' + payload.prospect_name) : 'Sin vincular');

            addTextBlock(String(payload.form_name || 'Formulario'), { fontSize: 20, fontStyle: 'bold', color: [2, 6, 23], bottomGap: 8 });
            addTextBlock('Respuesta #' + String(payload.id || '') + ' · ' + String(payload.submitted_at || ''), { fontSize: 10, color: [100, 116, 139], bottomGap: 16 });
            addTextBlock('Remitente: ' + (String(payload.submitter_name || summary.name || '').trim() || 'Sin nombre'), { fontSize: 11, fontStyle: 'bold', bottomGap: 6 });
            addTextBlock('Correo: ' + (String(payload.submitter_email || summary.email || '').trim() || 'Sin correo'), { fontSize: 11, bottomGap: 6 });
            addTextBlock('Procedencia: ' + (String(payload.source_label || '').trim() || 'General'), { fontSize: 11, bottomGap: 6 });
            addTextBlock('Asignado a: ' + (String(payload.assigned_user_name || '').trim() || 'Sin asignar'), { fontSize: 11, bottomGap: 6 });
            addTextBlock('Relación CRM: ' + relationText, { fontSize: 11, bottomGap: 16 });
            addDivider();
            addTextBlock('Preguntas y respuestas', { fontSize: 14, fontStyle: 'bold', color: [15, 23, 42], bottomGap: 14 });

            schema.forEach(function (field) {
                if (!field || typeof field !== 'object') {
                    return;
                }
                const type = String(field.type || 'text').trim().toLowerCase();
                if (type === 'divider') {
                    addTextBlock(String(field.label || 'Sección'), { fontSize: 13, fontStyle: 'bold', topGap: 6, bottomGap: 8 });
                    addDivider();
                    return;
                }
                if (type === 'info') {
                    addTextBlock(String(field.content || ''), { fontSize: 10, color: [30, 64, 175], topGap: 2, bottomGap: 12 });
                    return;
                }

                const label = String(field.label || 'Campo').trim() || 'Campo';
                const helpText = String(field.help_text || '').trim();
                const valueText = formulariosPdfSafeText(formulariosPdfFieldValue(field, answers)) || 'Sin respuesta';

                addTextBlock(label + (!field.required ? '' : ' *'), { fontSize: 11, fontStyle: 'bold', topGap: 4, bottomGap: helpText ? 4 : 6 });
                if (helpText) {
                    addTextBlock(helpText, { fontSize: 9, color: [100, 116, 139], bottomGap: 6 });
                }
                addTextBlock(valueText, { fontSize: 11, color: [30, 41, 59], bottomGap: 12 });
            });

            const safeName = String(payload.form_name || 'formulario')
                .toLowerCase()
                .replace(/[^a-z0-9]+/gi, '-')
                .replace(/^-+|-+$/g, '') || 'formulario';
            doc.save(safeName + '-respuesta-' + String(payload.id || '0') + '.pdf');
        })
        .catch(function () {
            formulariosSubmissionToast('error', 'No se pudo generar el PDF de la respuesta.');
        });
}

(function () {
    const root = document.querySelector('[data-core-list="formularios-submissions"]');
    if (!root) return;

    if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
        window.CoreIcons.mount(root);
    }

    root.querySelectorAll('[data-sla-badge="1"]').forEach(function (node) {
        const parsed = new Date(String(node.dataset.slaDate || '').replace(' ', 'T'));
        if (Number.isNaN(parsed.getTime())) {
            node.textContent = '--';
            return;
        }
        const minutes = Math.max(0, Math.floor((Date.now() - parsed.getTime()) / 60000));
        node.textContent = minutes < 60 ? minutes + ' min' : (minutes < 1440 ? Math.floor(minutes / 60) + ' h' : Math.floor(minutes / 1440) + ' d');
    });

    window.formulariosSubmissionsRefresh = function () {
        const reloadUrl = String(root.dataset.formulariosSubmissionsReload || '');
        const pushUrl = String(root.dataset.formulariosSubmissionsPushUrl || '');
        const target = String(root.dataset.coreListTarget || '#main-content');
        const swap = String(root.dataset.coreListSwap || 'innerHTML');
        if (!reloadUrl) return;
        if (window.CRMSpaces && typeof window.CRMSpaces.reload === 'function' && window.CRMSpaces.reload(reloadUrl, pushUrl, { swap: swap })) {
            return;
        }
        if (window.htmx && typeof window.htmx.ajax === 'function') {
            window.htmx.ajax('GET', reloadUrl, { target: target, swap: swap });
            return;
        }
        window.location.href = pushUrl || reloadUrl;
    };

    root.querySelectorAll('[data-submission-status-select="1"]').forEach(function (select) {
        select.addEventListener('change', function () {
            const submissionId = Number(select.dataset.submissionId || 0);
            if (submissionId <= 0) return;
            formulariosUpdateSubmissionMeta(submissionId, { status: String(select.value || 'received') })
                .then(window.formulariosSubmissionsRefresh)
                .catch(function () {});
        });
    });

    root.querySelectorAll('[data-submission-assignee-select="1"]').forEach(function (select) {
        select.addEventListener('change', function () {
            const submissionId = Number(select.dataset.submissionId || 0);
            const previousValue = String(select.dataset.currentAssignee || '0');
            const nextValue = String(window.CoreSelect && typeof window.CoreSelect.getValue === 'function'
                ? window.CoreSelect.getValue(select)
                : select.value || '0');
            if (submissionId <= 0 || nextValue === previousValue) return;

            select.disabled = true;
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
                window.CoreSelect.sync(select);
            }
            formulariosUpdateSubmissionMeta(submissionId, { assigned_user_id: nextValue })
                .then(function () {
                    select.dataset.currentAssignee = nextValue;
                    const row = select.closest('tr');
                    if (row) row.dataset.rowAssignee = nextValue;
                    select.disabled = false;
                    if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
                        window.CoreSelect.sync(select);
                    }
                    window.formulariosSubmissionsRefresh();
                })
                .catch(function () {
                    select.disabled = false;
                    if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
                        window.CoreSelect.setValue(select, previousValue);
                        window.CoreSelect.sync(select);
                    } else {
                        select.value = previousValue;
                    }
                });
        });
    });

    function selectedSubmissionIds() {
        if (!window.CoreList || typeof window.CoreList.getBulkSelection !== 'function') return [];
        return window.CoreList.getBulkSelection(root).ids.map(Number).filter(function (id) { return id > 0; });
    }

    function runBulkUpdate(payload) {
        const ids = selectedSubmissionIds();
        if (!ids.length) {
            formulariosSubmissionToast('error', 'Selecciona al menos una respuesta.');
            return;
        }
        formulariosSubmissionRequest('router.php?view=formularios_submissions&action=bulk_update_submissions&ajax=1', Object.assign({ ids_json: JSON.stringify(ids) }, payload))
            .then(function (data) {
                if (!data || !data.ok) throw new Error((data && (data.msg || data.error)) || 'No se pudo completar la acción masiva.');
                formulariosSubmissionToast('success', data.msg || 'Acción completada.');
                window.formulariosSubmissionsRefresh();
            })
            .catch(function (error) {
                formulariosSubmissionToast('error', error.message || 'No se pudo completar la acción masiva.');
            });
    }

    const bulkUpdate = root.querySelector('#bulk-apply-update');
    if (bulkUpdate) {
        bulkUpdate.addEventListener('click', function () {
            const payload = {};
            const status = root.querySelector('#bulk-status');
            const assignee = root.querySelector('#bulk-assignee');
            if (status && status.value !== '') payload.status = status.value;
            if (assignee && assignee.value !== '') payload.assigned_user_id = assignee.value;
            if (!Object.keys(payload).length) {
                formulariosSubmissionToast('error', 'Selecciona un cambio masivo antes de aplicar.');
                return;
            }
            runBulkUpdate(payload);
        });
    }

    const bulkArchive = root.querySelector('#bulk-apply-archive');
    if (bulkArchive) {
        bulkArchive.addEventListener('click', function () {
            if (window.confirm('Se archivarán las respuestas seleccionadas. ¿Continuar?')) runBulkUpdate({ archive: '1' });
        });
    }
})();
</script>
