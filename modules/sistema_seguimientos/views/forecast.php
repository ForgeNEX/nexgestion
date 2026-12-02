<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// Cargar prospectos activos con monto y probabilidad
$prospects = [];
try {
    $sql = "SELECT p.id, p.name, p.company_name, p.section, p.probability_pct, p.estimated_amount,
                   p.next_action_date, p.sector_id, p.created_at,
                   s.name AS sector_name
            FROM mod_gpc_prospects p LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
            WHERE p.section IN ('PROSPECTS','KANBAN','FOLLOWUP','CLIENTS')
            ORDER BY p.next_action_date ASC, p.id DESC";
    $prospects = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$totalPipeline = 0; $totalWeighted = 0; $countWeighted = 0;
$bySection = [];
$byMonth = [];

foreach ($prospects as $p) {
    $amount = gpc_prospect_amount($pdo, $p);
    if ($amount <= 0) continue;
    $prob = gpc_prospect_probability($p);
    $weighted = $amount * ($prob / 100);
    $totalPipeline += $amount;
    $totalWeighted += $weighted;
    $countWeighted++;

    $section = (string)$p['section'];
    if (!isset($bySection[$section])) $bySection[$section] = ['count' => 0, 'total' => 0, 'weighted' => 0];
    $bySection[$section]['count']++;
    $bySection[$section]['total'] += $amount;
    $bySection[$section]['weighted'] += $weighted;

    $month = !empty($p['next_action_date']) ? substr((string)$p['next_action_date'], 0, 7) : substr((string)$p['created_at'], 0, 7);
    if (!isset($byMonth[$month])) $byMonth[$month] = ['count' => 0, 'total' => 0, 'weighted' => 0];
    $byMonth[$month]['count']++;
    $byMonth[$month]['total'] += $amount;
    $byMonth[$month]['weighted'] += $weighted;
}
ksort($byMonth);

// Chart embudo por sección
$sectionCats = []; $sectionVals = []; $sectionWeighted = [];
foreach (['PROSPECTS','KANBAN','FOLLOWUP','CLIENTS'] as $sec) {
    $sectionCats[] = (gpc_section_catalog()[$sec]['label'] ?? $sec) . ' (' . gpc_default_probability($sec) . '%)';
    $sectionVals[] = (float)($bySection[$sec]['total'] ?? 0);
    $sectionWeighted[] = (float)($bySection[$sec]['weighted'] ?? 0);
}
$funnelChart = json_encode([
    'chart'   => ['type' => 'bar', 'height' => 280, 'toolbar' => ['show' => false]],
    'series'  => [
        ['name' => 'Valor bruto', 'data' => array_map(fn($v) => round($v, 2), $sectionVals)],
        ['name' => 'Valor weighted', 'data' => array_map(fn($v) => round($v, 2), $sectionWeighted)],
    ],
    'xaxis'   => ['categories' => $sectionCats],
    'colors'  => ['#94a3b8', '#10b981'],
    'plotOptions' => ['bar' => ['borderRadius' => 4, 'columnWidth' => '50%']],
    'dataLabels' => ['enabled' => false],
    'legend'  => ['position' => 'top'],
], JSON_UNESCAPED_UNICODE);

// Chart por mes (proyección)
$months = array_keys($byMonth);
$monthsVals = array_map(fn($m) => round($byMonth[$m]['weighted'], 2), $months);
$monthChart = json_encode([
    'chart'   => ['type' => 'line', 'height' => 240, 'toolbar' => ['show' => false]],
    'series'  => [['name' => 'Weighted forecast (€)', 'data' => $monthsVals]],
    'xaxis'   => ['categories' => $months],
    'colors'  => ['#6366f1'],
    'stroke'  => ['curve' => 'smooth', 'width' => 3],
    'markers' => ['size' => 5],
], JSON_UNESCAPED_UNICODE);
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_forecast', 'Forecast de ingresos',
        sprintf("%d prospectos con valor · pipeline %s € · weighted %s €", $countWeighted, number_format($totalPipeline, 0), number_format($totalWeighted, 0)),
        $flash); ?>

    <section class="grid grid-cols-2 md:grid-cols-4 gap-3" data-auto-animate="1">
        <?php
        $coreKpiCard = ['id' => 'gpc-forecast-pipeline', 'label' => 'Pipeline total', 'value' => number_format($totalPipeline, 0) . ' €', 'hint' => $countWeighted . ' oportunidades', 'tone' => 'neutral', 'density' => 'compact', 'surface' => true];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
        $coreKpiCard = ['id' => 'gpc-forecast-weighted', 'label' => 'Weighted forecast', 'value' => number_format($totalWeighted, 0) . ' €', 'hint' => 'Tras aplicar probabilidades', 'tone' => 'neutral', 'density' => 'compact', 'surface' => true];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
        $coreKpiCard = ['id' => 'gpc-forecast-conversion', 'label' => 'Conversión esperada', 'value' => ($totalPipeline > 0 ? (int) round($totalWeighted * 100 / $totalPipeline) : 0) . '%', 'hint' => 'Weighted / pipeline', 'tone' => 'neutral', 'density' => 'compact', 'surface' => true];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
        $coreKpiCard = ['id' => 'gpc-forecast-average-ticket', 'label' => 'Ticket medio', 'value' => number_format($countWeighted > 0 ? $totalPipeline / $countWeighted : 0, 0) . ' €', 'hint' => 'Por oportunidad', 'tone' => 'neutral', 'density' => 'compact', 'surface' => true];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
        ?>
    </section>

    <?php
    $snaps = [];
    try {
        $snaps = $pdo->query("SELECT snapshot_date, SUM(total_value) AS value, SUM(prospect_count) AS cnt
                              FROM mod_gpc_pipeline_snapshots
                              WHERE snapshot_date >= date('now','-90 days')
                              GROUP BY snapshot_date ORDER BY snapshot_date ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}
    $evoChart = json_encode([
        'chart'   => ['type' => 'area', 'height' => 200, 'toolbar' => ['show' => false]],
        'series'  => [['name' => 'Pipeline value', 'data' => array_map(fn($s) => round((float)$s['value'], 2), $snaps)]],
        'xaxis'   => ['categories' => array_column($snaps, 'snapshot_date'), 'labels' => ['show' => false]],
        'colors'  => ['#10b981'],
        'fill'    => ['type' => 'gradient', 'gradient' => ['shadeIntensity' => 1, 'opacityFrom' => 0.4, 'opacityTo' => 0.05]],
        'stroke'  => ['curve' => 'smooth', 'width' => 2],
        'dataLabels' => ['enabled' => false],
    ], JSON_UNESCAPED_UNICODE);
    ?>
    <section class="bg-surface rounded-lg border border-secondary/15 p-4">
        <div class="flex items-center justify-between mb-2">
            <h3 class="text-[12px] label-mono text-secondary uppercase">Evolución pipeline (90 últimos días)</h3>
            <form hx-post="<?php echo s(gpc_url('gpc_forecast', ['action' => 'pipeline_snapshot'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">
                    <i data-lucide="camera" class="w-3 h-3"></i> Capturar snapshot hoy
                </button>
            </form>
        </div>
        <?php if ($snaps): ?>
            <div data-crm-chart="echarts" data-chart-config='<?php echo s($evoChart); ?>'></div>
            <p class="text-[10px] text-secondary mt-2">
                <?php echo count($snaps); ?> snapshots · cron: <code class="bg-neutral px-1 rounded">router.php?view=gpc_forecast&amp;action=pipeline_snapshot&amp;cron=1</code>
            </p>
        <?php else: ?>
            <p class="text-[12px] text-secondary py-4 text-center">
                Sin snapshots aún. Captura uno con el botón superior o configura el cron diario.
            </p>
        <?php endif; ?>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-2 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/15 p-4">
            <h3 class="text-[12px] label-mono text-secondary uppercase mb-2">Valor por sección (probabilidad default)</h3>
            <div data-crm-chart="echarts" data-chart-config='<?php echo s($funnelChart); ?>'></div>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/15 p-4">
            <h3 class="text-[12px] label-mono text-secondary uppercase mb-2">Proyección por mes (weighted)</h3>
            <?php if ($months): ?>
                <div data-crm-chart="echarts" data-chart-config='<?php echo s($monthChart); ?>'></div>
            <?php else: ?>
                <p class="text-[12px] text-secondary py-6 text-center">Sin oportunidades con valor para proyectar.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden">
        <table class="w-full text-[12px]">
            <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                <tr>
                    <th class="text-left px-3 py-2">Prospecto</th>
                    <th class="text-left px-3 py-2">Sector</th>
                    <th class="text-left px-3 py-2">Sección</th>
                    <th class="text-left px-3 py-2">Próx. fecha</th>
                    <th class="text-right px-3 py-2">Amount</th>
                    <th class="text-right px-3 py-2">%</th>
                    <th class="text-right px-3 py-2">Weighted</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-secondary/10">
                <?php
                $top = [];
                foreach ($prospects as $p) {
                    $amount = gpc_prospect_amount($pdo, $p);
                    if ($amount > 0) {
                        $p['_amount'] = $amount;
                        $p['_prob']   = gpc_prospect_probability($p);
                        $p['_weighted'] = $amount * ($p['_prob'] / 100);
                        $top[] = $p;
                    }
                }
                usort($top, fn($a, $b) => ($b['_weighted'] ?? 0) <=> ($a['_weighted'] ?? 0));
                $top = array_slice($top, 0, 50);
                ?>
                <?php if (!$top): ?>
                    <tr><td colspan="7" class="px-3 py-6 text-center text-secondary">Sin oportunidades con valor económico. Asigna productos a los prospectos para empezar a ver forecast.</td></tr>
                <?php endif; ?>
                <?php foreach ($top as $p): ?>
                    <tr class="hover:bg-neutral/30">
                        <td class="px-3 py-2">
                            <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id']])); ?>"
                               hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id']])); ?>"
                               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                               class="font-semibold text-tertiary hover:underline">
                                <?php echo s((string)$p['name']); ?>
                            </a>
                            <?php if (!empty($p['company_name'])): ?><span class="text-secondary text-[10px]"> · <?php echo s((string)$p['company_name']); ?></span><?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-secondary"><?php echo s((string)($p['sector_name'] ?? '—')); ?></td>
                        <td class="px-3 py-2"><span class="font-mono text-[10px]"><?php echo s((string)$p['section']); ?></span></td>
                        <td class="px-3 py-2 text-[11px] text-secondary"><?php echo s((string)($p['next_action_date'] ?? '—')); ?></td>
                        <td class="px-3 py-2 text-right font-bold"><?php echo number_format($p['_amount'], 0); ?> €</td>
                        <td class="px-3 py-2 text-right"><?php echo (int)$p['_prob']; ?>%</td>
                        <td class="px-3 py-2 text-right font-bold text-primary"><?php echo number_format($p['_weighted'], 0); ?> €</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
<?php echo gpc_render_timeline_drawer(); ?>
<?php echo gpc_enter_to_next_script(); ?>
