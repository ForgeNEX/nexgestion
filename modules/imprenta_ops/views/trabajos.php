<?php
/** @var PDO $pdo */
$rows = [];
try {
    $stmt = $pdo->query('SELECT j.id, j.title, j.job_type, j.status, j.quantity, j.client_id, j.prospect_id, j.proposal_id, (SELECT COUNT(*) FROM mod_print_job_components c WHERE c.job_id = j.id) AS component_count FROM mod_print_jobs j ORDER BY j.id DESC LIMIT 100');
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $rows = [];
}

$jobTypeLabels = [
    'general' => 'General',
    'flyer' => 'Flyer',
    'card' => 'Tarjeta',
    'catalog' => 'Catálogo',
    'poster' => 'Cartelería',
    'packaging' => 'Packaging',
];

$statusLabels = [
    'draft' => 'Borrador',
    'estimating' => 'En cálculo',
    'ready_for_ot' => 'Listo para OT',
    'in_production' => 'En producción',
    'completed' => 'Completado',
    'cancelled' => 'Cancelado',
];

$toolbarHtml = '
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-trabajos-filtros\').classList.toggle(\'hidden\')">Filtros</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary">Orden</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary" onclick="document.getElementById(\'imprenta-trabajos-columnas\').classList.toggle(\'hidden\')">Columnas</button>
<button type="button" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-primary">Restablecer vista</button>';

$filtersHtml = '
<div class="grid gap-3 md:grid-cols-4">
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Estado</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todos</option><option>Borrador</option><option>En cálculo</option><option>Listo para OT</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Tipo</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todos</option><option>Flyer</option><option>Tarjeta</option><option>Catálogo</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Vinculación</span><select data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option>Todas</option><option>Sin vincular</option><option>Cliente</option><option>Propuesta</option></select></label>
  <label class="space-y-1"><span class="label-mono text-[9px] text-secondary uppercase">Buscar</span><input type="text" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm" placeholder="Código o título"></label>
</div>';

$columnsHtml = '
<div class="flex flex-wrap gap-3 text-sm text-primary">
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Código</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Vinculación</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Máquina sugerida</label>
  <label class="inline-flex items-center gap-2"><input type="checkbox" checked> Estado</label>
</div>';

$tableFooterSummary = 'Trabajos visibles: ' . count($rows);
$tableFooterPerPageControl = '<select data-core-select class="rounded-md border border-secondary/20 bg-neutral px-2 py-1 text-sm"><option>25</option><option>50</option></select>';
$tableFooterNav = '<span class="rounded-md border border-secondary/20 px-3 py-1 label-mono text-[10px] text-secondary">1</span>';
?>
<div data-module-root="imprenta_ops" class="space-y-5">
    <?php ob_start(); ?>
        <a href="#" hx-get="router.php?view=imprenta_ops_trabajo_detalle" hx-target="#main-content" class="rounded-md bg-tertiary px-4 py-2 label-mono text-[10px] uppercase tracking-[0.16em] text-white hover:opacity-90 transition-opacity">Nuevo trabajo</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'imprenta_ops_trabajos';
        $moduleHeroTitle = 'Trabajos Técnicos';
        $moduleHeroDescription = 'Presupuestos y trabajos que serán procesados en el taller.';
        include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php $tableToolbarContentHtml = $toolbarHtml; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
    <?php $tableFiltersId = 'imprenta-trabajos-filtros'; $tableFiltersContentHtml = $filtersHtml; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>
    <?php $tableColumnsId = 'imprenta-trabajos-columnas'; $tableColumnsContentHtml = $columnsHtml; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="rounded-xl border border-secondary/15 bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-secondary/10">
                    <tr class="text-left">
                        <th class="px-4 py-3 font-semibold text-primary">Código</th>
                        <th class="px-4 py-3 font-semibold text-primary">Trabajo</th>
                        <th class="px-4 py-3 font-semibold text-primary">Vinculación CRM</th>
                        <th class="px-4 py-3 font-semibold text-primary">Tipo</th>
                        <th class="px-4 py-3 font-semibold text-primary">Estado</th>
                        <th class="px-4 py-3 font-semibold text-primary">Cantidad</th>
                        <th class="px-4 py-3 font-semibold text-primary">Componentes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows === []): ?>
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-secondary">Todavía no hay trabajos técnicos. Crea el primero para arrancar el flujo real del módulo.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $linkLabel = 'Sin vincular';
                            if ((int) ($row['proposal_id'] ?? 0) > 0) {
                                $linkLabel = 'Propuesta #' . (int) $row['proposal_id'];
                            } elseif ((int) ($row['client_id'] ?? 0) > 0) {
                                $linkLabel = 'Cliente #' . (int) $row['client_id'];
                            } elseif ((int) ($row['prospect_id'] ?? 0) > 0) {
                                $linkLabel = 'Prospecto #' . (int) $row['prospect_id'];
                            }
                            ?>
                            <tr class="border-b border-secondary/10 last:border-b-0">
                                <td class="px-4 py-3 label-mono text-[10px] uppercase tracking-[0.16em] text-secondary">TEC-<?php echo str_pad((string) ((int) ($row['id'] ?? 0)), 4, '0', STR_PAD_LEFT); ?></td>
                                <td class="px-4 py-3">
                                    <a href="#" hx-get="router.php?view=imprenta_ops_trabajo_detalle&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="font-semibold text-primary hover:text-tertiary"><?php echo s((string) ($row['title'] ?? '')); ?></a>
                                    <p class="text-xs text-secondary">Detalle editable del trabajo técnico</p>
                                </td>
                                <td class="px-4 py-3 text-secondary"><?php echo s($linkLabel); ?></td>
                                <td class="px-4 py-3 text-secondary"><?php echo s($jobTypeLabels[(string) ($row['job_type'] ?? 'general')] ?? 'General'); ?></td>
                                <td class="px-4 py-3"><span class="rounded-full bg-secondary/10 px-2 py-1 label-mono text-[10px] uppercase tracking-[0.16em] text-primary"><?php echo s($statusLabels[(string) ($row['status'] ?? 'draft')] ?? 'Borrador'); ?></span></td>
                                <td class="px-4 py-3 text-secondary"><?php echo number_format((int) ($row['quantity'] ?? 0), 0, ',', '.'); ?></td>
                                <td class="px-4 py-3 text-secondary"><?php echo (int) ($row['component_count'] ?? 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php include __DIR__ . '/../../../views/partials/core_table_footer.php'; ?>
</div>
