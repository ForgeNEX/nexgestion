<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_purchases_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'supplier'], true);
$editId = (int) ($_GET['edit_supplier'] ?? 0);

$suppliers = [];
$editing = null;
try {
    $suppliers = erp_purchases_fetch_suppliers($pdo);
    $editing = $editId > 0 ? erp_purchases_fetch_supplier_by_id($pdo, $editId) : null;
} catch (Throwable $e) {
    $actionError = 'Error al cargar proveedores.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(46,16,101,.96), rgba(126,34,206,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_compras_proveedores';
$baseRouteUrl = 'router.php?view=erp_log_compras_proveedores';
$activeSuppliers = 0;
foreach ($suppliers as $supplier) {
    if ((int) ($supplier['is_active'] ?? 0) === 1) {
        $activeSuppliers++;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Proveedores';
    $moduleHeroDescription = 'Gestión operativa de Proveedores.';
    ob_start();
?>
<button type="button"
                        hx-get="<?php echo s($baseRouteUrl . '&open_create=supplier'); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl . '&open_create=supplier'); ?>"
                        class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nuevo proveedor
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<style>
    .erp-grid-card { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148, 163, 184, .10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148, 163, 184, .12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148, 163, 184, .05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-panel { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-panel[hidden] { display: none !important; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-purchase-suppliers-view">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Compras</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Base de terceros de compra para abastecer almacenes, taller y recepciones.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Proveedores</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($suppliers); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Activos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $activeSuppliers; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate || $editing): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1"><?php echo $editing ? 'Edición' : 'Alta inline'; ?></p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo $editing ? 'Editar proveedor' : 'Nuevo proveedor'; ?></h3>
                    <p class="text-sm text-secondary mt-2">Alta y mantenimiento de terceros de compra sin sacar al usuario del flujo ERP.</p>
                </div>
                <button type="button"
                        hx-get="<?php echo s($baseRouteUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                        class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                    Cerrar panel
                </button>
            </div>

            <form method="post"
                  action="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_save_supplier'); ?>"
                  hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_save_supplier'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($baseAdminUrl); ?>"
                  hx-sync="#main-content:replace"
                  class="space-y-4">
                <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                    <label class="space-y-1 xl:col-span-2">
                        <span class="label-mono text-[10px] text-secondary">Nombre *</span>
                        <input type="text" name="name" required value="<?php echo s((string) ($editing['name'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Distribuciones Sur SL">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Contacto</span>
                        <input type="text" name="contact_name" value="<?php echo s((string) ($editing['contact_name'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Persona de referencia">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">CIF / NIF</span>
                        <input type="text" name="tax_id" value="<?php echo s((string) ($editing['tax_id'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="B12345678">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Email</span>
                        <input type="email" name="email" value="<?php echo s((string) ($editing['email'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="compras@proveedor.com">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Teléfono</span>
                        <input type="text" name="phone" value="<?php echo s((string) ($editing['phone'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="+34 955 000 000">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Ciudad</span>
                        <input type="text" name="city" value="<?php echo s((string) ($editing['city'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Sevilla">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Lead time (días)</span>
                        <input type="number" min="0" step="1" name="lead_time_days" value="<?php echo s((string) ($editing['lead_time_days'] ?? '0')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Estado</span>
                        <select name="is_active" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <option value="1" <?php echo ((int) ($editing['is_active'] ?? 1) === 1) ? 'selected' : ''; ?>>Activo</option>
                            <option value="0" <?php echo ((int) ($editing['is_active'] ?? 1) === 0) ? 'selected' : ''; ?>>Inactivo</option>
                        </select>
                    </label>
                    <label class="space-y-1 xl:col-span-4">
                        <span class="label-mono text-[10px] text-secondary">Notas</span>
                        <textarea name="notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Condiciones comerciales, horarios o incidencias habituales"><?php echo s((string) ($editing['notes'] ?? '')); ?></textarea>
                    </label>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                        Cancelar
                    </button>
                    <button type="submit" class="px-5 h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">
                        Guardar proveedor
                    </button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-purchase-suppliers-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-purchase-suppliers-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="name_asc">Orden: nombre A-Z</option>
            <option value="city_asc">Orden: ciudad A-Z</option>
            <option value="lead_desc">Orden: lead time alto-bajo</option>
            <option value="orders_desc">Orden: más pedidos</option>
        </select>
        <button type="button" id="erp-purchase-suppliers-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-purchase-suppliers-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-purchase-suppliers-search" type="text" placeholder="Buscar por nombre, código, email o ciudad..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-purchase-suppliers-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Estado: todos</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <select id="erp-purchase-suppliers-filter-city" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Ciudad: todas</option>
                <?php foreach ($suppliers as $supplier): if (trim((string) ($supplier['city'] ?? '')) === '') { continue; } ?>
                    <option value="<?php echo s(mb_strtolower((string) $supplier['city'], 'UTF-8')); ?>"><?php echo s((string) $supplier['city']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-purchase-suppliers-filter-lead" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Lead time: cualquiera</option>
                <option value="fast">0-2 días</option>
                <option value="normal">3-7 días</option>
                <option value="slow">8+ días</option>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-purchase-suppliers-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Proveedor</th>
                        <th>Contacto</th>
                        <th>Ciudad</th>
                        <th>Lead time</th>
                        <th>Pedidos</th>
                        <th>Estado</th>
                        <th class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody id="erp-purchase-suppliers-table-body">
                    <?php if ($suppliers === []): ?>
                        <tr>
                            <td colspan="8" class="erp-grid-empty">Todavía no hay proveedores ERP registrados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($suppliers as $supplier): ?>
                            <?php
                                $statusText = (int) ($supplier['is_active'] ?? 0) === 1 ? 'Activo' : 'Inactivo';
                                $cityText = trim((string) ($supplier['city'] ?? ''));
                                $leadDays = (int) ($supplier['lead_time_days'] ?? 0);
                            ?>
                            <tr class="erp-grid-row"
                                data-status="<?php echo s(mb_strtolower($statusText, 'UTF-8')); ?>"
                                data-city="<?php echo s(mb_strtolower($cityText, 'UTF-8')); ?>"
                                data-lead="<?php echo $leadDays; ?>"
                                data-orders="<?php echo (int) ($supplier['orders_count'] ?? 0); ?>">
                                <td>
                                    <p class="font-semibold text-primary"><?php echo s((string) ($supplier['supplier_code'] ?? '')); ?></p>
                                </td>
                                <td>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($supplier['name'] ?? '')); ?></p>
                                        <?php if (trim((string) ($supplier['tax_id'] ?? '')) !== ''): ?>
                                            <p class="text-xs text-secondary"><?php echo s((string) ($supplier['tax_id'] ?? '')); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="space-y-1">
                                        <p class="text-primary"><?php echo s((string) ($supplier['contact_name'] ?? '-')); ?></p>
                                        <p class="text-xs text-secondary"><?php echo s((string) ($supplier['email'] ?? '-')); ?></p>
                                        <p class="text-xs text-secondary"><?php echo s((string) ($supplier['phone'] ?? '-')); ?></p>
                                    </div>
                                </td>
                                <td><?php echo s($cityText !== '' ? $cityText : '-'); ?></td>
                                <td><?php echo $leadDays; ?> d</td>
                                <td><?php echo (int) ($supplier['orders_count'] ?? 0); ?></td>
                                <td>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold <?php echo (int) ($supplier['is_active'] ?? 0) === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'; ?>">
                                        <?php echo s($statusText); ?>
                                    </span>
                                </td>
                                <td class="text-right">
                                    <button type="button"
                                            hx-get="<?php echo s($baseRouteUrl . '&edit_supplier=' . (int) $supplier['id']); ?>"
                                            hx-target="#main-content"
                                            hx-swap="innerHTML"
                                            hx-push-url="<?php echo s($baseAdminUrl . '&edit_supplier=' . (int) $supplier['id']); ?>"
                                            class="inline-flex items-center px-3 h-9 rounded-lg border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                                        Editar
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
(function () {
    const root = document.getElementById('erp-purchase-suppliers-view');
    if (!root) return;
    if (window.CoreSelect && typeof window.CoreSelect.mountAll === 'function') {
        window.CoreSelect.mountAll(root);
    }

    const searchInput = root.querySelector('#erp-purchase-suppliers-search');
    const statusFilter = root.querySelector('#erp-purchase-suppliers-filter-status');
    const cityFilter = root.querySelector('#erp-purchase-suppliers-filter-city');
    const leadFilter = root.querySelector('#erp-purchase-suppliers-filter-lead');
    const sortSelect = root.querySelector('#erp-purchase-suppliers-sort');
    const rows = () => Array.from(root.querySelectorAll('#erp-purchase-suppliers-table-body tr[data-status]'));

    const passesLead = (lead, mode) => {
        if (!mode) return true;
        if (mode === 'fast') return lead <= 2;
        if (mode === 'normal') return lead >= 3 && lead <= 7;
        if (mode === 'slow') return lead >= 8;
        return true;
    };

    const apply = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const status = (statusFilter?.value || '').trim().toLowerCase();
        const city = (cityFilter?.value || '').trim().toLowerCase();
        const lead = (leadFilter?.value || '').trim();
        const body = root.querySelector('#erp-purchase-suppliers-table-body');
        const activeRows = rows().filter((row) => {
            const text = row.textContent.toLowerCase();
            const rowStatus = row.dataset.status || '';
            const rowCity = row.dataset.city || '';
            const rowLead = Number(row.dataset.lead || 0);
            const ok = (!q || text.includes(q))
                && (!status || rowStatus === status)
                && (!city || rowCity === city)
                && passesLead(rowLead, lead);
            row.style.display = ok ? '' : 'none';
            return ok;
        });

        const sort = sortSelect?.value || 'name_asc';
        const sorted = [...activeRows].sort((a, b) => {
            if (sort === 'city_asc') {
                return (a.dataset.city || '').localeCompare(b.dataset.city || '', 'es');
            }
            if (sort === 'lead_desc') {
                return Number(b.dataset.lead || 0) - Number(a.dataset.lead || 0);
            }
            if (sort === 'orders_desc') {
                return Number(b.dataset.orders || 0) - Number(a.dataset.orders || 0);
            }
            return a.children[1].innerText.localeCompare(b.children[1].innerText, 'es');
        });
        sorted.forEach((row) => body.appendChild(row));
    };

    [searchInput, statusFilter, cityFilter, leadFilter, sortSelect].forEach((el) => {
        el?.addEventListener('input', apply);
        el?.addEventListener('change', apply);
    });
    root.querySelector('#erp-purchase-suppliers-reset')?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (statusFilter) statusFilter.value = '';
        if (cityFilter) cityFilter.value = '';
        if (leadFilter) leadFilter.value = '';
        if (sortSelect) sortSelect.value = 'name_asc';
        apply();
    });
    root.querySelector('#erp-purchase-suppliers-filter-toggle')?.addEventListener('click', () => {
        root.querySelector('#erp-purchase-suppliers-filters-panel')?.classList.toggle('hidden');
    });
    apply();
})();
</script>
