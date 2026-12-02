<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$consumables = [];
try {
    $stmt = $pdo->query('SELECT * FROM mod_print_consumables ORDER BY id DESC LIMIT 100');
    $consumables = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $consumables = [];
}

$typeLabels = [
    'head' => 'Cabezal',
    'fuser' => 'Fusor',
    'drum' => 'Tambor',
    'belt' => 'Banda de transferencia',
    'other' => 'Otro'
];

$toolbarHtml = '
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-consumibles-filtros\').classList.toggle(\'hidden\')">Filtros</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-consumibles-columnas\').classList.toggle(\'hidden\')">Columnas</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary">Restablecer vista</button>';

$filtersHtml = '
<div class="grid gap-3 md:grid-cols-4">
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Buscar</span><input type="text" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm" placeholder="Nombre..."></label>
</div>';

$columnsHtml = '
<div class="flex flex-wrap gap-3 text-sm text-primary">
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Tipo</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Coste unitario</label>
</div>';

$tableFooterSummary = 'Consumibles visibles: ' . count($consumables);
$tableFooterPerPageControl = '<select data-core-select class="rounded-md border border-secondary/20 bg-neutral px-2 py-1 text-sm"><option>25</option><option>50</option><option>100</option></select>';
$tableFooterNav = '<span class="rounded-md border border-secondary/20 px-3 py-1 label-mono text-[10px] text-secondary">1</span>';

if (!function_exists('dashboard_tooltip_trigger')) {
    function dashboard_tooltip_trigger(string $message, string $placement = 'top'): string {
        $safeMessage = s($message);
        $safePlacement = s($placement);
        return '<span class="core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="' . $safeMessage . '" data-tooltip-placement="' . $safePlacement . '" aria-label="' . $safeMessage . '" tabindex="0" role="button"><span class="core-pines-tooltip-trigger__icon">?</span></span>';
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Consumibles (Cabezales...)';
    $moduleHeroDescription = 'Gestión operativa de Consumibles (Cabezales...).';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="imprenta_ops" class="space-y-5">
    <section class="rounded-xl border border-secondary/15 bg-surface p-6">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-secondary">Gestión de Repuestos</p>
                
            </div>
            <div x-data="{ modalOpen: false }" @keydown.escape.window="modalOpen = false; document.body.classList.remove('crm-overlay-active')" class="relative z-50 w-auto h-auto">
                <button @click="modalOpen=true; document.body.classList.add('crm-overlay-active')" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">Nuevo Consumible</button>
                <div x-show="modalOpen" class="fixed inset-0 z-[99] hidden" :class="{ 'hidden': !modalOpen, 'flex': modalOpen }" x-cloak>
                    <div x-show="modalOpen" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-300" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" @click="modalOpen=false; document.body.classList.remove('crm-overlay-active')" class="absolute inset-0 bg-primary/50 backdrop-blur-xs"></div>
                    <div class="relative h-full w-full flex items-end md:items-center justify-center p-0 md:p-4 overflow-y-auto pointer-events-none">
                        <div x-show="modalOpen" x-trap.inert.noscroll="modalOpen" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" class="w-full max-w-none md:max-w-2xl h-[100dvh] md:h-auto bg-surface border border-secondary/20 rounded-none md:rounded-xl shadow-xl my-0 md:my-8 overflow-hidden pointer-events-auto flex flex-col">
                            <div class="px-5 py-3.5 border-b border-secondary/10 flex items-center justify-between shrink-0">
                                <h3 class="text-lg font-display font-bold tracking-tight text-primary">Nuevo Consumible</h3>
                                <button @click="modalOpen=false; document.body.classList.remove('crm-overlay-active')" type="button" aria-label="Cerrar" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-secondary hover:text-primary hover:bg-neutral border border-secondary/20 transition-colors focus-visible:ring-2 focus-visible:ring-tertiary/40">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                </button>
                            </div>
                            <div class="p-4 md:p-5 overflow-y-auto min-w-0">
                                <form hx-post="router.php?view=imprenta_ops_consumibles&action=save_consumable" hx-target="#main-content" @submit="modalOpen=false; document.body.classList.remove('crm-overlay-active')" class="grid gap-4 md:grid-cols-4">
                                    <label class="space-y-1 md:col-span-4">
                                        <span class="text-xs font-medium text-secondary">Nombre del repuesto</span>
                                        <input type="text" name="name" required maxlength="190" placeholder="Ej: Cabezal Cyan..." class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <label class="space-y-1 md:col-span-2">
                                        <span class="text-xs font-medium text-secondary">Tipo</span>
                                        <select name="consumable_type" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                            <?php foreach ($typeLabels as $val => $lbl): ?>
                                                <option value="<?php echo s($val); ?>"><?php echo s($lbl); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="space-y-1 md:col-span-2">
                                        <span class="text-xs font-medium text-secondary">Coste de reposición (€)</span>
                                        <input type="number" step="0.0001" min="0" name="cost" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                                    </label>
                                    <div class="md:col-span-4 flex justify-end mt-4 pt-4 border-t border-secondary/10">
                                        <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">Añadir consumible</button>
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
        <div class="rounded-md border border-secondary/20 bg-surface px-4 py-3 text-sm font-medium text-primary"><?php echo s((string) ($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/40 px-4 py-3 text-sm font-medium text-primary"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <?php $tableToolbarContentHtml = $toolbarHtml; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
    <?php $tableFiltersId = 'imprenta-consumibles-filtros'; $tableFiltersContentHtml = $filtersHtml; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>
    <?php $tableColumnsId = 'imprenta-consumibles-columnas'; $tableColumnsContentHtml = $columnsHtml; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="rounded-xl border border-secondary/15 bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-secondary/10">
                    <tr class="text-left">
                        <th class="px-4 py-3 font-semibold text-primary">Consumible</th>
                        <th class="px-4 py-3 font-semibold text-primary">Tipo</th>
                        <th class="px-4 py-3 font-semibold text-primary text-right">Coste Unitario</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($consumables === []): ?>
                        <tr>
                            <td colspan="3" class="px-4 py-8 text-center text-sm text-secondary">No hay consumibles configurados. Añade cabezales o fusores para asignarlos a las máquinas y medir su desgaste.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($consumables as $con): ?>
                            <tr class="border-b border-secondary/10 last:border-b-0">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-primary"><?php echo s((string) ($con['name'] ?? '')); ?></p>
                                </td>
                                <td class="px-4 py-3 text-secondary"><?php echo s($typeLabels[(string) ($con['consumable_type'] ?? 'other')] ?? 'Consumible'); ?></td>
                                <td class="px-4 py-3 text-primary font-medium text-right"><?php echo s(number_format((float) ($con['cost'] ?? 0), 4, ',', '.')); ?> €</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php include __DIR__ . '/../../../views/partials/core_table_footer.php'; ?>
</div>
