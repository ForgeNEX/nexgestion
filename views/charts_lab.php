<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$labsMonths = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun'];
$labsRevenue = [12, 18, 15, 22, 28, 31];
$labsCosts = [7, 9, 8, 11, 14, 16];
$labsMixLabels = ['Web', 'Referral', 'Ads', 'Partners'];
$labsMixValues = [42, 26, 18, 14];

$labsBarConfig = [
    'chart' => ['type' => 'bar', 'height' => 320],
    'series' => [
        ['name' => 'Ingresos', 'data' => $labsRevenue],
        ['name' => 'Costes', 'data' => $labsCosts],
    ],
    'xaxis' => ['categories' => $labsMonths],
];

$labsLineConfig = [
    'chart' => ['type' => 'line', 'height' => 320],
    'series' => [
        ['name' => 'Ingresos', 'data' => $labsRevenue],
        ['name' => 'Costes', 'data' => $labsCosts],
    ],
    'xaxis' => ['categories' => $labsMonths],
];

$labsDonutConfig = [
    'chart' => ['type' => 'donut', 'height' => 320],
    'series' => [$labsMixValues],
    'labels' => $labsMixLabels,
    'title' => 'Canales',
];
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <section class="rounded-[1.75rem] border border-tertiary/15 bg-surface/90 px-6 py-5 shadow-[0_20px_60px_-35px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="label-mono text-secondary mb-1">Laboratorio visual</p>
                <h1 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Charts Lab</h1>
                <p class="mt-2 text-secondary max-w-3xl">Laboratorio aislado de Apache ECharts con datasets homogéneos para validar estética, legibilidad y comportamiento antes de aplicarlo en widgets productivos.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-2 rounded-full px-3 py-2 label-mono text-[10px] uppercase tracking-[0.24em] <?php echo ui_badge_skin_classes('neutral'); ?>">
                    <span class="inline-flex h-2 w-2 rounded-full bg-tertiary"></span>
                    Apache ECharts
                </span>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <article class="rounded-[1.5rem] border border-secondary/10 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(15,23,42,0.28)]">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-secondary">Barras</p>
                    <h2 class="text-xl font-semibold text-primary">Apache ECharts</h2>
                </div>
                <span class="rounded-full px-3 py-1 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Estándar</span>
            </div>
            <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($labsBarConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </article>

        <article class="rounded-[1.5rem] border border-emerald-500/15 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(16,185,129,0.18)]">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-secondary">Barras</p>
                    <h2 class="text-xl font-semibold text-primary">Apache ECharts</h2>
                </div>
                <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>">Nuevo runtime</span>
            </div>
            <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($labsBarConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </article>

        <article class="rounded-[1.5rem] border border-secondary/10 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(15,23,42,0.28)]">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-secondary">Líneas</p>
                    <h2 class="text-xl font-semibold text-primary">Apache ECharts</h2>
                </div>
                <span class="rounded-full px-3 py-1 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Estándar</span>
            </div>
            <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($labsLineConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </article>

        <article class="rounded-[1.5rem] border border-emerald-500/15 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(16,185,129,0.18)]">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-secondary">Líneas</p>
                    <h2 class="text-xl font-semibold text-primary">Apache ECharts</h2>
                </div>
                <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>">Nuevo runtime</span>
            </div>
            <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($labsLineConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </article>

        <article class="rounded-[1.5rem] border border-secondary/10 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(15,23,42,0.28)]">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-secondary">Distribución</p>
                    <h2 class="text-xl font-semibold text-primary">Apache ECharts</h2>
                </div>
                <span class="rounded-full px-3 py-1 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Estándar</span>
            </div>
            <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($labsDonutConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </article>

        <article class="rounded-[1.5rem] border border-emerald-500/15 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(16,185,129,0.18)]">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-secondary">Distribución</p>
                    <h2 class="text-xl font-semibold text-primary">Apache ECharts</h2>
                </div>
                <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>">Nuevo runtime</span>
            </div>
            <div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($labsDonutConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div>
        </article>
    </section>

    <section class="rounded-[1.5rem] border border-secondary/10 bg-white/85 p-5 shadow-[0_18px_45px_-28px_rgba(15,23,42,0.28)]">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-sm text-secondary">
            <div class="rounded-2xl border border-secondary/10 bg-surface/80 p-4">
                <p class="label-mono text-secondary mb-2">Objetivo</p>
                <p>Evaluar estética, legibilidad, hover y sensación general antes de publicar widgets reales.</p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/80 p-4">
                <p class="label-mono text-secondary mb-2">Criterio</p>
                <p>Apache ECharts es el renderer único de las gráficas del core y los módulos.</p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/80 p-4">
                <p class="label-mono text-secondary mb-2">Licencia local</p>
                <p>Vendor local `assets/vendor/echarts/` con `LICENSE` y `NOTICE` incluidos para redistribución correcta.</p>
            </div>
        </div>
    </section>
</div>

<script data-fragment-script="charts-lab-mount">
(function () {
    if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
        window.CRMECharts.autoMount(document.getElementById('main-content') || document);
    }
})();
</script>
