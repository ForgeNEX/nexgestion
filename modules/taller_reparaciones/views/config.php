<?php
use App\UI\List\ListAction;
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

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$settings = tr_settings_get($pdo);
tr_workshop_ensure_providers_schema($pdo);
$publicTrackingUrl = app_public_url('seguimiento-taller');
$statuses = ['recibido','diagnostico','esperando_aprobacion','esperando_piezas','reparando','control_calidad','listo_entrega','entregado'];
$suppliers = tr_fetch_suppliers_basic($pdo, false, 400);
$supplierActivity = trim((string) ($_GET['activity'] ?? ''));
if (!in_array($supplierActivity, ['', '1', '0'], true)) {
    $supplierActivity = '';
}
$supplierSearch = trim((string) ($_GET['q'] ?? ''));
if ($supplierActivity !== '') {
    $suppliers = array_values(array_filter($suppliers, static fn(array $supplier): bool => (string) ((int) ($supplier['is_active'] ?? 1)) === $supplierActivity));
}
$actionOk = null; $actionError = null; $actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) { $actionOk = $module_action_result['ok'] ?? false; $actionError = $module_action_result['error'] ?? null; $actionMessage = (string) ($module_action_result['message'] ?? ''); }
?>
<div class="space-y-6" id="tr-config-root">
    <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Configuración guardada.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Configuración guardada.'); ?></p></div><?php endif; ?>
    <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" hx-get="router.php?view=tr_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Órdenes activas</button><button type="button" hx-get="router.php?view=tr_pedidos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Pedidos y piezas</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = 'Personalización del módulo'; $moduleHeroDescription = 'Ajusta textos, notificaciones y proveedores del taller desde una única superficie.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <form hx-post="router.php?view=tr_config&action=save_config" hx-target="#main-content" hx-swap="innerHTML" class="bg-surface rounded-lg border border-secondary/10 p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Nombre del módulo</label><input type="text" name="module_name" value="<?php echo s((string) ($settings['module_name'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Subtítulo corto</label><input type="text" name="module_subtitle" value="<?php echo s((string) ($settings['module_subtitle'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Título kanban</label><input type="text" name="kanban_title" value="<?php echo s((string) ($settings['texts']['kanban_title'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Título activas</label><input type="text" name="active_title" value="<?php echo s((string) ($settings['texts']['active_title'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Título historial</label><input type="text" name="history_title" value="<?php echo s((string) ($settings['texts']['history_title'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Título tracking público</label><input type="text" name="tracking_title" value="<?php echo s((string) ($settings['texts']['tracking_title'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Título recepción</label><input type="text" name="reception_title" value="<?php echo s((string) ($settings['texts']['reception_title'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div><label class="label-mono text-[10px] text-secondary block mb-1">Título panel cliente</label><input type="text" name="client_panel_title" value="<?php echo s((string) ($settings['texts']['client_panel_title'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2 rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-4">
            <div>
                <p class="label-mono text-[10px] text-secondary">Control diario</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Límites sin avance por etapa</h3>
                <p class="text-xs text-secondary mt-1">Una orden requiere atención cuando supera estas horas en su estado actual. Usa 0 para desactivar una etapa.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                <?php foreach ($statuses as $st): ?>
                    <?php if ($st === 'entregado') { continue; } ?>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1" for="tr-stale-<?php echo s($st); ?>"><?php echo s(tr_status_label($settings, $st)); ?></label>
                        <div class="flex items-center gap-2">
                            <input id="tr-stale-<?php echo s($st); ?>" type="number" min="0" max="720" step="1" name="stale_hours_<?php echo s($st); ?>" value="<?php echo tr_status_stale_threshold_hours($settings, $st); ?>" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20">
                            <span class="label-mono text-[9px] text-secondary">horas</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Prefijo asunto emails</label><input type="text" name="subject_prefix" value="<?php echo s((string) ($settings['notifications']['subject_prefix'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2 rounded-md border border-secondary/20 bg-neutral px-4 py-3">
            <p class="label-mono text-[10px] text-secondary">Variables disponibles en plantillas</p>
            <p class="label-mono text-[9px] text-secondary mt-1">{subject_prefix} {orden_id} {placa} {estado} {codigo} {importe} {tracking_url} {estimate_url} {portal_url}</p>
        </div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Asunto recepción cliente</label><input type="text" name="subject_order_created" value="<?php echo s((string) ($settings['notifications']['subject_order_created'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Asunto cambio de estado</label><input type="text" name="subject_status_changed" value="<?php echo s((string) ($settings['notifications']['subject_status_changed'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Asunto presupuesto</label><input type="text" name="subject_estimate_sent" value="<?php echo s((string) ($settings['notifications']['subject_estimate_sent'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Asunto pieza recibida</label><input type="text" name="subject_part_received" value="<?php echo s((string) ($settings['notifications']['subject_part_received'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Asunto vehículo listo</label><input type="text" name="subject_vehicle_ready" value="<?php echo s((string) ($settings['notifications']['subject_vehicle_ready'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje cliente recepción</label><textarea name="client_order_created" rows="4" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php echo s((string) ($settings['notifications']['client_order_created'] ?? '')); ?></textarea></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje cliente cambio de estado</label><textarea name="client_status_changed" rows="4" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php echo s((string) ($settings['notifications']['client_status_changed'] ?? '')); ?></textarea></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje cliente presupuesto</label><textarea name="client_estimate_sent" rows="4" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php echo s((string) ($settings['notifications']['client_estimate_sent'] ?? '')); ?></textarea></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje cliente pieza recibida</label><textarea name="client_part_received" rows="4" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php echo s((string) ($settings['notifications']['client_part_received'] ?? '')); ?></textarea></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje cliente vehículo listo</label><textarea name="client_vehicle_ready" rows="4" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><?php echo s((string) ($settings['notifications']['client_vehicle_ready'] ?? '')); ?></textarea></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje staff recepción</label><input type="text" name="staff_order_created" value="<?php echo s((string) ($settings['notifications']['staff_order_created'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje staff cambio de estado</label><input type="text" name="staff_status_changed" value="<?php echo s((string) ($settings['notifications']['staff_status_changed'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje staff presupuesto</label><input type="text" name="staff_estimate_sent" value="<?php echo s((string) ($settings['notifications']['staff_estimate_sent'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje staff pieza recibida</label><input type="text" name="staff_part_received" value="<?php echo s((string) ($settings['notifications']['staff_part_received'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2"><label class="label-mono text-[10px] text-secondary block mb-1">Mensaje staff vehículo listo</label><input type="text" name="staff_vehicle_ready" value="<?php echo s((string) ($settings['notifications']['staff_vehicle_ready'] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <div class="md:col-span-2 bg-neutral/30 border border-secondary/20 rounded-md p-4 space-y-3">
            <p class="label-mono text-[10px] text-secondary">Previsualización en vivo</p>
            <div>
                <label class="label-mono text-[9px] text-secondary block mb-1">Escenario</label>
                <select id="tr-preview-scenario" data-core-select data-core-select-search="false" data-core-select-engine="native" class="w-full md:w-64 bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20">
                    <option value="status_changed">Cambio de estado</option>
                    <option value="order_created">Recepción</option>
                    <option value="estimate_sent">Presupuesto enviado</option>
                </select>
            </div>
            <p class="label-mono text-[9px] text-secondary">Asunto (estado):</p>
            <p id="tr-preview-subject" class="text-sm font-bold text-primary break-words"></p>
            <p class="label-mono text-[9px] text-secondary">Mensaje cliente:</p>
            <pre id="tr-preview-body" class="text-xs text-primary whitespace-pre-wrap bg-surface border border-secondary/20 rounded p-3"></pre>
            <p class="label-mono text-[9px] text-secondary">Mensaje staff:</p>
            <p id="tr-preview-staff" class="text-xs text-primary break-words bg-surface border border-secondary/20 rounded p-3"></p>
        </div>
        <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Labels de estados</p></div>
        <?php foreach ($statuses as $st): ?>
            <div><label class="label-mono text-[10px] text-secondary block mb-1"><?php echo s($st); ?></label><input type="text" name="label_<?php echo s($st); ?>" value="<?php echo s((string) ($settings['status_labels'][$st] ?? '')); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"></div>
        <?php endforeach; ?>
        <div class="md:col-span-2 rounded-md border border-secondary/20 bg-neutral px-4 py-3"><p class="label-mono text-[10px] text-secondary">URL pública</p><p class="text-sm font-bold text-primary break-all"><?php echo s($publicTrackingUrl); ?></p></div>
        <div class="md:col-span-2 flex justify-end"><button type="submit" class="px-6 py-2.5 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar personalización</button></div>
    </form>

    <section class="bg-surface rounded-lg border border-secondary/10 p-6 space-y-5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Aprovisionamiento</p>
                <h3 class="text-2xl font-display font-bold tracking-tight text-primary uppercase">Proveedores</h3>
            </div>
            <span class="label-mono text-[10px] text-secondary"><?php echo count($suppliers); ?> registrados</span>
        </div>

        <form id="tr-supplier-form" hx-post="router.php?view=tr_config&action=save_supplier" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            <input type="hidden" name="supplier_id" value="0">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Nombre</label>
                <input type="text" name="name" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Contacto</label>
                <input type="text" name="contact_name" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Email</label>
                <input type="email" name="email" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Teléfono</label>
                <input type="text" name="phone" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div class="xl:col-span-3">
                <label class="label-mono text-[10px] text-secondary block mb-1">Notas</label>
                <input type="text" name="notes" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div class="flex items-end justify-between gap-3">
                <label class="label-mono text-[9px] text-primary inline-flex items-center gap-2 mb-2">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-secondary/30 text-tertiary">
                    Activo
                </label>
                <div class="flex items-center gap-2">
                    <button type="button" id="tr-supplier-reset" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Limpiar</button>
                    <button type="submit" id="tr-supplier-submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Crear proveedor</button>
                </div>
            </div>
        </form>

        <?php
        ob_start();
        ?>
        <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Actividad</span><select name="activity" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Activos e inactivos</option><option value="1" <?php echo $supplierActivity === '1' ? 'selected' : ''; ?>>Solo activos</option><option value="0" <?php echo $supplierActivity === '0' ? 'selected' : ''; ?>>Solo inactivos</option></select></label>
        <?php
        $coreListFilterControlsHtml = trim((string) ob_get_clean());
        $coreListDefinition = new ListDefinition(
            'tr-config-suppliers',
            'Proveedores',
            [
                ListColumn::meta('proveedor', 'Proveedor', 'name', 'notes'),
                ListColumn::text('contacto', 'Contacto', 'contact_name'),
                ListColumn::text('email', 'Email', 'email'),
                ListColumn::text('telefono', 'Teléfono', 'phone'),
                new ListColumn('estado', 'Estado', static fn(array $row): string => ui_render_badge((int) ($row['is_active'] ?? 1) === 1 ? 'Activo' : 'Inactivo', (int) ($row['is_active'] ?? 1) === 1 ? 'emerald' : 'slate')),
            ],
            filters: [new ListFilter('activity', 'Actividad', 'select', ['1' => 'Solo activos', '0' => 'Solo inactivos'])],
            rowActions: [
                new ListAction('edit', 'Editar proveedor', attributes: static function (array $row): array {
                    return [
                        'data-supplier-edit' => '1',
                        'data-supplier-id' => (int) ($row['id'] ?? 0),
                        'data-name' => (string) ($row['name'] ?? ''),
                        'data-contact-name' => (string) ($row['contact_name'] ?? ''),
                        'data-email' => (string) ($row['email'] ?? ''),
                        'data-phone' => (string) ($row['phone'] ?? ''),
                        'data-notes' => (string) ($row['notes'] ?? ''),
                        'data-is-active' => (int) ($row['is_active'] ?? 1),
                    ];
                }, icon: 'pencil'),
                ListAction::post('toggle', 'Cambiar estado', static fn(array $row): array => ['action' => 'router.php?view=tr_config&action=toggle_supplier', 'hx-post' => 'router.php?view=tr_config&action=toggle_supplier', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML'], static fn(array $row): array => ['supplier_id' => (int) ($row['id'] ?? 0)], icon: 'power'),
            ],
            search: ListSearch::client('q', 'Buscar proveedor, contacto, email o teléfono…', ['name', 'contact_name', 'email', 'phone', 'notes']),
            sort: ListSort::disabled('El catálogo se carga completo y ya llega ordenado por nombre.'),
            pagination: ListPagination::disabled('El catálogo de proveedores se carga completo para este formulario.'),
            navigation: new ListNavigation('router.php?view=tr_config', 'admin.php?view=tr_config'),
            surface: new ListSurface('tr-config-suppliers', 'taller_reparaciones:config:suppliers:v2', contractVersion: 'v2')
        );
        $coreListState = new ListState(search: $supplierSearch, filters: ['activity' => $supplierActivity]);
        $coreListResult = new ListResult(array_values($suppliers), count($suppliers), 'Sin proveedores que coincidan con la vista actual.');
        $coreListRowsMode = 'columns';
        $coreListSurfaceClass = 'space-y-2';
        $coreListTableClass = 'min-w-[960px] w-full text-left border-collapse text-sm';
        $coreListFeedbackHtml = '';
        if ($actionOk === true || $actionError) {
            $feedbackText = (string) ($actionOk === true ? ($actionMessage !== '' ? $actionMessage : 'Configuración guardada.') : $actionError);
            $feedbackTone = $actionOk === true ? 'emerald' : 'red';
            $coreListFeedbackHtml = '<div data-action-feedback="1" data-feedback-type="' . ($actionOk === true ? 'success' : 'error') . '" data-feedback-message="' . s($feedbackText) . '" role="alert" class="rounded-md border border-' . $feedbackTone . '-500/30 bg-' . $feedbackTone . '-500/10 px-4 py-3 text-' . $feedbackTone . '-700"><p class="label-mono text-[10px]">' . s($feedbackText) . '</p></div>';
        }
        include __DIR__ . '/../../../views/partials/core_list_complete.php';
        ?>
    </section>
</div>
<script>
(() => {
    const supplierForm = document.getElementById('tr-supplier-form');
    const resetBtn = document.getElementById('tr-supplier-reset');
    const submitBtn = document.getElementById('tr-supplier-submit');
    const resetSupplierForm = () => {
        if (!supplierForm) return;
        supplierForm.reset();
        const idInput = supplierForm.querySelector('[name="supplier_id"]');
        const activeInput = supplierForm.querySelector('[name="is_active"]');
        if (idInput) idInput.value = '0';
        if (activeInput) activeInput.checked = true;
        if (submitBtn) submitBtn.textContent = 'Crear proveedor';
    };
    resetBtn?.addEventListener('click', resetSupplierForm);
    document.querySelectorAll('[data-supplier-edit="1"]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!supplierForm) return;
            const set = (name, value) => {
                const field = supplierForm.querySelector(`[name="${name}"]`);
                if (!field) return;
                if (field.type === 'checkbox') {
                    field.checked = String(value) === '1';
                    return;
                }
                field.value = value ?? '';
            };
            set('supplier_id', btn.dataset.supplierId || '0');
            set('name', btn.dataset.name || '');
            set('contact_name', btn.dataset.contactName || '');
            set('email', btn.dataset.email || '');
            set('phone', btn.dataset.phone || '');
            set('notes', btn.dataset.notes || '');
            set('is_active', btn.dataset.isActive || '1');
            if (submitBtn) submitBtn.textContent = 'Guardar cambios';
            supplierForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    const form = document.querySelector('form[hx-post*="action=save_config"]');
    if (!form) return;

    const previewSubject = document.getElementById('tr-preview-subject');
    const previewBody = document.getElementById('tr-preview-body');
    const previewStaff = document.getElementById('tr-preview-staff');
    const scenarioSelect = document.getElementById('tr-preview-scenario');
    if (!previewSubject || !previewBody || !previewStaff || !scenarioSelect) return;

    const getValue = (name) => {
        const el = form.querySelector(`[name="${name}"]`);
        return el ? String(el.value || '') : '';
    };

    const renderTpl = (tpl, vars) => {
        let out = String(tpl || '');
        Object.keys(vars).forEach((k) => {
            out = out.split(`{${k}}`).join(String(vars[k]));
        });
        return out;
    };

    const refreshPreview = () => {
        const subjectPrefix = getValue('subject_prefix') || '[CRM]';
        const statusLabel = getValue('label_reparando') || 'Reparando';
        const vars = {
            subject_prefix: subjectPrefix,
            orden_id: '245',
            placa: '1234ABC',
            estado: statusLabel,
            codigo: 'TRK9FA2BC11',
            importe: '650.00',
            tracking_url: 'https://ejemplo.com/seguimiento?code=TRK9FA2BC11',
            estimate_url: 'https://ejemplo.com/presupuesto?code=TRK9FA2BC11',
            portal_url: 'https://ejemplo.com/portal.php'
        };

        const scenario = String(scenarioSelect.value || 'status_changed');
        let subjectTpl = '';
        let bodyTpl = '';
        let staffTpl = '';
        if (scenario === 'order_created') {
            subjectTpl = getValue('subject_order_created') || '{subject_prefix} Recepción de vehículo registrada';
            bodyTpl = getValue('client_order_created') || '';
            staffTpl = getValue('staff_order_created') || '';
        } else if (scenario === 'estimate_sent') {
            subjectTpl = getValue('subject_estimate_sent') || '{subject_prefix} Presupuesto disponible para aprobación';
            bodyTpl = getValue('client_estimate_sent') || '';
            staffTpl = getValue('staff_estimate_sent') || '';
        } else {
            subjectTpl = getValue('subject_status_changed') || '{subject_prefix} Estado de reparación actualizado';
            bodyTpl = getValue('client_status_changed') || '';
            staffTpl = getValue('staff_status_changed') || '';
        }

        previewSubject.textContent = renderTpl(subjectTpl, vars);
        previewBody.textContent = renderTpl(bodyTpl, vars);
        previewStaff.textContent = renderTpl(staffTpl, vars);
    };

    form.querySelectorAll('input, textarea, select').forEach((el) => {
        el.addEventListener('input', refreshPreview);
        el.addEventListener('change', refreshPreview);
    });
    scenarioSelect.addEventListener('change', refreshPreview);

    refreshPreview();
})();
</script>
