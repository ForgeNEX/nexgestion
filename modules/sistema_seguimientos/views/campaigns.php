<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$campaignGroupId = $current_group_id ?? null;
$canCreateCampaign = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.crear', $campaignGroupId);
$canEditCampaign = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.editar', $campaignGroupId);
$canDeleteCampaign = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.eliminar', $campaignGroupId);
$canManageCampaigns = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_campaigns.gestionar', $campaignGroupId);
$campaignStatusTone = static fn (string $status): string => match ($status) {
    'active' => 'success',
    'paused' => 'warning',
    'completed' => 'info',
    default => 'neutral',
};
$mode = (string)($_GET['mode'] ?? 'list');
$campaignId = (int)($_GET['id'] ?? 0);

$campaigns = [];
$segments = [];
$templates = [];
try {
    $campaigns = $pdo->query("SELECT c.id, c.name, c.status, c.created_at, s.name AS segment_name,
                                     (SELECT COUNT(*) FROM mod_gpc_campaign_steps cs WHERE cs.campaign_id = c.id) AS step_count,
                                     (SELECT COUNT(*) FROM mod_gpc_campaign_runs cr WHERE cr.campaign_id = c.id) AS runs_count
                              FROM mod_gpc_campaigns c
                              LEFT JOIN mod_gpc_segments s ON s.id = c.segment_id
                              ORDER BY c.id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $segments  = $pdo->query("SELECT id, name FROM mod_gpc_segments ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $templates = $pdo->query("SELECT id, kind, name, lang FROM mod_gpc_templates ORDER BY kind, name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$current = null; $steps = [];
if ($mode === 'edit' && $campaignId > 0) {
    try {
        $sc = $pdo->prepare("SELECT * FROM mod_gpc_campaigns WHERE id = ? LIMIT 1");
        $sc->execute([$campaignId]);
        $current = $sc->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($current) {
            $st = $pdo->prepare("SELECT cs.id, cs.step_order, cs.delay_days, cs.template_id, cs.condition_json,
                                        t.name AS template_name, t.kind AS template_kind
                                 FROM mod_gpc_campaign_steps cs
                                 LEFT JOIN mod_gpc_templates t ON t.id = cs.template_id
                                 WHERE cs.campaign_id = ?
                                 ORDER BY cs.step_order ASC");
            $st->execute([$campaignId]);
            $steps = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {}
}
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_campaigns', 'Campañas multi-paso', 'Cadenas automáticas con plantillas, condiciones y cadencia configurable.', $flash); ?>

    <?php if ($mode === 'edit' && $current):
        // ── KPIs del embudo ──
        $totalRuns = 0; $completedRuns = 0; $byStep = [];
        try {
            $totalRuns     = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_campaign_runs WHERE campaign_id = " . (int)$current['id'])->fetchColumn();
            $completedRuns = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_campaign_runs WHERE campaign_id = " . (int)$current['id'] . " AND status = 'completed'")->fetchColumn();
            foreach ($steps as $st) {
                $threshold = (int)$st['step_order'];
                $stCnt = $pdo->prepare("SELECT COUNT(*) FROM mod_gpc_campaign_runs WHERE campaign_id = ? AND current_step >= ?");
                $stCnt->execute([(int)$current['id'], $threshold]);
                $byStep[] = (int)$stCnt->fetchColumn();
            }
        } catch (Throwable $e) {}
        $advancePct = $totalRuns > 0 ? (int)round($completedRuns * 100 / $totalRuns) : 0;

        $funnelCats = []; $funnelData = [];
        foreach ($steps as $i => $st) {
            $funnelCats[] = 'Paso ' . (int)$st['step_order'] . ' · ' . ($st['template_name'] ?? '');
            $funnelData[] = (int)($byStep[$i] ?? 0);
        }
        $funnelChart = json_encode([
            'chart'   => ['type' => 'bar', 'height' => max(180, 40 * count($steps) + 60), 'toolbar' => ['show' => false]],
            'series'  => [['name' => 'Runs que llegaron', 'data' => $funnelData]],
            'xaxis'   => ['categories' => $funnelCats],
            'plotOptions' => ['bar' => ['borderRadius' => 6, 'horizontal' => true, 'barHeight' => '60%', 'distributed' => true]],
            'dataLabels' => ['enabled' => true],
            'colors'  => ['ramp'],
            'legend'  => ['show' => false],
            'tooltip' => ['theme' => 'light'],
        ], JSON_UNESCAPED_UNICODE);
    ?>
        <section class="bg-surface rounded-lg border border-secondary/15 p-4 grid grid-cols-1 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-2">
                <?php
                $coreKpiCard = ['id' => 'gpc-campaign-runs', 'label' => 'Prospectos enrolados', 'value' => (string) $totalRuns, 'tone' => 'neutral', 'density' => 'compact', 'surface' => true];
                include __DIR__ . '/../../../views/partials/core_kpi_card.php';
                $coreKpiCard = ['id' => 'gpc-campaign-completed', 'label' => 'Runs completados', 'value' => (string) $completedRuns, 'tone' => 'success', 'density' => 'compact', 'surface' => true];
                include __DIR__ . '/../../../views/partials/core_kpi_card.php';
                $coreKpiCard = ['id' => 'gpc-campaign-advance', 'label' => 'Tasa de avance', 'value' => $advancePct . '%', 'tone' => 'info', 'density' => 'compact', 'surface' => true];
                include __DIR__ . '/../../../views/partials/core_kpi_card.php';
                $coreKpiCard = ['id' => 'gpc-campaign-steps', 'label' => 'Pasos en la cadena', 'value' => (string) count($steps), 'tone' => 'special', 'density' => 'compact', 'surface' => true];
                include __DIR__ . '/../../../views/partials/core_kpi_card.php';
                ?>
            </div>
            <div class="lg:col-span-9">
                <p class="text-[10px] label-mono text-secondary uppercase tracking-widest mb-1">Embudo por paso</p>
                <?php if ($steps): ?>
                    <div data-crm-chart="echarts" data-chart-config='<?php echo s($funnelChart); ?>' class="bg-surface rounded-md border border-secondary/15"></div>
                <?php else: ?>
                    <div class="bg-surface rounded-md border border-secondary/15 p-6 text-center text-[12px] text-secondary">
                        Añade pasos abajo para ver el embudo.
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/15 p-4 space-y-3">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-display font-bold text-primary text-base"><?php echo s((string)$current['name']); ?></h3>
                    <p class="text-[12px] text-secondary">Estado: <span data-ds-component="badge" data-ds-accent="<?php echo s($campaignStatusTone((string) $current['status'])); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($campaignStatusTone((string) $current['status']), 'soft', 'xs')); ?>"><?php echo s((string) $current['status']); ?></span> · ID #<?php echo (int)$current['id']; ?></p>
                </div>
                <a href="<?php echo s(gpc_url('gpc_campaigns')); ?>" hx-get="<?php echo s(gpc_url('gpc_campaigns')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= s(ui_button_classes('secondary', 'sm')) ?>">← Volver</a>
            </div>

            <div class="space-y-2 border-t border-secondary/10 pt-3" data-auto-animate="1">
                <p class="text-[10px] label-mono text-secondary uppercase">Pasos de la cadena</p>
                <?php foreach ($steps as $step): ?>
                    <article class="flex items-center gap-3 px-3 py-2 bg-neutral/30 rounded-md border border-secondary/15">
                        <span data-ds-component="badge" data-ds-accent="special" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('special', 'soft', 'sm', true)); ?> w-7 h-7 text-[11px] font-bold flex items-center justify-center"><?php echo (int)$step['step_order']; ?></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[13px] text-primary">
                                <strong><?php echo s((string)$step['template_name']); ?></strong>
                                <span class="text-[10px] text-secondary ml-1"><?php echo s((string)$step['template_kind']); ?></span>
                            </p>
                            <p class="text-[11px] text-secondary">Tras <strong><?php echo (int)$step['delay_days']; ?> días</strong> del paso anterior.</p>
                            <?php if (!empty($step['condition_json'])): ?>
                                <code data-ds-accent="neutral" class="text-[10px] bg-neutral/60 text-secondary px-1 rounded"><?php echo s((string)$step['condition_json']); ?></code>
                            <?php endif; ?>
                        </div>
                        <?php if ($canEditCampaign): ?>
                            <form class="inline" hx-post="<?php echo s(gpc_url('gpc_campaigns', ['action' => 'campaign_step_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar paso?">
                                <input type="hidden" name="id" value="<?php echo (int)$step['id']; ?>">
                                <input type="hidden" name="campaign_id" value="<?php echo (int)$current['id']; ?>">
                                <button type="submit" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>" aria-label="Eliminar paso <?php echo (int)$step['step_order']; ?>" title="Eliminar paso">×</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <?php if (!$steps): ?>
                    <p class="text-[11px] text-secondary italic">Sin pasos. Añade el primero abajo.</p>
                <?php endif; ?>

                <?php if ($canEditCampaign): ?>
                    <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2 pt-2"
                          hx-post="<?php echo s(gpc_url('gpc_campaigns', ['action' => 'campaign_step_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                        <input type="hidden" name="campaign_id" value="<?php echo (int)$current['id']; ?>">
                        <div class="md:col-span-1 min-w-0">
                            <label for="gpc-campaign-step-order" class="<?= s(ui_field_label_classes('sm')) ?>">Orden</label>
                            <input id="gpc-campaign-step-order" type="number" name="step_order" value="<?php echo count($steps) + 1; ?>" min="1" title="Orden"
                                   class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> w-full">
                        </div>
                        <div class="md:col-span-1 min-w-0">
                            <label for="gpc-campaign-delay-days" class="<?= s(ui_field_label_classes('sm')) ?>">Días</label>
                            <input id="gpc-campaign-delay-days" type="number" name="delay_days" value="<?php echo count($steps) === 0 ? 0 : 3; ?>" min="0" title="Días tras paso anterior"
                                   class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> w-full">
                        </div>
                        <div class="md:col-span-5 min-w-0">
                            <label for="gpc-campaign-template" class="<?= s(ui_field_label_classes('sm')) ?>">Plantilla</label>
                            <select id="gpc-campaign-template" name="template_id" required data-core-select
                                    class="<?= s(ui_field_classes('select', 'sm')) ?>">
                                <option value="">— Plantilla —</option>
                                <?php foreach ($templates as $t): ?>
                                    <option value="<?php echo (int)$t['id']; ?>">[<?php echo s((string)$t['kind']); ?>/<?php echo s((string)($t['lang'] ?? 'es')); ?>] <?php echo s((string)$t['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="md:col-span-4 min-w-0">
                            <label for="gpc-campaign-condition" class="<?= s(ui_field_label_classes('sm')) ?>">Condición opcional</label>
                            <input id="gpc-campaign-condition" type="text" name="condition_json" placeholder='JSON, p. ej. {"min_lead_score":"warm"}'
                                   class="<?= s(ui_field_classes('text', 'sm', 'block', 'mono')) ?>">
                        </div>
                        <div class="md:col-span-1 flex items-end">
                            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">+ paso</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div class="border-t border-secondary/10 pt-3 flex flex-wrap gap-2 items-center">
                <?php if ($canEditCampaign): ?>
                    <?php foreach (['draft','active','paused','completed'] as $st):
                        if ((string)$current['status'] === $st) continue; ?>
                        <form class="inline" hx-post="<?php echo s(gpc_url('gpc_campaigns', ['action' => 'campaign_status'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                            <input type="hidden" name="id" value="<?php echo (int)$current['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo s($st); ?>">
                            <button type="submit" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><?php echo s($st); ?></button>
                        </form>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($canManageCampaigns): ?>
                    <form class="ml-auto inline" hx-post="<?php echo s(gpc_url('gpc_campaigns', ['action' => 'campaign_dispatch'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                        <input type="hidden" name="campaign_id" value="<?php echo (int)$current['id']; ?>">
                        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">
                            <i data-lucide="play" class="w-3.5 h-3.5" aria-hidden="true"></i> Disparar ahora
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </section>

    <?php else: ?>
        <?php if ($canCreateCampaign): ?>
            <section class="bg-surface rounded-lg border border-secondary/15 p-4">
                <h3 class="font-display font-bold text-primary text-sm mb-2">Nueva campaña</h3>
                <form class="gpc-form grid grid-cols-1 md:grid-cols-12 gap-2 items-end"
                      hx-post="<?php echo s(gpc_url('gpc_campaigns', ['action' => 'campaign_save'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <div class="md:col-span-6 min-w-0">
                        <label for="gpc-campaign-name" class="<?= s(ui_field_label_classes('sm')) ?>">Nombre de la campaña</label>
                        <input id="gpc-campaign-name" type="text" name="name" required placeholder="Ej. Seguimiento de nuevas oportunidades"
                               class="<?= s(ui_field_classes('text', 'sm')) ?>">
                    </div>
                    <div class="md:col-span-5 min-w-0">
                        <label for="gpc-campaign-segment" class="<?= s(ui_field_label_classes('sm')) ?>">Segmento destino</label>
                        <select id="gpc-campaign-segment" name="segment_id" required data-core-select
                                class="<?= s(ui_field_classes('select', 'sm')) ?>">
                            <option value="">— Segmento destino —</option>
                            <?php foreach ($segments as $seg): ?>
                                <option value="<?php echo (int)$seg['id']; ?>"><?php echo s((string)$seg['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-1">
                        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>" aria-label="Crear campaña" title="Crear campaña">+</button>
                    </div>
                </form>
                <?php if (!$segments): ?>
                    <p class="text-[11px] text-secondary mt-2">Aún no hay segmentos disponibles.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden" data-auto-animate="1">
            <table class="w-full text-[12px]">
                <thead class="bg-neutral/60 text-[10px] label-mono text-secondary uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">Nombre</th>
                        <th class="text-left px-3 py-2">Segmento</th>
                        <th class="text-left px-3 py-2">Estado</th>
                        <th class="text-left px-3 py-2">Pasos</th>
                        <th class="text-left px-3 py-2">Runs</th>
                        <th class="text-right px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (!$campaigns): ?>
                        <tr><td colspan="6" class="px-3 py-6 text-center text-secondary">Sin campañas todavía.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($campaigns as $c):
                        $statusTone = $campaignStatusTone((string) $c['status']);
                    ?>
                        <tr class="hover:bg-neutral/30">
                            <td class="px-3 py-2 font-semibold text-primary"><?php echo s((string)$c['name']); ?></td>
                            <td class="px-3 py-2 text-secondary"><?php echo s((string)($c['segment_name'] ?? '—')); ?></td>
                            <td class="px-3 py-2"><span data-ds-component="badge" data-ds-accent="<?php echo s($statusTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($statusTone, 'soft', 'xs')); ?>"><?php echo s((string)$c['status']); ?></span></td>
                            <td class="px-3 py-2"><?php echo (int)$c['step_count']; ?></td>
                            <td class="px-3 py-2"><?php echo (int)$c['runs_count']; ?></td>
                            <td class="px-3 py-2 text-right">
                                <a href="<?php echo s(gpc_url('gpc_campaigns', ['mode' => 'edit', 'id' => $c['id']])); ?>"
                                   hx-get="<?php echo s(gpc_url('gpc_campaigns', ['mode' => 'edit', 'id' => $c['id']])); ?>"
                                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                   class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Ver campaña <?php echo s((string) $c['name']); ?>" title="Ver campaña">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                </a>
                                <?php if ($canDeleteCampaign): ?>
                                    <form class="inline" hx-post="<?php echo s(gpc_url('gpc_campaigns', ['action' => 'campaign_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar campaña?">
                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button type="submit" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>" aria-label="Eliminar campaña <?php echo s((string) $c['name']); ?>" title="Eliminar campaña">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section data-ds-accent="info" role="note" class="rounded-lg border border-[var(--ds-semantic-status-info-border,#B2CCFF)] bg-[var(--ds-semantic-status-info-surface,#EFF4FF)] p-3">
            <p class="text-[12px] text-[var(--ds-semantic-status-info,#175CD3)]">
                <strong>Cron disponible:</strong>
                <code class="bg-white px-1 py-0.5 rounded">router.php?view=gpc_campaigns&amp;action=campaign_dispatch&amp;cron=1</code>
                — recorre todas las campañas activas, evalúa segmentos y avanza los pasos pendientes según su delay.
            </p>
        </section>
    <?php endif; ?>
</div>
<?php echo gpc_enter_to_next_script(); ?>
