<?php
/**
 * Analítica del taller sobre las órdenes entregadas: facturación, ticket medio,
 * margen, aprobación de presupuestos, entrega en plazo, ranking de averías y
 * desglose por tipo de vehículo y marca/modelo. Exporta las órdenes a CSV.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/cierre.php';
if (is_file(__DIR__ . '/../lib/vehiculos.php')) {
    require_once __DIR__ . '/../lib/vehiculos.php';
}

$gtaDesde = (string) ($_GET['desde'] ?? '') !== '' && strtotime((string) $_GET['desde']) ? date('Y-m-d', strtotime((string) $_GET['desde'])) : date('Y-m-d', strtotime('-12 months'));
$gtaHasta = (string) ($_GET['hasta'] ?? '') !== '' && strtotime((string) $_GET['hasta']) ? date('Y-m-d', strtotime((string) $_GET['hasta'])) : date('Y-m-d');
$gtaTipos = function_exists('gtv_tipos') ? gtv_tipos() : [];
$gtaTipo = isset($gtaTipos[$_GET['tipo'] ?? '']) ? (string) $_GET['tipo'] : '';
$gtaVerCostes = true;
if (is_file(__DIR__ . '/../lib/permisos.php')) {
    require_once __DIR__ . '/../lib/permisos.php';
    $gtaVerCostes = gt_puede($pdo, 'gt_orden.ver_costes');
}
$gtaD = ['filas' => [], 'kpis' => [], 'por_tipo' => [], 'por_modelo' => [], 'averias' => []];
$gtaFallo = '';
try {
    $gtaD = gtana_datos($pdo, $gtaDesde, $gtaHasta, $gtaTipo);
} catch (Throwable $e) {
    error_log('[gestion_taller] gt_analitica: ' . $e->getMessage());
    $gtaFallo = 'No se pudo calcular la analítica.';
}
$gtaK = $gtaD['kpis'];
$gtaE = static fn ($v): string => number_format((float) $v, 2, ',', '.') . ' €';
$gtaBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtaBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtaCsv = [];
foreach ($gtaD['filas'] as $f) {
    $fila = ['Orden' => $f['codigo'], 'Cerrada' => substr($f['cerrada'], 0, 10), 'Cliente' => $f['cliente'], 'Matrícula' => $f['matricula'], 'Marca' => $f['marca'], 'Modelo' => $f['modelo'], 'Tipo de vehículo' => $f['tipo_label'], 'Tipo de orden' => $f['tipo_orden'], 'Base imponible' => $f['base'], 'Total' => $f['total'], 'Cobrado' => $f['cobrado'], 'Estado del cobro' => $f['cobro'], 'Días en taller' => $f['dias'], 'Entrega en plazo' => $f['en_plazo'] === null ? '' : ($f['en_plazo'] ? 'Sí' : 'No')];
    if ($gtaVerCostes) {
        $fila += ['Coste piezas' => $f['coste_piezas'], 'Horas' => $f['horas'], 'Coste mano de obra' => $f['coste_mo'], 'Margen' => $f['margen']];
    }
    $gtaCsv[] = $fila;
}
$gtaKpis = [
    ['Órdenes entregadas', (string) (int) ($gtaK['ordenes'] ?? 0)],
    ['Facturación (sin IVA)', $gtaE($gtaK['facturacion'] ?? 0)],
    ['Ticket medio', $gtaE($gtaK['ticket'] ?? 0)],
];
if ($gtaVerCostes) {
    $gtaKpis[] = ['Margen' . ((float) ($gtaK['coste_hora'] ?? 0) > 0 ? '' : ' (sobre piezas)'), $gtaE($gtaK['margen'] ?? 0) . ' · ' . number_format((float) ($gtaK['margen_pct'] ?? 0), 1, ',', '.') . ' %'];
}
$gtaKpis[] = ['Presupuestos aprobados', ($gtaK['aprobacion_pct'] ?? null) === null ? '—' : number_format((float) $gtaK['aprobacion_pct'], 1, ',', '.') . ' %'];
$gtaKpis[] = ['Entregadas en plazo', ($gtaK['plazo_pct'] ?? null) === null ? '—' : number_format((float) $gtaK['plazo_pct'], 1, ',', '.') . ' %'];
$gtaKpis[] = ['Días medios en taller', number_format((float) ($gtaK['dias_medio'] ?? 0), 1, ',', '.')];
$gtaKpis[] = ['Pendiente de cobro', $gtaE($gtaK['pendiente_cobro'] ?? 0)];
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gt-analitica="1">
    <?php if ($gtaFallo !== ''): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($gtaFallo); ?></p></div><?php endif; ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" data-gt-csv="1" data-guia="analitica-csv" class="<?php echo s($gtaBtn); ?>"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i>Exportar órdenes (CSV)</button>
        <button type="button" onclick="window.print()" data-guia="analitica-imprimir" class="<?php echo s($gtaBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir / PDF</button>
        <a href="admin.php?view=gt_historial" hx-get="router.php?view=gt_historial" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_historial" data-guia="analitica-historial" class="<?php echo s($gtaBtn2); ?>">Historial</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Analítica del taller';
    $moduleHeroDescription = 'Órdenes entregadas entre el ' . date('d/m/Y', strtotime($gtaDesde)) . ' y el ' . date('d/m/Y', strtotime($gtaHasta)) . ($gtaTipo !== '' ? ' · ' . ($gtaTipos[$gtaTipo]['label'] ?? $gtaTipo) : ' · todos los vehículos') . '.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_analitica'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>
    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-guia="analitica-filtros" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="view" value="gt_analitica">
        <div><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gta-d">Desde</label><input id="gta-d" type="date" name="desde" value="<?php echo s($gtaDesde); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <div><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gta-h">Hasta</label><input id="gta-h" type="date" name="hasta" value="<?php echo s($gtaHasta); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <div><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gta-t">Tipo de vehículo</label><select id="gta-t" name="tipo" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Todos</option><?php foreach ($gtaTipos as $k => $t): ?><option value="<?php echo s($k); ?>" <?php echo $gtaTipo === $k ? 'selected' : ''; ?>><?php echo s((string) $t['label']); ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="<?php echo s($gtaBtn); ?>">Calcular</button>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" data-guia="analitica-kpis">
        <?php foreach ($gtaKpis as [$l, $v]): ?>
            <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><p class="text-lg font-bold text-primary mt-1"><?php echo s($v); ?></p></div>
        <?php endforeach; ?>
    </div>
    <?php if ($gtaVerCostes && (float) ($gtaK['coste_hora'] ?? 0) <= 0): ?><p class="text-xs text-secondary">El margen solo descuenta el coste de las piezas. Indica el coste por hora de la mano de obra en Config Taller para incluirlo.</p><?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5" data-guia="analitica-desglose">
        <?php foreach (['Por tipo de vehículo' => $gtaD['por_tipo'], 'Por marca y modelo (15 con más facturación)' => $gtaD['por_modelo']] as $titulo => $grupo): ?>
            <section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
                <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($titulo); ?></h3>
                <?php if ($grupo === []): ?><p class="text-sm text-secondary">Sin órdenes en el periodo.</p><?php else: ?>
                    <table class="w-full text-sm">
                        <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="py-1 pr-2"></th><th class="py-1 pr-2 text-right">Órdenes</th><th class="py-1 pr-2 text-right">Facturación</th><th class="py-1 pr-2 text-right">Ticket medio</th><?php if ($gtaVerCostes): ?><th class="py-1 text-right">Margen</th><?php endif; ?></tr></thead>
                        <tbody class="divide-y divide-secondary/10">
                            <?php foreach ($grupo as $g): ?><tr><td class="py-1.5 pr-2 text-primary"><?php echo s((string) $g['clave']); ?></td><td class="py-1.5 pr-2 text-right"><?php echo (int) $g['ordenes']; ?></td><td class="py-1.5 pr-2 text-right"><?php echo s($gtaE($g['base'])); ?></td><td class="py-1.5 pr-2 text-right"><?php echo s($gtaE($g['ticket'])); ?></td><?php if ($gtaVerCostes): ?><td class="py-1.5 text-right"><?php echo s($gtaE($g['margen'])); ?></td><?php endif; ?></tr><?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3" data-guia="analitica-averias">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Ranking de averías (incidencias por zona del vehículo)</h3>
        <?php if ($gtaD['averias'] === []): ?><p class="text-sm text-secondary">Sin incidencias técnicas registradas en el periodo.</p><?php else: $gtaMax = max($gtaD['averias']); ?>
            <ul class="space-y-1.5">
                <?php foreach ($gtaD['averias'] as $zona => $num): ?>
                    <li class="flex items-center gap-3 text-sm"><span class="w-56 shrink-0 truncate text-primary"><?php echo s((string) $zona); ?></span><span class="h-2 rounded bg-tertiary/60" style="width: <?php echo max(4, (int) round($num / $gtaMax * 60)); ?>%"></span><span class="label-mono text-[10px] text-secondary"><?php echo (int) $num; ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <script type="application/json" data-gt-csv-datos><?php echo json_encode($gtaCsv, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
</div>
<script data-fragment-script="gt-analitica-csv">
(() => {
    const root = document.querySelector('[data-gt-analitica="1"]');
    if (!root || root.dataset.gtCsvBound === '1') return;
    root.dataset.gtCsvBound = '1';
    root.addEventListener('click', (ev) => {
        if (!(ev.target instanceof Element) || !ev.target.closest('[data-gt-csv]')) return;
        let filas = [];
        try { filas = JSON.parse(root.querySelector('[data-gt-csv-datos]')?.textContent || '[]'); } catch (e) {}
        if (!filas.length) { window.CorePines?.toast?.({ type: 'error', message: 'No hay órdenes en el periodo.' }); return; }
        const cols = Object.keys(filas[0]);
        const cel = (v) => { const t = typeof v === 'number' ? String(v).replace('.', ',') : String(v ?? ''); return /[";\n]/.test(t) ? '"' + t.replace(/"/g, '""') + '"' : t; };
        const csv = [cols.map(cel).join(';')].concat(filas.map((f) => cols.map((c) => cel(f[c])).join(';'))).join('\r\n');
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'ordenes_taller_<?php echo s($gtaDesde . '_' . $gtaHasta); ?>.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    });
})();
</script>
