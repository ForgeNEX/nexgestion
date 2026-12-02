<?php

declare(strict_types=1);

use App\Reports\ReportCatalog;
use App\Reports\ReportDefinition;
use App\Reports\ReportExportService;
use App\Reports\ReportResult;

$reportGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
$reportCatalog = ReportCatalog::core();
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
    $reportCatalog->registerModuleMounts($gestor_modulos->obtenerMontajes('reports.catalog', $reportGroupId));
}

$reportId = strtolower(trim((string) ($_GET['report'] ?? '')));
$reportDefinition = null;

$reportHasPermission = static function (ReportDefinition $definition) use ($gestor_modulos, $reportGroupId): bool {
    if (!isset($gestor_modulos) || !method_exists($gestor_modulos, 'tienePermiso')) {
        return false;
    }
    return $gestor_modulos->tienePermiso($definition->module(), $definition->permission(), $reportGroupId);
};
$normalizeReportDate = static function (mixed $value, string $fallback): string {
    $raw = trim((string) $value);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $raw ? $raw : $fallback;
};
$today = date('Y-m-d');
$defaultFrom = date('Y-m-01');
$reportFrom = $normalizeReportDate($_GET['from'] ?? '', $defaultFrom);
$reportTo = $normalizeReportDate($_GET['to'] ?? '', $today);
if ($reportFrom > $reportTo) {
    [$reportFrom, $reportTo] = [$reportTo, $reportFrom];
}
$reportNavigation = [];
$reportAvailableCount = 0;
$visibleReportDefinitions = [];
foreach ($reportCatalog->navigation() as $reportSection) {
    $visibleGroups = [];
    foreach ((array) ($reportSection['groups'] ?? []) as $reportGroup) {
        $visibleReports = array_values(array_filter(
            (array) ($reportGroup['reports'] ?? []),
            static fn (mixed $definition): bool => $definition instanceof ReportDefinition && $reportHasPermission($definition)
        ));
        $reportAvailableCount += count($visibleReports);
        foreach ($visibleReports as $visibleReport) {
            $visibleReportDefinitions[$visibleReport->id()] = $visibleReport;
        }
        $reportGroup['reports'] = $visibleReports;
        $visibleGroups[] = $reportGroup;
    }
    $reportSection['groups'] = $visibleGroups;
    $reportNavigation[] = $reportSection;
}

$reportFamilies = [];
foreach ($visibleReportDefinitions as $visibleReport) {
    $familyId = $visibleReport->family();
    $reportFamilies[$familyId] ??= [
        'id' => $familyId,
        'label' => $visibleReport->familyLabel(),
        'order' => $visibleReport->familyOrder(),
        'reports' => [],
    ];
    $reportFamilies[$familyId]['reports'][] = $visibleReport;
}
foreach ($reportFamilies as &$reportFamily) {
    usort($reportFamily['reports'], static fn (ReportDefinition $a, ReportDefinition $b): int => strcmp($a->title(), $b->title()));
}
unset($reportFamily);
usort($reportFamilies, static fn (array $a, array $b): int => $a['order'] <=> $b['order'] ?: strcmp($a['label'], $b['label']));

$requestedFamilyId = strtolower(trim((string) ($_GET['family'] ?? '')));
$requestedFamily = null;
foreach ($reportFamilies as $reportFamily) {
    if ($reportFamily['id'] === $requestedFamilyId) {
        $requestedFamily = $reportFamily;
        break;
    }
}

// La entrada principal abre una lectura útil directamente; el directorio
// completo queda disponible desde el botón lateral para no bloquear el flujo.
if ($reportId === '' && $visibleReportDefinitions !== []) {
    $reportId = $requestedFamily !== null
        ? $requestedFamily['reports'][0]->id()
        : array_key_first($visibleReportDefinitions);
}
$reportDefinition = $reportId !== '' ? $reportCatalog->find($reportId) : null;
$reportFormat = strtolower(trim((string) ($_GET['format'] ?? '')));
$reportCanExport = $reportDefinition instanceof ReportDefinition
    && $gestor_modulos->tienePermiso($reportDefinition->module(), $reportDefinition->exportPermission(), $reportGroupId);
if ($reportDefinition instanceof ReportDefinition && !$reportHasPermission($reportDefinition)) {
    http_response_code(403);
    echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/10 p-6 text-red-700"><strong>Informe no disponible.</strong><p class="mt-1 text-sm">Tu grupo no tiene permiso para consultar este informe.</p></div>';
    return;
}

$reportExecutionFilters = [
    'from' => $reportFrom,
    'to' => $reportTo,
    '_access_user_id' => (int) ($current_user_id ?? 0),
    '_access_group_id' => $reportGroupId,
];

$reportResult = null;
$reportError = '';
if ($reportDefinition instanceof ReportDefinition) {
    if ($reportFormat !== '') {
        if (!$reportDefinition->supports($reportFormat)) {
            $reportError = 'Este informe no admite el formato solicitado.';
        } elseif (!$gestor_modulos->tienePermiso($reportDefinition->module(), $reportDefinition->exportPermission(), $reportGroupId)) {
            $reportError = 'Tu grupo no tiene permiso para exportar este informe.';
        } else {
            try {
                $reportResult = $reportDefinition->execute($pdo, [
                    ...$reportExecutionFilters,
                ]);
                ReportExportService::emit(
                    $reportResult,
                    $reportFormat,
                    'informe-' . str_replace('.', '-', $reportDefinition->id()) . '-' . $reportFrom,
                    $reportDefinition->title()
                );
                return;
            } catch (Throwable $e) {
                $reportError = 'No se pudo generar la exportación: ' . $e->getMessage();
            }
        }
    }

    if ($reportFormat === '' || $reportError !== '') {
        try {
            $reportResult ??= $reportDefinition->execute($pdo, [
                ...$reportExecutionFilters,
            ]);
        } catch (Throwable $e) {
            $reportError = 'No se pudo cargar el informe: ' . $e->getMessage();
        }
    }
}
$reportPushUrl = static function (string $reportId, array $extra = []) use ($visibleReportDefinitions): string {
    $definition = $visibleReportDefinitions[$reportId] ?? null;
    $query = ['view' => 'informes', 'family' => $definition instanceof ReportDefinition ? $definition->family() : '', 'report' => $reportId] + $extra;
    $query = array_filter($query, static fn (mixed $value): bool => $value !== '');
    return 'admin.php?' . http_build_query($query);
};
$reportRouterUrl = static function (string $reportId, array $extra = []) use ($visibleReportDefinitions): string {
    $definition = $visibleReportDefinitions[$reportId] ?? null;
    $query = ['view' => 'informes', 'family' => $definition instanceof ReportDefinition ? $definition->family() : '', 'report' => $reportId] + $extra;
    $query = array_filter($query, static fn (mixed $value): bool => $value !== '');
    return 'router.php?' . http_build_query($query);
};
?>

<div class="space-y-5" data-crm-reports-root="1">
    <?php
    // CRMUI-055: el hero se renderizaba solo en el directorio; como un informe
    // se autoselecciona al entrar (línea ~86), la vista casi siempre se veía
    // sin CoreHero. Se usa la variante `hero` estándar, no `hero-canvas`: el
    // detalle del informe compone paneles blancos propios (`bg-surface`,
    // bordes, radios) igual que el directorio, no un lienzo continuo.
    $moduleHeroActionsHtml = '';
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'INFORMES';
    $moduleHeroDescription = 'Consulta métricas, tablas y resultados del CRM desde una sola vista.';
    include __DIR__ . '/partials/module_hero.php';
    ?>

    <?php if (!$reportDefinition instanceof ReportDefinition): ?>
        <section class="rounded-2xl border border-secondary/15 bg-surface p-4 md:p-5" data-report-directory="1">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="label-mono text-[10px] font-semibold uppercase tracking-[0.18em] text-tertiary">Directorio</p>
                    <h1 class="mt-1 text-2xl font-display font-bold tracking-tight text-primary">Encuentra un informe</h1>
                    <p class="mt-1 max-w-2xl text-sm text-secondary">Cada módulo mantiene sus métricas en su propia zona, con acceso al detalle y exportación desde el mismo lugar.</p>
                </div>
                <div class="flex items-center gap-3 rounded-xl border border-secondary/15 bg-neutral/40 px-4 py-3">
                    <span class="grid h-9 w-9 place-items-center rounded-lg bg-tertiary/10 text-tertiary"><i <?php echo core_icon_attrs('files', 'h-5 w-5'); ?>></i></span>
                    <div><p class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Disponibles</p><p class="text-lg font-bold tabular-nums text-primary"><?php echo $reportAvailableCount; ?> <span class="text-xs font-medium text-secondary">informes</span></p></div>
                </div>
            </div>
            <label class="relative mt-5 block max-w-2xl">
                <span class="sr-only">Buscar informe</span>
                <i <?php echo core_icon_attrs('search', 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-secondary'); ?>></i>
                <input type="search" data-reports-search placeholder="Buscar por nombre, área o módulo" class="h-11 pl-10 pr-4 <?php echo ui_field_classes('text'); ?>">
            </label>
        </section>

        <div class="grid gap-5 xl:grid-cols-[190px_minmax(0,1fr)]">
            <aside class="h-fit rounded-2xl border border-secondary/15 bg-surface p-3 xl:sticky xl:top-24" aria-label="Índice del directorio">
                <div class="flex items-center justify-between px-2 pb-2">
                    <p class="label-mono text-[10px] font-semibold uppercase tracking-[0.16em] text-secondary">Áreas</p>
                    <i <?php echo core_icon_attrs('list-tree', 'h-4 w-4 text-tertiary'); ?>></i>
                </div>
                <nav class="space-y-1">
                    <?php foreach ($reportNavigation as $sectionIndex => $section): ?>
                        <?php $directorySectionId = 'reports-area-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower((string) ($section['id'] ?? $section['label'] ?? $sectionIndex))); ?>
                        <a href="#<?php echo s($directorySectionId); ?>" class="flex items-center justify-between rounded-lg px-2 py-2 text-xs font-semibold text-secondary transition hover:bg-tertiary/10 hover:text-tertiary">
                            <span><?php echo s((string) $section['label']); ?></span><span class="tabular-nums text-[10px] text-secondary"><?php echo array_sum(array_map(static fn (array $group): int => count((array) ($group['reports'] ?? [])), (array) ($section['groups'] ?? []))); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <div class="mt-4 border-t border-secondary/10 px-2 pt-3 text-[11px] leading-5 text-secondary">Usa la búsqueda para saltar directamente al informe que necesitas.</div>
            </aside>

            <main class="min-w-0" data-reports-directory-list>
                <div class="mb-4 flex items-end justify-between gap-3">
                    <div><p class="label-mono text-[10px] font-semibold uppercase tracking-[0.16em] text-secondary">Catálogo</p><h2 class="mt-1 text-xl font-display font-bold text-primary">Todos los informes</h2></div>
                    <span data-reports-search-count class="label-mono text-[10px] text-secondary"><?php echo $reportAvailableCount; ?> resultados</span>
                </div>
                <div class="space-y-7">
                    <?php foreach ($reportNavigation as $sectionIndex => $section): ?>
                        <?php $directorySectionId = 'reports-area-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower((string) ($section['id'] ?? $section['label'] ?? $sectionIndex))); ?>
                        <section id="<?php echo s($directorySectionId); ?>" data-report-directory-section>
                            <div class="mb-3 flex items-center gap-3 border-b border-secondary/15 pb-2"><span class="label-mono text-[10px] font-bold text-tertiary"><?php echo str_pad((string) ($sectionIndex + 1), 2, '0', STR_PAD_LEFT); ?></span><h3 class="text-lg font-display font-bold text-primary"><?php echo s((string) $section['label']); ?></h3><span class="h-px flex-1 bg-secondary/10"></span></div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <?php foreach ($section['groups'] as $group): ?>
                                    <?php $groupReports = (array) ($group['reports'] ?? []); $groupSearchText = strtolower((string) ($group['label'] ?? '') . ' ' . (string) ($section['label'] ?? '')); ?>
                                    <article class="rounded-xl border border-secondary/15 bg-neutral/25 p-3" data-report-directory-group data-report-search-text="<?php echo s($groupSearchText); ?>">
                                        <div class="flex items-center justify-between gap-3 px-1"><h4 class="text-xs font-bold uppercase tracking-[0.08em] text-primary"><?php echo s((string) $group['label']); ?></h4><span class="label-mono text-[9px] text-secondary"><?php echo count($groupReports); ?> <?php echo count($groupReports) === 1 ? 'informe' : 'informes'; ?></span></div>
                                        <?php if ($groupReports === []): ?>
                                            <p class="mt-3 rounded-lg border border-dashed border-secondary/20 bg-white/60 px-3 py-3 text-xs text-secondary">Zona preparada para nuevas métricas.</p>
                                        <?php else: ?>
                                            <div class="mt-2 space-y-2">
                                                <?php foreach ($groupReports as $navigationReport): ?>
                                                    <?php $reportSearchText = strtolower($navigationReport->title() . ' ' . $navigationReport->summary() . ' ' . $group['label'] . ' ' . $section['label']); ?>
                                                    <a href="<?php echo s($reportPushUrl($navigationReport->id())); ?>" hx-get="<?php echo s($reportRouterUrl($navigationReport->id())); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($reportPushUrl($navigationReport->id())); ?>" data-report-directory-item data-report-search-text="<?php echo s($reportSearchText); ?>" class="group flex gap-3 rounded-lg border border-secondary/10 bg-white p-3 transition hover:-translate-y-px hover:border-tertiary/35 hover:shadow-[0_8px_18px_-14px_rgba(23,32,51,0.45)] focus:outline-hidden focus:ring-2 focus:ring-tertiary/25">
                                                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-tertiary/10 text-tertiary transition group-hover:bg-tertiary group-hover:text-white"><i <?php echo core_icon_attrs($navigationReport->icon(), 'h-4 w-4'); ?>></i></span>
                                                        <span class="min-w-0 flex-1"><span class="flex items-start justify-between gap-2"><strong class="text-sm font-semibold text-primary"><?php echo s($navigationReport->title()); ?></strong><i <?php echo core_icon_attrs('arrow-up-right', 'mt-0.5 h-3.5 w-3.5 shrink-0 text-secondary transition group-hover:text-tertiary'); ?>></i></span><span class="mt-1 block text-xs leading-5 text-secondary"><?php echo s($navigationReport->summary()); ?></span><span class="mt-2 block label-mono text-[9px] uppercase tracking-[0.08em] text-tertiary"><?php echo s(implode(' · ', array_map('strtoupper', $navigationReport->formats()))); ?></span></span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
                <p data-reports-search-empty hidden class="rounded-xl border border-dashed border-secondary/20 bg-surface px-5 py-10 text-center text-sm text-secondary">No hay informes que coincidan con esa búsqueda.</p>
        </main>
        </div>
    <?php else: ?>
        <template data-report-directory-template>
            <div class="space-y-5" data-report-slideover-directory>
                <nav aria-label="breadcrumb" data-slot="breadcrumb">
                    <ol data-slot="breadcrumb-list" class="flex flex-wrap items-center gap-1.5 text-xs text-secondary">
                        <li data-slot="breadcrumb-item" class="inline-flex items-center gap-1"><span data-slot="breadcrumb-page" aria-current="page" class="font-medium text-primary">Informes disponibles</span></li>
                    </ol>
                </nav>
                <div><h4 class="text-lg font-display font-bold tracking-tight text-primary">Cambiar de informe</h4><p class="mt-1 text-sm leading-5 text-secondary">Busca por área, módulo o nombre.</p></div>
                <label class="relative block"><span class="sr-only">Buscar en el directorio</span><i <?php echo core_icon_attrs('search', 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-secondary'); ?>></i><input type="search" data-reports-slideover-search placeholder="Buscar informe" class="h-10 pl-10 pr-3 <?php echo ui_field_classes('text'); ?>"></label>
                <div data-reports-slideover-results class="space-y-4">
                <?php foreach ($reportNavigation as $section): ?>
                    <section data-report-slideover-section>
                        <div class="mb-2 flex items-center gap-2"><span class="h-5 w-1 rounded-full bg-tertiary"></span><p class="label-mono text-[9px] font-bold uppercase tracking-[0.14em] text-tertiary"><?php echo s((string) $section['label']); ?></p><span class="h-px flex-1 bg-secondary/10"></span></div>
                        <div data-report-slideover-group class="space-y-1">
                            <?php foreach ($section['groups'] as $group): ?>
                                <?php foreach ($group['reports'] as $navigationReport): ?>
                                    <?php $isActive = $reportDefinition instanceof ReportDefinition && $reportDefinition->id() === $navigationReport->id(); $reportSlideSearch = strtolower($navigationReport->title() . ' ' . $navigationReport->summary() . ' ' . $group['label'] . ' ' . $section['label']); ?>
                                    <a data-report-directory-link data-report-slideover-item data-report-slideover-search-text="<?php echo s($reportSlideSearch); ?>" href="<?php echo s($reportPushUrl($navigationReport->id())); ?>" hx-get="<?php echo s($reportRouterUrl($navigationReport->id())); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($reportPushUrl($navigationReport->id())); ?>" class="<?php echo ui_selectable_classes('row'); ?> group flex items-center gap-2 rounded-lg border px-2.5 py-2.5 text-[11px] transition" <?php echo ui_selected_attribute($isActive, 'current'); ?>><span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-white text-tertiary"><i <?php echo core_icon_attrs($navigationReport->icon(), 'h-3.5 w-3.5'); ?>></i></span><span class="min-w-0 flex-1"><span class="block truncate"><?php echo s($navigationReport->title()); ?></span><span class="mt-0.5 block truncate text-[10px] text-secondary"><?php echo s((string) $group['label']); ?></span></span><i <?php echo core_icon_attrs($isActive ? 'check' : 'arrow-up-right', 'h-3.5 w-3.5 shrink-0 text-secondary group-hover:text-tertiary'); ?>></i></a>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
                </div>
                <p data-reports-slideover-empty hidden class="rounded-xl border border-dashed border-secondary/20 bg-neutral/35 px-4 py-8 text-center text-sm text-secondary">No hay informes que coincidan con la búsqueda.</p>
            </div>
        </template>

        <?php
        $reportTotal = 0.0;
        $reportChart = null;
        $reportColumns = [];
        $reportRows = [];
        $reportChartHasData = false;
        $reportTotalDecimals = 1;
        $activeFamily = null;
        if ($reportResult instanceof ReportResult) {
            $reportTotal = (float) ($reportResult->totals()['total'] ?? 0);
            $reportTotalDecimals = abs($reportTotal - round($reportTotal)) < 0.00001 ? 0 : 1;
            $reportChart = $reportResult->charts()[0] ?? null;
            $reportColumns = $reportResult->columns();
            $reportRows = $reportResult->rows();
            $reportChartHasData = is_array($reportChart) && ($reportChart['labels'] ?? []) !== [];
        }
        foreach ($reportFamilies as $reportFamily) {
            if ($reportFamily['id'] === $reportDefinition->family()) {
                $activeFamily = $reportFamily;
                break;
            }
        }
        $activeFamily ??= [
            'id' => $reportDefinition->family(),
            'label' => $reportDefinition->familyLabel(),
            'reports' => [$reportDefinition],
        ];
        $familyIcons = [
            'comercial' => 'trending-up',
            'actividad' => 'list-checks',
            'gestion_economica' => 'wallet-cards',
            'operaciones' => 'workflow',
            'personas' => 'users-round',
            'resumen' => 'layout-dashboard',
        ];
        ?>
        <main class="min-w-0">
            <section data-core-pines-tabs="1" data-core-pines-tabs-variant="line" class="core-pines-tabs core-pines-tabs--attached rounded-t-2xl border border-b-0 border-secondary/15 bg-surface px-3 pt-3 md:px-4">
                <div class="core-pines-tabs__list overflow-x-auto" role="tablist" aria-label="Áreas de informes">
                    <?php foreach ($reportFamilies as $reportFamily): ?>
                        <?php $familyReport = $reportFamily['reports'][0] ?? null; if (!$familyReport instanceof ReportDefinition) continue; $isActiveFamily = $reportDefinition->family() === $reportFamily['id']; ?>
                        <a href="<?php echo s($reportPushUrl($familyReport->id())); ?>" hx-get="<?php echo s($reportRouterUrl($familyReport->id())); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($reportPushUrl($familyReport->id())); ?>" role="tab" aria-selected="<?php echo $isActiveFamily ? 'true' : 'false'; ?>" aria-controls="reports-panel" tabindex="<?php echo $isActiveFamily ? '0' : '-1'; ?>" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>"><i <?php echo core_icon_attrs($familyIcons[$reportFamily['id']] ?? 'folders', 'h-4 w-4'); ?>></i><span><?php echo s($reportFamily['label']); ?></span><span class="label-mono text-[9px] text-secondary"><?php echo count($reportFamily['reports']); ?></span></a>
                    <?php endforeach; ?>
                </div>
            </section>

            <section id="reports-panel" role="tabpanel" tabindex="0" data-core-pines-tabs-panel="1" aria-label="Detalle del informe" class="core-pines-tabs-panel--attached min-w-0 rounded-b-2xl border border-t-0 border-secondary/15 bg-surface p-4 md:p-5">
                    <nav class="mb-4 flex min-w-0 items-center gap-2 overflow-x-auto border-b border-secondary/10" aria-label="Informes de <?php echo s($activeFamily['label']); ?>">
                        <span class="label-mono shrink-0 text-[9px] font-semibold uppercase tracking-[0.14em] text-secondary">Informes</span>
                        <?php foreach ((array) ($activeFamily['reports'] ?? []) as $familyReport): ?>
                            <?php $isActiveReport = $reportDefinition->id() === $familyReport->id(); ?>
                            <a href="<?php echo s($reportPushUrl($familyReport->id())); ?>" hx-get="<?php echo s($reportRouterUrl($familyReport->id())); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($reportPushUrl($familyReport->id())); ?>" <?php echo ui_selected_attribute($isActiveReport, 'current'); ?> class="<?php echo ui_selectable_classes('tab'); ?> inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 pt-1.5 pb-2 text-[11px] transition"><i <?php echo core_icon_attrs($familyReport->icon(), 'h-3.5 w-3.5'); ?>></i><?php echo s($familyReport->title()); ?></a>
                        <?php endforeach; ?>
                    </nav>
                    <div class="flex flex-col gap-4 border-b border-secondary/10 pb-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0"><div class="flex items-center gap-2 text-xs text-secondary"><i <?php echo core_icon_attrs($reportDefinition->icon(), 'h-4 w-4 text-tertiary'); ?>></i><span><?php echo s($reportDefinition->section()); ?></span><span aria-hidden="true">/</span><span><?php echo s($reportDefinition->group()); ?></span></div><h1 class="mt-2 text-2xl font-display font-bold tracking-tight text-primary md:text-3xl"><?php echo s($reportDefinition->title()); ?></h1><p class="mt-1 max-w-2xl text-sm leading-5 text-secondary"><?php echo s($reportDefinition->summary()); ?></p></div>
                        <div class="flex shrink-0 flex-wrap gap-2"><button type="button" data-reports-open-directory class="<?php echo ui_button_classes('secondary', 'sm'); ?>"><i <?php echo core_icon_attrs('list-tree', 'h-4 w-4'); ?>></i>Todos</button><?php if ($reportCanExport): ?><?php foreach ($reportDefinition->formats() as $format): ?><?php $exportUrl = $reportRouterUrl($reportDefinition->id(), ['from' => $reportFrom, 'to' => $reportTo, 'format' => $format]); ?><a href="<?php echo s($exportUrl); ?>" data-report-export="<?php echo s($format); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"><i <?php echo core_icon_attrs($format === 'pdf' ? 'file-down' : 'download', 'h-4 w-4'); ?>></i><?php echo s(strtoupper($format)); ?></a><?php endforeach; ?><?php endif; ?></div>
                    </div>

                    <form class="mt-4 grid gap-3 rounded-xl border border-secondary/10 bg-neutral/35 p-3 md:grid-cols-[auto_auto_1fr_auto] md:items-end" method="get" action="admin.php" hx-get="router.php?view=informes" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-report-filter-form>
                        <input type="hidden" name="view" value="informes"><input type="hidden" name="report" value="<?php echo s($reportDefinition->id()); ?>">
                        <div class="flex flex-wrap gap-1.5 md:col-span-4" aria-label="Periodos rápidos"><button type="button" data-report-range="month" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Este mes</button><button type="button" data-report-range="previous-month" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Mes anterior</button><button type="button" data-report-range="quarter" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Este trimestre</button><button type="button" data-report-range="year" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Este año</button></div>
                        <label class="text-[11px] font-semibold text-primary">Desde<input type="date" name="from" value="<?php echo s($reportFrom); ?>" class="mt-1 block h-9 <?php echo ui_field_classes('text', 'sm'); ?>"></label>
                        <label class="text-[11px] font-semibold text-primary">Hasta<input type="date" name="to" value="<?php echo s($reportTo); ?>" class="mt-1 block h-9 <?php echo ui_field_classes('text', 'sm'); ?>"></label>
                        <span class="hidden md:block"></span><button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>"><i <?php echo core_icon_attrs('refresh-cw', 'h-4 w-4'); ?>></i>Actualizar</button>
                    </form>

                    <?php if ($reportError !== ''): ?><div class="mt-4 rounded-xl border border-red-500/20 bg-red-500/10 px-4 py-3 text-sm text-red-700"><?php echo s($reportError); ?></div><?php endif; ?>

                    <?php if ($reportResult instanceof ReportResult): ?>
                        <div class="mt-4 grid gap-3 sm:grid-cols-3"><div class="rounded-xl border border-secondary/10 bg-neutral/35 p-3"><p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Total</p><p class="mt-1 text-2xl font-bold tabular-nums text-primary"><?php echo number_format($reportTotal, $reportTotalDecimals, ',', '.'); ?></p><p class="mt-1 text-[11px] text-secondary"><?php echo s($reportFrom); ?> → <?php echo s($reportTo); ?></p></div><div class="rounded-xl border border-secondary/10 bg-neutral/35 p-3"><p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Resultados</p><p class="mt-1 text-2xl font-bold tabular-nums text-primary"><?php echo count($reportRows); ?></p><p class="mt-1 text-[11px] text-secondary">Registros encontrados</p></div><div class="rounded-xl border border-secondary/10 bg-neutral/35 p-3"><p class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Estado</p><p class="mt-1 text-sm font-bold text-primary">Actualizado</p><p class="mt-1 text-[11px] text-secondary"><?php echo s(date('d/m/Y H:i')); ?></p></div></div>

                        <?php if ($reportChartHasData): ?>
                            <?php $chartType = strtolower((string) ($reportChart['type'] ?? 'donut')); $chartType = $chartType === 'doughnut' ? 'donut' : $chartType; $chartConfig = ['type' => $chartType, 'height' => min(280, (int) ($reportChart['height'] ?? 280)), 'series' => array_values($reportChart['values'] ?? []), 'labels' => array_values($reportChart['labels'] ?? []), 'legend' => ['position' => 'bottom']]; if ($chartType === 'donut') $chartConfig['plotOptions'] = ['pie' => ['donut' => ['size' => '68%']]]; ?>
                            <div class="mt-4 rounded-xl border border-secondary/10 bg-white p-3"><div class="mb-2 flex items-center justify-between"><p class="text-sm font-semibold text-primary">Vista gráfica</p><span class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary">Distribución</span></div><div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($chartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"></div></div>
                        <?php endif; ?>

                        <div class="mt-4 rounded-xl border border-secondary/10 bg-white p-3" data-report-table data-report-page-size="10">
                            <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"><div><p class="text-sm font-semibold text-primary">Resultados</p><span data-report-table-count class="label-mono text-[9px] uppercase tracking-[0.14em] text-secondary"><?php echo count($reportRows); ?> filas</span></div><div class="flex flex-wrap items-end gap-2"><label class="text-[10px] font-semibold text-secondary">Filas por página<select data-report-table-page-size class="mt-1 h-8 <?php echo ui_field_classes('select', 'sm', 'auto'); ?>"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></label><label class="relative block sm:w-56"><span class="sr-only">Filtrar resultados</span><i <?php echo core_icon_attrs('search', 'pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-secondary'); ?>></i><input type="search" data-report-table-search placeholder="Buscar en este informe" class="h-8 pl-8 pr-2.5 <?php echo ui_field_classes('text', 'sm'); ?>"></label></div></div>
                            <div class="overflow-x-auto"><table class="min-w-full text-left text-xs"><thead><tr class="border-b border-secondary/10 text-[10px] uppercase tracking-[0.12em] text-secondary"><?php foreach ($reportColumns as $column): ?><th class="whitespace-nowrap px-3 py-2.5 font-semibold"><?php echo s((string) ($column['label'] ?? $column['key'] ?? '')); ?></th><?php endforeach; ?></tr></thead><tbody data-report-table-body><?php foreach ($reportRows as $row): ?><tr data-report-row class="border-b border-secondary/10 last:border-0 transition-colors hover:bg-neutral/35"><?php foreach ($reportColumns as $columnIndex => $column): ?><?php $columnKey = (string) ($column['key'] ?? ''); $columnType = strtolower((string) ($column['type'] ?? 'text')); $cellValue = $row[$columnKey] ?? ''; $detailUrl = ''; if ($columnIndex === 0 && !empty($row['detail_url'])) $detailUrl = (string) $row['detail_url']; elseif ($columnIndex === 0 && $columnKey === 'status_name' && !empty($row['status_slug'])) $detailUrl = 'router.php?view=prospectos&modo=lista&f_status=' . urlencode((string) $row['status_slug']); ?><td class="whitespace-nowrap px-3 py-2.5 <?php echo $columnIndex === 0 ? 'font-semibold text-primary' : 'text-secondary'; ?>"><?php if ($detailUrl !== ''): ?><a class="text-tertiary hover:underline" href="<?php echo s($detailUrl); ?>" hx-get="<?php echo s($detailUrl); ?>" hx-target="#main-content"><?php echo s((string) $cellValue); ?></a><?php elseif (in_array($columnType, ['number', 'integer'], true)): ?><?php echo number_format((float) $cellValue, 0, ',', '.'); ?><?php elseif (in_array($columnType, ['decimal', 'percent', 'hours'], true)): ?><?php echo number_format((float) $cellValue, 1, ',', '.'); ?><?php echo $columnType === 'percent' ? '%' : ''; ?><?php else: ?><?php echo s((string) $cellValue); ?><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?><?php if ($reportRows === []): ?><tr data-report-no-data><td colspan="<?php echo max(1, count($reportColumns)); ?>" class="px-3 py-10 text-center text-secondary">No hay datos para el periodo seleccionado.</td></tr><?php endif; ?></tbody></table></div><p data-report-table-empty hidden class="px-3 py-8 text-center text-xs text-secondary">No hay resultados que coincidan con el filtro.</p>
                            <div data-report-table-pagination class="mt-3 flex items-center justify-between gap-3 border-t border-secondary/10 pt-3"><span data-report-table-page-label class="label-mono text-[9px] uppercase tracking-[0.12em] text-secondary">Página 1 de 1</span><div class="flex items-center gap-1"><button type="button" data-report-table-page-prev class="<?php echo ui_button_classes('secondary', 'sm'); ?>"><i <?php echo core_icon_attrs('chevron-left', 'h-3.5 w-3.5'); ?>></i>Anterior</button><button type="button" data-report-table-page-next class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Siguiente<i <?php echo core_icon_attrs('chevron-right', 'h-3.5 w-3.5'); ?>></i></button></div></div>
                        </div>
                    <?php endif; ?>
                </section>
        </main>
    <?php endif; ?>
</div>

<script data-fragment-script="reports-directory-and-echarts-v2">
(() => {
    const filterReports = (input) => {
        const directory = input?.closest('[data-crm-reports-root]')?.querySelector('[data-reports-directory-list]');
        if (!directory) return;
        const query = (input.value || '').trim().toLocaleLowerCase();
        const groups = Array.from(directory.querySelectorAll('[data-report-directory-group]'));
        let visible = 0;
        groups.forEach((group) => {
            const groupText = group.dataset.reportSearchText || '';
            const items = Array.from(group.querySelectorAll('[data-report-directory-item]'));
            let groupVisible = false;
            items.forEach((item) => {
                const match = query === '' || groupText.includes(query) || (item.dataset.reportSearchText || '').includes(query);
                item.hidden = !match;
                if (match) {
                    groupVisible = true;
                    visible += 1;
                }
            });
            group.hidden = query !== '' && !groupVisible;
        });
        directory.querySelectorAll('[data-report-directory-section]').forEach((section) => {
            section.hidden = query !== '' && !Array.from(section.querySelectorAll('[data-report-directory-group]')).some((group) => !group.hidden);
        });
        const count = directory.querySelector('[data-reports-search-count]');
        if (count) count.textContent = visible + (visible === 1 ? ' resultado' : ' resultados');
        const empty = directory.querySelector('[data-reports-search-empty]');
        if (empty) empty.hidden = visible !== 0;
    };

    const filterSlideoverReports = (input) => {
        const directory = input?.closest('[data-report-slideover-directory]');
        if (!directory) return;
        const query = (input.value || '').trim().toLocaleLowerCase();
        let visible = 0;
        directory.querySelectorAll('[data-report-slideover-group]').forEach((group) => {
            let groupVisible = false;
            group.querySelectorAll('[data-report-slideover-item]').forEach((item) => {
                const match = query === '' || (item.dataset.reportSlideoverSearchText || '').includes(query);
                item.hidden = !match;
                if (match) {
                    groupVisible = true;
                    visible += 1;
                }
            });
            group.hidden = !groupVisible;
        });
        directory.querySelectorAll('[data-report-slideover-section]').forEach((section) => {
            section.hidden = !Array.from(section.querySelectorAll('[data-report-slideover-group]')).some((group) => !group.hidden);
        });
        const empty = directory.querySelector('[data-reports-slideover-empty]');
        if (empty) empty.hidden = visible !== 0;
    };

    const localDateValue = (date) => {
        const pad = (value) => String(value).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    };

    const applyReportRange = (range) => {
        const form = document.querySelector('[data-report-filter-form]');
        if (!form) return;
        const from = form.querySelector('[name="from"]');
        const to = form.querySelector('[name="to"]');
        if (!(from instanceof HTMLInputElement) || !(to instanceof HTMLInputElement)) return;
        const today = new Date();
        let start = new Date(today.getFullYear(), today.getMonth(), 1);
        let end = today;
        if (range === 'previous-month') {
            start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            end = new Date(today.getFullYear(), today.getMonth(), 0);
        } else if (range === 'quarter') {
            start = new Date(today.getFullYear(), Math.floor(today.getMonth() / 3) * 3, 1);
        } else if (range === 'year') {
            start = new Date(today.getFullYear(), 0, 1);
        }
        from.value = localDateValue(start);
        to.value = localDateValue(end);
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else form.submit();
    };

    const renderReportTable = (table) => {
        if (!table) return;
        const rows = Array.from(table.querySelectorAll('[data-report-row]'));
        const input = table.querySelector('[data-report-table-search]');
        const query = (input?.value || '').trim().toLocaleLowerCase();
        const pageSizeInput = table.querySelector('[data-report-table-page-size]');
        const pageSize = Math.max(1, Number.parseInt(pageSizeInput?.value || table.dataset.reportPageSize || '10', 10) || 10);
        const matched = rows.filter((row) => query === '' || (row.textContent || '').toLocaleLowerCase().includes(query));
        const totalPages = Math.max(1, Math.ceil(matched.length / pageSize));
        const currentPage = Math.min(totalPages, Math.max(1, Number.parseInt(table.dataset.reportPage || '1', 10) || 1));
        const firstIndex = (currentPage - 1) * pageSize;
        const visibleRows = new Set(matched.slice(firstIndex, firstIndex + pageSize));
        rows.forEach((row) => { row.hidden = !visibleRows.has(row); });

        const noData = table.querySelector('[data-report-no-data]');
        if (noData) noData.hidden = rows.length !== 0;
        const empty = table.querySelector('[data-report-table-empty]');
        if (empty) empty.hidden = rows.length === 0 || matched.length !== 0;
        const count = table.querySelector('[data-report-table-count]');
        if (count) count.textContent = matched.length + (matched.length === 1 ? ' fila' : ' filas');
        const pagination = table.querySelector('[data-report-table-pagination]');
        if (pagination) pagination.hidden = rows.length <= pageSize && matched.length <= pageSize;
        const pageLabel = table.querySelector('[data-report-table-page-label]');
        if (pageLabel) pageLabel.textContent = `Página ${currentPage} de ${totalPages}`;
        const previous = table.querySelector('[data-report-table-page-prev]');
        const next = table.querySelector('[data-report-table-page-next]');
        if (previous) previous.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= totalPages;
        table.dataset.reportPage = String(currentPage);
    };

    const mountReportTables = (scope) => {
        const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
        root.querySelectorAll('[data-report-table]').forEach((table) => {
            if (!(table instanceof HTMLElement)) return;
            table.dataset.reportTableBound = '1';
            renderReportTable(table);
        });
    };

    if (!window.__crmReportsDirectoryBound) {
        window.__crmReportsDirectoryBound = true;
        document.addEventListener('input', (event) => {
            if (!(event.target instanceof HTMLInputElement)) return;
            if (event.target.matches('[data-reports-search]')) filterReports(event.target);
            if (event.target.matches('[data-reports-slideover-search]')) filterSlideoverReports(event.target);
            if (event.target.matches('[data-report-table-search]')) {
                const table = event.target.closest('[data-report-table]');
                if (table) {
                    table.dataset.reportPage = '1';
                    renderReportTable(table);
                }
            }
        });
        document.addEventListener('change', (event) => {
            if (!(event.target instanceof HTMLSelectElement) || !event.target.matches('[data-report-table-page-size]')) return;
            const table = event.target.closest('[data-report-table]');
            if (!table) return;
            table.dataset.reportPage = '1';
            renderReportTable(table);
        });
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const previous = target?.closest('[data-report-table-page-prev]');
            const next = target?.closest('[data-report-table-page-next]');
            if (!previous && !next) return;
            const table = (previous || next)?.closest('[data-report-table]');
            if (!table) return;
            event.preventDefault();
            const currentPage = Number.parseInt(table.dataset.reportPage || '1', 10) || 1;
            table.dataset.reportPage = String(Math.max(1, currentPage + (next ? 1 : -1)));
            renderReportTable(table);
        });
        document.addEventListener('keydown', (event) => {
            if ((event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) || (event.altKey && event.key.toLowerCase() === 'i')) {
                const input = document.querySelector('[data-reports-search], [data-report-table-search]');
                if (input) {
                    event.preventDefault();
                    input.focus();
                }
            }
        });
    }

    if (!window.__crmReportsSlideoverBound) {
        window.__crmReportsSlideoverBound = true;
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const rangeButton = target?.closest('[data-report-range]');
            if (rangeButton) {
                event.preventDefault();
                applyReportRange(rangeButton.dataset.reportRange || 'month');
                return;
            }
            const opener = target?.closest('[data-reports-open-directory]');
            if (opener) {
                const template = document.querySelector('[data-report-directory-template]');
                if (template && window.CorePines && typeof window.CorePines.openSlideover === 'function') {
                    event.preventDefault();
                    window.CorePines.openSlideover({ title: 'Directorio de informes', html: template.innerHTML, width: 'md' });
                    window.requestAnimationFrame(() => {
                        const body = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
                        if (body && window.htmx && typeof window.htmx.process === 'function') window.htmx.process(body);
                    });
                }
                return;
            }
            if (target?.closest('[data-report-directory-link]') && window.CorePines && typeof window.CorePines.closeSlideover === 'function') {
                window.CorePines.closeSlideover();
            }
        });
    }

    const root = document.getElementById('main-content');
    mountReportTables(document);
    if (root && window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
        window.CRMECharts.autoMount(root);
    }
})();
</script>
