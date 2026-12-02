<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$rows = [];
try {
    $stmt = $pdo->query('SELECT * FROM mod_print_materials ORDER BY id DESC LIMIT 100');
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $rows = [];
}

$typeLabels = [
    'paper' => 'Papel',
    'ink' => 'Tinta',
    'support' => 'Soporte',
    'packaging' => 'Packaging',
    'other' => 'Otro',
];

$toolbarHtml = '
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-materiales-filtros\').classList.toggle(\'hidden\')">Filtros</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary">Orden</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-materiales-columnas\').classList.toggle(\'hidden\')">Columnas</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary">Restablecer vista</button>';

$filtersHtml = '
<div class="grid gap-3 md:grid-cols-4">
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Tipo</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todos</option><option>Papel</option><option>Tinta</option><option>Soporte</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Riesgo</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todos</option><option>OK</option><option>Bajo mínimo</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Máquina</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todas</option><option>Konica SRA3</option><option>Speedmaster 52</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Buscar</span><input type="text" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm" placeholder="Material o SKU"></label>
</div>';

$columnsHtml = '
<div class="flex flex-wrap gap-3 text-sm text-primary">
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Coste unitario</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Stock mínimo</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Riesgo</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Tipo</label>
</div>';

$tableFooterSummary = 'Materiales visibles: ' . count($rows);
$tableFooterPerPageControl = '<select data-core-select class="rounded-md border border-secondary/20 bg-neutral px-2 py-1 text-sm"><option>25</option><option>50</option></select>';
$tableFooterNav = '<span class="rounded-md border border-secondary/20 px-3 py-1 label-mono text-[10px] text-secondary">1</span>';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Materiales y Stock';
    $moduleHeroDescription = 'Gestión operativa de Materiales y Stock.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="imprenta_ops" class="space-y-5">
    <section class="rounded-xl border border-secondary/15 bg-surface p-6">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-secondary">Stock técnico propio</p>
                <p class="mt-2 max-w-3xl text-sm text-secondary">Esta vista ya permite alta mínima real de materiales para que el cálculo técnico pueda elegir papel o soporte compatibles.</p>
            </div>
            <div x-data="{ modalOpen: false }" @keydown.escape.window="modalOpen = false; document.body.classList.remove('crm-overlay-active')" class="relative z-50 w-auto h-auto">
                <button @click="modalOpen=true; document.body.classList.add('crm-overlay-active')" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">Nuevo material</button>
                <div x-show="modalOpen" class="fixed inset-0 z-[99] hidden" :class="{ 'hidden': !modalOpen, 'flex': modalOpen }" x-cloak>
                    <div x-show="modalOpen" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-300" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" @click="modalOpen=false; document.body.classList.remove('crm-overlay-active')" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
                    <div class="relative h-full w-full flex items-end md:items-center justify-center p-0 md:p-4 overflow-y-auto pointer-events-none">
                        <div x-show="modalOpen" x-trap.inert.noscroll="modalOpen" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" class="w-full max-w-none md:max-w-2xl h-[100dvh] md:h-auto bg-surface border border-secondary/20 rounded-none md:rounded-xl shadow-xl my-0 md:my-8 overflow-hidden pointer-events-auto flex flex-col">
                            <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center justify-between shrink-0">
                                <h3 class="text-lg font-display font-bold tracking-tight text-primary">Nuevo material</h3>
                                <button @click="modalOpen=false; document.body.classList.remove('crm-overlay-active')" type="button" aria-label="Cerrar" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-secondary hover:text-primary hover:bg-neutral border border-secondary/20 transition-colors focus-visible:ring-2 focus-visible:ring-tertiary/40">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                </button>
                            </div>
                            <div class="p-4 md:p-5 overflow-y-auto min-w-0">
                                <form hx-post="router.php?view=imprenta_ops_materiales&action=save_material" hx-target="#main-content" @submit="modalOpen=false; document.body.classList.remove('crm-overlay-active')" class="grid gap-4 md:grid-cols-4">
                                    <label class="space-y-1 md:col-span-2">
                                        <span class="text-xs font-medium text-secondary">Nombre</span>
                                        <input type="text" name="name" required maxlength="190" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Referencia</span>
                                        <input type="text" name="sku" maxlength="50" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm uppercase">
                                    </label>
                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Categoría</span>
                                        <input type="text" name="category" maxlength="50" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Unidad</span>
                                        <select name="unit_code" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                            <option value="m2">Metros Cuadrados (m²)</option>
                                            <option value="m">Metros Lineales (m)</option>
                                            <option value="unidad">Unidades</option>
                                            <option value="resma">Resmas</option>
                                        </select>
                                    </label>
                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Stock actual</span>
                                        <input type="number" step="0.01" min="0" name="stock_qty" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Stock mínimo</span>
                                        <input type="number" step="0.01" min="0" name="min_stock_qty" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <label class="space-y-1">
                                        <span class="text-xs font-medium text-secondary">Coste unitario</span>
                                        <input type="number" step="0.0001" min="0" name="cost_unit" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <div class="md:col-span-4 flex justify-end mt-4 pt-4 border-t border-secondary/10">
                                        <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">Añadir material</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="rounded-md border border-secondary/20 bg-surface px-4 py-3 label-mono text-[10px] text-primary"><?php echo s((string) ($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/40 px-4 py-3 label-mono text-[10px] text-primary"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <?php $tableToolbarContentHtml = $toolbarHtml; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
    <?php $tableFiltersId = 'imprenta-materiales-filtros'; $tableFiltersContentHtml = $filtersHtml; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>
    <?php $tableColumnsId = 'imprenta-materiales-columnas'; $tableColumnsContentHtml = $columnsHtml; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="rounded-xl border border-secondary/15 bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-secondary/10">
                    <tr class="text-left">
                        <th class="px-4 py-3 font-semibold text-primary">Material</th>
                        <th class="px-4 py-3 font-semibold text-primary">Tipo</th>
                        <th class="px-4 py-3 font-semibold text-primary">Stock</th>
                        <th class="px-4 py-3 font-semibold text-primary">Mínimo</th>
                        <th class="px-4 py-3 font-semibold text-primary">Coste u.</th>
                        <th class="px-4 py-3 font-semibold text-primary">Riesgo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows === []): ?>
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-secondary">No hay materiales todavía. Añade al menos un papel para poder calcular trabajos técnicos.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $risk = ((float) ($row['stock_qty'] ?? 0) <= (float) ($row['min_stock_qty'] ?? 0)) ? 'Bajo mínimo' : 'OK';
                            ?>
                            <tr class="border-b border-secondary/10 last:border-b-0">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-primary"><?php echo s((string) ($row['name'] ?? '')); ?></p>
                                    <p class="text-xs text-secondary"><?php echo s((string) ($row['sku'] ?? 'Sin SKU')); ?><?php echo !empty($row['width_mm']) && !empty($row['height_mm']) ? ' · ' . s((string) $row['width_mm']) . 'x' . s((string) $row['height_mm']) . ' mm' : ''; ?></p>
                                </td>
                                <td class="px-4 py-3 text-secondary"><?php echo s($typeLabels[(string) ($row['material_type'] ?? 'other')] ?? 'Otro'); ?></td>
                                <td class="px-4 py-3 text-secondary"><?php echo s(number_format((float) ($row['stock_qty'] ?? 0), 3, ',', '.')) . ' ' . s((string) ($row['unit_code'] ?? '')); ?></td>
                                <td class="px-4 py-3 text-secondary"><?php echo s(number_format((float) ($row['min_stock_qty'] ?? 0), 3, ',', '.')); ?></td>
                                <td class="px-4 py-3 text-secondary"><?php echo s(number_format((float) ($row['cost_unit'] ?? 0), 4, ',', '.')); ?> €</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-secondary/10 px-2 py-1 label-mono text-[10px] uppercase tracking-[0.16em] text-primary"><?php echo s($risk); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php include __DIR__ . '/../../../views/partials/core_table_footer.php'; ?>
</div>
