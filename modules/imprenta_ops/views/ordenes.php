<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

$orders = [];
try {
    $stmt = $pdo->query('
        SELECT o.*, j.title as job_title, j.quantity as job_quantity 
        FROM mod_print_work_orders o 
        JOIN mod_print_jobs j ON o.job_id = j.id 
        ORDER BY o.id DESC LIMIT 100
    ');
    $orders = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $orders = [];
}

$statusLabels = [
    'draft' => 'Borrador',
    'planned' => 'Planificada',
    'in_production' => 'En Producción',
    'completed' => 'Completada',
    'cancelled' => 'Cancelada',
];

$toolbarHtml = '
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-ordenes-filtros\').classList.toggle(\'hidden\')">Filtros</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-ordenes-columnas\').classList.toggle(\'hidden\')">Columnas</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary">Restablecer vista</button>';

$filtersHtml = '
<div class="grid gap-3 md:grid-cols-4">
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Estado</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todos</option><option>Borrador</option><option>En Producción</option><option>Completada</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Buscar</span><input type="text" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm" placeholder="OT o Trabajo..."></label>
</div>';

$columnsHtml = '
<div class="flex flex-wrap gap-3 text-sm text-primary">
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> OT</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Trabajo Técnico</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Estado</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Fechas</label>
</div>';

$tableFooterSummary = 'Órdenes visibles: ' . count($orders);
$tableFooterPerPageControl = '<select data-core-select class="rounded-md border border-secondary/20 bg-neutral px-2 py-1 text-sm"><option>25</option><option>50</option><option>100</option></select>';
$tableFooterNav = '<span class="rounded-md border border-secondary/20 px-3 py-1 label-mono text-[10px] text-secondary">1</span>';
?>
<div data-module-root="imprenta_ops" class="space-y-5">
    <?php
        $moduleHeroKey = 'imprenta_ops_ordenes';
        $moduleHeroTitle = 'Órdenes de Producción';
        $moduleHeroDescription = 'Gestión de las órdenes de trabajo enviadas a los operarios del taller.';
        include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="rounded-md border border-secondary/20 bg-surface px-4 py-3 label-mono text-[10px] text-primary"><?php echo s((string) ($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/40 px-4 py-3 label-mono text-[10px] text-primary"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <?php $tableToolbarContentHtml = $toolbarHtml; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
    <?php $tableFiltersId = 'imprenta-ordenes-filtros'; $tableFiltersContentHtml = $filtersHtml; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>
    <?php $tableColumnsId = 'imprenta-ordenes-columnas'; $tableColumnsContentHtml = $columnsHtml; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="rounded-xl border border-secondary/15 bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-secondary/10">
                    <tr class="text-left">
                        <th class="px-4 py-3 font-semibold text-primary">OT</th>
                        <th class="px-4 py-3 font-semibold text-primary">Trabajo Técnico</th>
                        <th class="px-4 py-3 font-semibold text-primary">Estado</th>
                        <th class="px-4 py-3 font-semibold text-primary">Fechas</th>
                        <th class="px-4 py-3 font-semibold text-primary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-secondary">No hay órdenes de trabajo en el taller.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($orders as $row): ?>
                        <tr class="border-b border-secondary/10 last:border-b-0 hover:bg-neutral/30 transition-colors">
                            <td class="px-4 py-3 label-mono text-[10px] uppercase tracking-[0.16em] text-secondary"><?php echo s($row['order_number']); ?></td>
                            <td class="px-4 py-3">
                                <a href="#" hx-get="router.php?view=imprenta_ops_trabajo_detalle&id=<?php echo (int) $row['job_id']; ?>" hx-target="#main-content" class="font-semibold text-primary hover:underline hover:text-tertiary"><?php echo s($row['job_title']); ?></a>
                                <p class="text-xs text-secondary mt-1">Tirada: <?php echo (int)$row['job_quantity']; ?> uds.</p>
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded-full bg-secondary/10 px-2 py-1 label-mono text-[10px] uppercase tracking-[0.16em] <?php echo ($row['status'] === 'completed') ? 'text-green-700 bg-green-500/10' : 'text-primary'; ?>">
                                    <?php echo s($statusLabels[(string)$row['status']] ?? $row['status']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-secondary text-xs space-y-1">
                                <div><span class="text-secondary/60">Creada:</span> <?php echo s(substr($row['created_at'], 0, 10)); ?></div>
                                <?php if ($row['actual_end_at']): ?>
                                    <div><span class="text-green-600/70">Fin:</span> <?php echo s(substr($row['actual_end_at'], 0, 10)); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="#" hx-get="router.php?view=imprenta_ops_parte_trabajo&job_id=<?php echo (int) $row['job_id']; ?>" hx-target="#main-content" class="rounded-md border border-secondary/20 bg-surface px-3 py-1.5 text-xs font-medium text-primary hover:bg-neutral/50">Ver Parte</a>
                                    <?php if ($row['status'] !== 'completed'): ?>
                                        <form hx-post="router.php?view=imprenta_ops_ordenes&action=complete_order" hx-target="#main-content" hx-confirm="¿Marcar orden como Completada? Se deducirá automáticamente el stock de consumibles.">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $row['id']; ?>">
                                            <button type="submit" class="rounded-md bg-tertiary px-3 py-1.5 label-mono text-[10px] uppercase tracking-[0.16em] text-white hover:opacity-90">Completar</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php include __DIR__ . '/../../../views/partials/core_table_footer.php'; ?>
</div>
