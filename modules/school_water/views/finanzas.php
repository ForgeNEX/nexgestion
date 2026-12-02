<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// Obtener todos los alumnos activos y sus estados financieros
$students = [];
$stats = [
    'total_esperado' => 0,
    'total_pagado' => 0,
    'total_pendiente' => 0,
    'total_fallido' => 0,
    'count_pagado' => 0,
    'count_pendiente' => 0,
    'count_fallido' => 0
];

try {
    $stmt = $pdo->query("
        SELECT id, first_name, last_name, category, payment_status, monthly_fee_cents 
        FROM mod_water_students 
        WHERE is_active = 1
        ORDER BY last_name ASC, first_name ASC
    ");
    $students = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    
    foreach ($students as $s) {
        $fee = (int)$s['monthly_fee_cents'];
        $stats['total_esperado'] += $fee;
        
        switch ($s['payment_status']) {
            case 'pagado':
                $stats['total_pagado'] += $fee;
                $stats['count_pagado']++;
                break;
            case 'pendiente':
                $stats['total_pendiente'] += $fee;
                $stats['count_pendiente']++;
                break;
            case 'fallido':
                $stats['total_fallido'] += $fee;
                $stats['count_fallido']++;
                break;
        }
    }
} catch (Throwable $e) { error_log('school_water finance view error: ' . $e->getMessage()); }

$formatCurrency = function($cents) {
    return number_format($cents / 100, 2, ',', '.') . ' €';
};
$financeTableRows = array_map(static function (array $student) use ($formatCurrency): array {
    return ['id' => (int) $student['id'], 'student' => trim((string) $student['first_name'] . ' ' . (string) $student['last_name']), 'category' => (string) $student['category'], 'fee' => $formatCurrency((int) $student['monthly_fee_cents']), 'status' => (string) $student['payment_status']];
}, $students);
$financeTablePayload = json_encode($financeTableRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Finanzas';
    $moduleHeroDescription = 'Gestión operativa de Finanzas.';
    ob_start();
?>
    <button id="water-finance-export" type="button" class="inline-flex rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold text-primary">Exportar CSV de remesas</button>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="water-finance-root" class="mx-auto max-w-[1400px] space-y-6 px-4 py-6" data-core-select-engine="native" data-ds-dashboard="1">
    <?php if ($flash): ?>
        <?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? '')); ?>
        <div data-action-feedback="1" data-feedback-type="<?= $feedbackOk ? 'success' : 'error' ?>" data-feedback-message="<?= s($feedbackMessage) ?>" data-ds-component="badge" data-ds-accent="<?= $feedbackOk ? 'success' : 'danger' ?>" data-ds-accent-role="indicator" role="<?= $feedbackOk ? 'status' : 'alert' ?>" class="rounded-md border p-4 text-sm"><?= s($feedbackMessage) ?></div>
    <?php endif; ?>

    <div data-ds-component="dashboard-layout" class="grid grid-cols-1 gap-4 md:grid-cols-4">
        <div data-ds-widget-kind="kpi" data-ds-accent="neutral" class="flex items-center gap-4 rounded-lg border border-secondary/15 bg-surface p-5">
            <div data-ds-component="icon-tile" data-ds-accent-role="icon" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full">€</div>
            <div>
                <p class="label-mono text-[10px] text-secondary">Esperado / mes</p>
                <p data-ds-accent-role="value" class="text-2xl font-black"><?= $formatCurrency($stats['total_esperado']) ?></p>
            </div>
        </div>
        
        <div data-ds-widget-kind="kpi" data-ds-accent="success" class="flex items-center gap-4 rounded-lg border border-secondary/15 bg-surface p-5">
            <div data-ds-component="icon-tile" data-ds-accent-role="icon" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full">✓</div>
            <div>
                <p data-ds-accent-role="text" class="label-mono text-[10px]">Cobrado (<?= $stats['count_pagado'] ?>)</p>
                <p data-ds-accent-role="value" class="text-2xl font-black"><?= $formatCurrency($stats['total_pagado']) ?></p>
            </div>
        </div>

        <div data-ds-widget-kind="kpi" data-ds-accent="warning" class="flex items-center gap-4 rounded-lg border border-secondary/15 bg-surface p-5">
            <div data-ds-component="icon-tile" data-ds-accent-role="icon" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full">…</div>
            <div>
                <p data-ds-accent-role="text" class="label-mono text-[10px]">Pendiente (<?= $stats['count_pendiente'] ?>)</p>
                <p data-ds-accent-role="value" class="text-2xl font-black"><?= $formatCurrency($stats['total_pendiente']) ?></p>
            </div>
        </div>

        <div data-ds-widget-kind="kpi" data-ds-accent="danger" class="flex items-center gap-4 rounded-lg border border-secondary/15 bg-surface p-5">
            <div data-ds-component="icon-tile" data-ds-accent-role="icon" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full">!</div>
            <div>
                <p data-ds-accent-role="text" class="label-mono text-[10px]">Impagado (<?= $stats['count_fallido'] ?>)</p>
                <p data-ds-accent-role="value" class="text-2xl font-black"><?= $formatCurrency($stats['total_fallido']) ?></p>
            </div>
        </div>
    </div>

    <section data-ds-widget-kind="table" class="overflow-hidden rounded-lg border border-secondary/15 bg-surface">
        <div class="flex flex-col justify-between gap-3 border-b border-secondary/10 bg-neutral/20 p-4 md:flex-row md:items-center">
            <div class="w-full md:w-72">
                <label class="sr-only" for="water-finance-search">Buscar alumno</label>
                <input id="water-finance-search" type="search" placeholder="Buscar alumno..." class="w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm outline-hidden focus:border-tertiary">
            </div>
            <label class="flex items-center gap-2 text-sm font-medium text-secondary">
                Filtrar estado:
                <select id="water-finance-status" data-core-select data-core-select-search="false" class="rounded-md border border-secondary/20 bg-surface text-sm outline-hidden">
                    <option value="all">Todos</option>
                    <option value="pagado">Pagado</option>
                    <option value="pendiente">Pendiente</option>
                    <option value="fallido">Fallido</option>
                </select>
            </label>
        </div>
        <div id="water-finance-tabulator" class="p-4"></div>
    </section>
</div>

<script data-fragment-script="water-finance-table">
(() => {
    const rows = <?php echo $financeTablePayload; ?>;
    const labels = {pagado: 'Pagado', pendiente: 'Pendiente', fallido: 'Fallido'};
    const mount = () => {
    const root = document.getElementById('water-finance-tabulator');
    if (!root || !window.Tabulator || root.dataset.mounted === '1') return;
    root.dataset.mounted = '1';
    window.CoreSelect?.mount(document.getElementById('water-finance-root') || document);
    const table = new window.Tabulator(root, {
        data: rows,
        layout: 'fitColumns',
        responsiveLayout: 'collapse',
        pagination: true,
        paginationSize: 25,
        initialSort: [{column: 'student', dir: 'asc'}],
        renderComplete: () => window.CoreSelect?.mount(root),
        columns: [
            {title: 'Alumno', field: 'student', minWidth: 200},
            {title: 'Categoría', field: 'category', headerFilter: 'list', headerFilterParams: {valuesLookup: true}},
            {title: 'Cuota mensual', field: 'fee', hozAlign: 'right'},
            {title: 'Estado', field: 'status', formatter: (cell) => { const value=cell.getValue(); const accent=value==='pagado'?'success':(value==='fallido'?'danger':'warning'); return `<span data-ds-component="badge" data-ds-accent="${accent}" data-ds-accent-role="badge" class="inline-flex rounded-full border border-secondary/20 px-2 py-1 text-xs">${labels[value]||value}</span>`; }},
            {title: 'Cambiar estado', field: 'id', width: 180, headerSort: false, formatter: (cell) => `<select data-finance-status-update="1" data-student-id="${Number(cell.getValue())}" data-core-select data-core-select-engine="native" data-core-select-search="false" class="rounded border border-secondary/20 px-2 py-1 text-xs"><option value="">Cambiar a…</option><option value="pagado">Pagado</option><option value="pendiente">Pendiente</option><option value="fallido">Fallido</option></select>`}
        ]
    });
    root.addEventListener('change', (event) => {
        const control = event.target instanceof Element ? event.target.closest('[data-finance-status-update="1"]') : null;
        if (!(control instanceof HTMLSelectElement) || !window.htmx) return;
        const status = window.CoreSelect?.getValue ? window.CoreSelect.getValue(control) : control.value;
        const studentId = Number(control.dataset.studentId || 0);
        if (!status || studentId <= 0) return;
        window.htmx.ajax('POST', 'router.php?view=water_finanzas&action=update_payment_status', {target: '#main-content', swap: 'innerHTML', values: {student_id: studentId, payment_status: status}});
    });
    const applyFilters = () => {
        const query = (document.getElementById('water-finance-search')?.value || '').trim().toLocaleLowerCase('es');
        const statusControl = document.getElementById('water-finance-status');
        const status = statusControl ? (window.CoreSelect?.getValue ? window.CoreSelect.getValue(statusControl) : statusControl.value) : 'all';
        table.setFilter((row) => (query === '' || String(row.student || '').toLocaleLowerCase('es').includes(query)) && (status === 'all' || row.status === status));
    };
    document.getElementById('water-finance-search')?.addEventListener('input', applyFilters);
    document.getElementById('water-finance-status')?.addEventListener('change', applyFilters);
    document.getElementById('water-finance-export')?.addEventListener('click', () => table.download('csv', 'remesas_natacion.csv'));
    };
    if (typeof window.Tabulator === 'function') mount();
    else if (window.CRMAssetLoader) window.CRMAssetLoader.load('tabulator').then(mount).catch((error) => console.error('[Natación] No se pudo cargar Tabulator.', error));
})();
</script>
