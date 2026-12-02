<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/work_reports/views/list.php
/** @var PDO $pdo */
require_once __DIR__ . '/../lib/template_fields.php';

$reportSearch = trim((string) ($_GET['q'] ?? ''));
$reportStatus = trim((string) ($_GET['status'] ?? ''));
$reportSort = trim((string) ($_GET['sort'] ?? 'created_desc'));
$reportPage = max(1, (int) ($_GET['page'] ?? 1));
$reportPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($reportPerPage, [10, 25, 50], true)) {
    $reportPerPage = 10;
}
$reportSortSql = [
    'created_desc' => 'r.created_at DESC, r.id DESC',
    'created_asc' => 'r.created_at ASC, r.id ASC',
    'client_asc' => 'c.name ASC, r.created_at DESC',
    'status_asc' => 'r.status ASC, r.created_at DESC',
];
if (!array_key_exists($reportSort, $reportSortSql)) {
    $reportSort = 'created_desc';
}
$reportStatusOptions = [
    '' => 'Todos los estados',
    'pending' => 'Pendiente',
    'submitted' => 'Enviado',
    'approved' => 'Aprobado',
];
if (!array_key_exists($reportStatus, $reportStatusOptions)) {
    $reportStatus = '';
}
$reportWhere = [];
$reportParams = [];
if ($reportSearch !== '') {
    $reportWhere[] = '(c.name LIKE :search OR u.name LIKE :search OR t.name LIKE :search)';
    $reportParams[':search'] = '%' . $reportSearch . '%';
}
if ($reportStatus !== '') {
    $reportWhere[] = 'r.status = :status';
    $reportParams[':status'] = $reportStatus;
}
$reportWhereSql = $reportWhere === [] ? '' : ' WHERE ' . implode(' AND ', $reportWhere);
$reportFromSql = ' FROM work_reports r
    LEFT JOIN clients c ON c.id = r.client_id
    LEFT JOIN users u ON u.id = r.user_id
    LEFT JOIN work_report_templates t ON t.id = r.template_id';

$countStmt = $pdo->prepare('SELECT COUNT(*)' . $reportFromSql . $reportWhereSql);
$countStmt->execute($reportParams);
$reportTotal = (int) $countStmt->fetchColumn();
$reportPages = max(1, (int) ceil($reportTotal / $reportPerPage));
$reportPage = min($reportPage, $reportPages);
$reportOffset = ($reportPage - 1) * $reportPerPage;
$reportStmt = $pdo->prepare(
    'SELECT r.*, c.name AS client_name, u.name AS user_name, t.name AS template_name'
    . $reportFromSql
    . $reportWhereSql
    . ' ORDER BY ' . $reportSortSql[$reportSort]
    . ' LIMIT :limit OFFSET :offset'
);
foreach ($reportParams as $name => $value) {
    $reportStmt->bindValue($name, $value, PDO::PARAM_STR);
}
$reportStmt->bindValue(':limit', $reportPerPage, PDO::PARAM_INT);
$reportStmt->bindValue(':offset', $reportOffset, PDO::PARAM_INT);
$reportStmt->execute();
$reports = $reportStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$reportColumns = ['date_client' => true, 'template' => true, 'worker' => true, 'schedule' => true, 'status' => true, 'actions' => true];
$reportListParams = static function (array $override = []) use ($reportSearch, $reportStatus, $reportSort, $reportPerPage): array {
    return array_filter(array_merge([
        'view' => 'work_reports_list',
        'q' => $reportSearch,
        'status' => $reportStatus,
        'sort' => $reportSort,
        'per_page' => $reportPerPage,
    ], $override), static fn ($value): bool => $value !== '');
};
?>

<div class="max-w-6xl mx-auto p-4 md:p-8 space-y-8 animate-fade-in" x-data="{
    showDetail: false,
    selectedReport: { fields: [], destinations: [] },
    detailMapApi: null,
    
    openReport(r) {
        this.selectedReport = { ...r, fields: [], destinations: [] };
        try {
            const parsedFields = JSON.parse(r.data_json || '[]');
            const fieldMap = {};
            const normalizedFields = Array.isArray(parsedFields) ? parsedFields : [];
            normalizedFields.forEach((field) => {
                if (field && field.key) {
                    fieldMap[field.key] = field;
                }
            });
            this.selectedReport.fields = normalizedFields.filter((field) => !field.depends_on || !!fieldMap[field.depends_on]?.value);
        } catch(e) { this.selectedReport.fields = []; }
        try {
            const parsedDestinations = JSON.parse(r.destinations_json || '[]');
            this.selectedReport.destinations = Array.isArray(parsedDestinations) ? parsedDestinations : [];
        } catch(e) { this.selectedReport.destinations = []; }
        this.showDetail = true;
        this.$nextTick(() => this.renderDetailMap());
    },

    closeDetail() {
        this.showDetail = false;
        this.selectedReport = { fields: [], destinations: [] };
        if (this.detailMapApi && typeof this.detailMapApi.destroy === 'function') {
            this.detailMapApi.destroy();
        }
        this.detailMapApi = null;
    },

    renderDetailMap() {
        if (!this.selectedReport || !Array.isArray(this.selectedReport.destinations)) return;
        if (!window.CoreGeoMap || !window.L) {
            if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
                window.CRMAssetLoader.load('geo').then(() => this.renderDetailMap()).catch(() => {});
            }
            return;
        }
        const node = this.$refs.detailMap;
        if (!(node instanceof HTMLElement)) return;
        if (this.detailMapApi && typeof this.detailMapApi.destroy === 'function') {
            this.detailMapApi.destroy();
        }
        this.detailMapApi = window.CoreGeoMap.create(node, { zoom: 6 });
        this.detailMapApi.setPoints(this.selectedReport.destinations);
        this.detailMapApi.fitToPoints(this.selectedReport.destinations);
    },

    navLink(destination, provider) {
        if (!window.CoreGeoMap || !destination) return '#';
        return window.CoreGeoMap.buildNavLink(provider || 'google', destination, null);
    }
}">
    <?php $workReportsHeroExtraHtml = ''; ?>
    <?php $workReportsHeroActive = 'history'; $workReportsHeroTitle = 'Historial de partes'; $workReportsHeroDescription = 'Consulta y audita los trabajos realizados.'; include __DIR__ . '/partials/module_hero.php'; ?>

    <section data-core-list="work-reports-history" data-core-list-contract="v1" data-core-list-preferences="crm_work_reports_history_columns_v1" class="space-y-3">
        <?php ob_start(); ?>
            <button type="button" data-core-list-toggle="filters" aria-expanded="false" class="crm-mobile-fill h-10 rounded-md border border-secondary/20 bg-neutral px-4 label-mono text-[10px] text-primary">Filtros</button>
            <select form="work-reports-list-controls" name="sort" data-core-select data-core-select-engine="native" data-core-select-search="false" class="crm-mobile-fill h-10 rounded-md border border-secondary/20 bg-neutral px-3 label-mono text-[10px] text-primary" onchange="this.form.requestSubmit()">
                <option value="created_desc" <?= $reportSort === 'created_desc' ? 'selected' : '' ?>>Orden: recientes</option>
                <option value="created_asc" <?= $reportSort === 'created_asc' ? 'selected' : '' ?>>Orden: antiguos</option>
                <option value="client_asc" <?= $reportSort === 'client_asc' ? 'selected' : '' ?>>Orden: cliente</option>
                <option value="status_asc" <?= $reportSort === 'status_asc' ? 'selected' : '' ?>>Orden: estado</option>
            </select>
            <button type="button" data-core-list-toggle="columns" aria-expanded="false" class="crm-mobile-fill h-10 rounded-md border border-secondary/20 bg-neutral px-4 label-mono text-[10px] text-primary">Columnas</button>
        <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
        <?php ob_start(); ?><button hx-get="router.php?view=work_reports_create" hx-target="#main-content" hx-push-url="admin.php?view=work_reports_create" class="inline-flex h-10 items-center justify-center gap-2 rounded-md bg-tertiary px-4 font-bold label-mono text-[10px] uppercase text-on_primary shadow-xs transition-all hover:opacity-90"><i data-core-icon="plus" class="w-4 h-4"></i> Crear parte</button><?php $tableToolbarTrailingHtml = trim((string) ob_get_clean()); ?>
        <?php $tableToolbarId = 'work-reports-history-toolbar'; $tableToolbarAttributes = ['data-core-list-toolbar' => 'work-reports-history']; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

        <?php ob_start(); ?>
            <form id="work-reports-list-controls" hx-get="router.php?view=work_reports_list" hx-target="#main-content" hx-push-url="true" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <input type="search" name="q" value="<?= s($reportSearch) ?>" placeholder="Buscar cliente, operario o plantilla" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-sm text-primary outline-hidden focus:border-tertiary/50" hx-trigger="keyup changed delay:350ms" hx-get="router.php?view=work_reports_list" hx-target="#main-content" hx-include="#work-reports-list-controls">
                <select name="status" data-core-select data-core-select-search="false" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-sm text-primary" onchange="this.form.requestSubmit()">
                    <?php foreach ($reportStatusOptions as $statusKey => $statusLabel): ?><option value="<?= s($statusKey) ?>" <?= $reportStatus === $statusKey ? 'selected' : '' ?>><?= s($statusLabel) ?></option><?php endforeach; ?>
                </select>
                <button type="button" hx-get="router.php?view=work_reports_list" hx-target="#main-content" hx-push-url="admin.php?view=work_reports_list" class="h-10 rounded-md border border-secondary/20 bg-neutral px-4 label-mono text-[10px] text-secondary hover:text-primary">Limpiar filtros</button>
            </form>
        <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
        <?php $tableFiltersId = 'work-reports-history-filters'; $tableFiltersAttributes = ['data-core-list-panel' => 'filters', 'data-core-list-panel-preferences' => 'crm_work_reports_history_filters_v1']; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

        <?php ob_start(); ?>
            <div class="flex flex-wrap gap-3">
                <?php foreach (['date_client' => 'Fecha y cliente', 'template' => 'Formulario', 'worker' => 'Operario', 'schedule' => 'Horario', 'status' => 'Estado', 'actions' => 'Acciones'] as $columnId => $columnLabel): ?><label class="inline-flex items-center gap-1 label-mono text-[9px] text-primary"><input type="checkbox" data-core-list-column-toggle="<?= s($columnId) ?>" <?= !empty($reportColumns[$columnId]) ? 'checked' : '' ?>> <?= s($columnLabel) ?></label><?php endforeach; ?>
            </div>
        <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
        <?php $tableColumnsId = 'work-reports-history-columns'; $tableColumnsAttributes = ['data-core-list-panel' => 'columns']; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

        <div class="overflow-hidden rounded-lg border border-secondary/10 bg-surface shadow-xs">
            <div class="overflow-x-auto"><table class="w-full min-w-[920px] border-collapse text-left"><thead><tr class="border-b border-secondary/10 bg-neutral/50"><th data-core-list-column="date_client" class="px-4 py-3 label-mono text-secondary">Fecha y cliente</th><th data-core-list-column="template" class="px-4 py-3 label-mono text-secondary">Formulario</th><th data-core-list-column="worker" class="px-4 py-3 label-mono text-secondary">Operario</th><th data-core-list-column="schedule" class="px-4 py-3 label-mono text-secondary">Horario</th><th data-core-list-column="status" class="px-4 py-3 label-mono text-secondary">Estado</th><th data-core-list-column="actions" class="px-4 py-3 text-right label-mono text-secondary">Acciones</th></tr></thead>
                <tbody class="divide-y divide-secondary/10 text-sm text-primary">
                <?php if ($reports === []): ?><tr data-core-list-empty="work-reports-history"><td colspan="6" class="px-4 py-10 text-center text-sm text-secondary">No hay partes que coincidan con los filtros.</td></tr><?php endif; ?>
                <?php foreach ($reports as $r): ?>
                    <?php $reportData = s((string) json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); $reportStatusLabel = $reportStatusOptions[(string) ($r['status'] ?? 'pending')] ?? ucfirst((string) ($r['status'] ?? 'pending')); ?>
                    <tr class="group transition-colors hover:bg-neutral/30">
                        <td data-core-list-column="date_client" class="px-4 py-3"><p class="font-semibold text-primary"><?= s((string) (($r['client_name'] ?? '') ?: 'Sin cliente')) ?></p><p class="mt-1 label-mono text-[10px] text-secondary"><?= s(date('d/m/Y H:i', strtotime((string) $r['created_at']))) ?></p></td>
                        <td data-core-list-column="template" class="px-4 py-3 text-secondary"><?= s((string) (($r['template_name'] ?? '') ?: 'Formulario')) ?></td>
                        <td data-core-list-column="worker" class="px-4 py-3"><div class="flex items-center gap-2"><span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-secondary/10 text-[10px] font-bold text-secondary"><?= s(strtoupper(substr((string) ($r['user_name'] ?? '?'), 0, 1))) ?></span><span class="text-sm text-primary"><?= s((string) (($r['user_name'] ?? '') ?: 'Sin asignar')) ?></span></div></td>
                        <td data-core-list-column="schedule" class="px-4 py-3 label-mono text-[10px] text-secondary">IN: <?= !empty($r['arrival_time']) ? s(date('H:i', strtotime((string) $r['arrival_time']))) : '--:--' ?><br>OUT: <?= !empty($r['departure_time']) ? s(date('H:i', strtotime((string) $r['departure_time']))) : '--:--' ?></td>
                        <td data-core-list-column="status" class="px-4 py-3"><span class="inline-flex rounded-md border border-secondary/15 bg-neutral px-2.5 py-1 label-mono text-[10px] uppercase text-primary"><?= s($reportStatusLabel) ?></span></td>
                        <td data-core-list-column="actions" class="px-4 py-3 text-right"><div data-core-list-actions class="flex justify-end gap-2 opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100"><button type="button" @click.stop='openReport(<?= $reportData ?>)' data-core-pines-tooltip="1" data-tooltip-content="Ver detalle" class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-secondary/20 bg-neutral text-secondary hover:border-tertiary/40 hover:text-tertiary"><i data-core-icon="file-text" class="h-4 w-4"></i></button></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
        </div>

        <?php ob_start(); ?><select form="work-reports-list-controls" name="per_page" data-core-select data-core-select-engine="native" data-core-select-search="false" class="h-9 rounded-md border border-secondary/20 bg-neutral px-2 text-sm" onchange="this.form.requestSubmit()"><?php foreach ([10, 25, 50] as $perPageOption): ?><option value="<?= $perPageOption ?>" <?= $reportPerPage === $perPageOption ? 'selected' : '' ?>><?= $perPageOption ?></option><?php endforeach; ?></select><?php $tableFooterPerPageControl = trim((string) ob_get_clean()); ?>
        <?php ob_start(); ?>
            <?php $previousPage = max(1, $reportPage - 1); $nextPage = min($reportPages, $reportPage + 1); ?>
            <button type="button" <?= $reportPage <= 1 ? 'disabled' : '' ?> hx-get="router.php?<?= s(http_build_query($reportListParams(['page' => $previousPage]))) ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] <?= $reportPage <= 1 ? 'text-secondary/40' : 'text-primary hover:text-tertiary' ?>">Anterior</button>
            <span class="label-mono text-[10px] text-secondary">Página <?= $reportPage ?> de <?= $reportPages ?></span>
            <button type="button" <?= $reportPage >= $reportPages ? 'disabled' : '' ?> hx-get="router.php?<?= s(http_build_query($reportListParams(['page' => $nextPage]))) ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] <?= $reportPage >= $reportPages ? 'text-secondary/40' : 'text-primary hover:text-tertiary' ?>">Siguiente</button>
        <?php $tableFooterNav = trim((string) ob_get_clean()); ?>
        <?php $tableFooterSummary = 'Mostrando ' . ($reportTotal === 0 ? 0 : ($reportOffset + 1)) . '–' . min($reportOffset + $reportPerPage, $reportTotal) . ' de ' . $reportTotal . ' partes'; $tableFooterPerPageLabel = 'Por página'; $tableFooterId = 'work-reports-history-footer'; $tableFooterAttributes = ['data-core-list-footer-scope' => 'work-reports-history']; $tableFooterSummaryAttributes = ['aria-live' => 'polite']; include __DIR__ . '/../../../views/partials/core_table_footer.php'; ?>
    </section>

    <!-- Modal Detalle -->
    <template x-if="showDetail && selectedReport">
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6">
            <div class="absolute inset-0 bg-primary/60 backdrop-blur-xs" @click="closeDetail()"></div>
            <div class="relative w-full max-w-4xl h-[90vh] bg-surface border border-secondary/20 rounded-xl shadow-2xl flex flex-col overflow-hidden animate-slide-up">
                
                <div class="p-6 bg-neutral border-b border-secondary/10 flex justify-between items-start">
                    <div>
                        <h2 class="font-display font-bold text-2xl text-primary uppercase" x-text="selectedReport.client_name"></h2>
                        <p class="label-mono text-[10px] text-secondary mt-1" x-text="selectedReport.template_name + ' • ID: #' + selectedReport.id"></p>
                    </div>
                    <button @click="closeDetail()" class="inline-flex items-center justify-center w-8 h-8 rounded-md border border-secondary/20 text-secondary hover:text-primary hover:bg-neutral/40 transition-colors" title="Cerrar"><i data-core-icon="x" class="w-4 h-4"></i></button>
                </div>

                <div class="flex-1 overflow-y-auto p-8 space-y-8">
                    <!-- Tiempos -->
                    <div class="grid grid-cols-3 gap-4 border-b border-secondary/10 pb-6">
                        <div class="text-center p-4 bg-neutral/30 rounded-lg">
                            <span class="block label-mono text-[9px] text-secondary uppercase mb-1">Entrada</span>
                            <span class="text-lg font-bold font-mono text-primary" x-text="selectedReport.arrival_time ? selectedReport.arrival_time.split(' ')[1].substring(0,5) : '--:--'"></span>
                        </div>
                        <div class="text-center p-4 bg-neutral/30 rounded-lg">
                            <span class="block label-mono text-[9px] text-secondary uppercase mb-1">Salida</span>
                            <span class="text-lg font-bold font-mono text-primary" x-text="selectedReport.departure_time ? selectedReport.departure_time.split(' ')[1].substring(0,5) : '--:--'"></span>
                        </div>
                        <div class="text-center p-4 bg-neutral/30 rounded-lg">
                            <span class="block label-mono text-[9px] text-secondary uppercase mb-1">Descanso</span>
                            <span class="text-lg font-bold font-mono text-primary" x-text="selectedReport.break_minutes + ' min'"></span>
                        </div>
                    </div>

                    <div x-show="selectedReport.destinations && selectedReport.destinations.length > 0" class="space-y-4 border-b border-secondary/10 pb-6">
                        <h3 class="text-xs font-bold text-primary uppercase tracking-widest border-l-4 border-tertiary pl-3">Plan de ruta</h3>
                        <div x-ref="detailMap" class="w-full h-64 rounded-lg border border-secondary/15 overflow-hidden bg-neutral/20"></div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <template x-for="destination in selectedReport.destinations" :key="destination.id">
                                <div class="rounded-lg border border-secondary/15 p-3 bg-neutral/15">
                                    <div class="text-sm font-bold text-primary" x-text="destination.title"></div>
                                    <div class="text-xs text-secondary" x-text="destination.address || (destination.lat + ', ' + destination.lng)"></div>
                                    <div class="text-[11px] text-secondary mt-1">
                                        <span x-text="'Prioridad: ' + destination.priority"></span>
                                        <span class="mx-1">·</span>
                                        <span x-text="'Estado: ' + destination.status"></span>
                                    </div>
                                    <div class="mt-2 flex gap-2">
                                        <a class="wr-btn wr-btn-ghost wr-btn-sm" target="_blank" :href="navLink(destination, 'google')">Google</a>
                                        <a class="wr-btn wr-btn-ghost wr-btn-sm" target="_blank" :href="navLink(destination, 'apple')">Apple</a>
                                        <a class="wr-btn wr-btn-ghost wr-btn-sm" target="_blank" :href="navLink(destination, 'osm')">OSM</a>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Datos Dinámicos -->
                    <div class="space-y-6">
                        <template x-for="f in selectedReport.fields">
                            <div class="space-y-3">
                                <h3 class="text-xs font-bold text-primary uppercase tracking-widest border-l-4 border-tertiary pl-3" x-text="f.label"></h3>
                                
                                <!-- Texto -->
                                <template x-if="f.type === 'text'">
                                    <p class="text-sm text-secondary bg-neutral/20 p-4 rounded border border-secondary/5 leading-relaxed" x-text="f.value || 'Sin observaciones'"></p>
                                </template>

                                <!-- Check -->
                                <template x-if="f.type === 'check'">
                                    <div class="flex items-center gap-2">
                                        <span x-show="f.value"><i data-core-icon="square-check" class="w-4 h-4 text-green-500"></i></span><span x-show="!f.value"><i data-core-icon="square" class="w-4 h-4 text-secondary/30"></i></span>
                                        <span class="text-sm font-bold uppercase" :class="f.value ? 'text-primary' : 'text-secondary/50'" x-text="f.value ? 'VERIFICADO' : 'PENDIENTE'"></span>
                                    </div>
                                </template>

                                <template x-if="f.type === 'signature' && f.value">
                                    <div class="space-y-3">
                                        <p x-show="f.signer_name" class="text-xs font-bold uppercase text-secondary" x-text="f.signer_name"></p>
                                        <div class="rounded-lg border border-secondary/15 bg-white p-3 inline-block">
                                            <img :src="f.value" alt="Firma" class="max-w-full h-28 object-contain">
                                        </div>
                                    </div>
                                </template>

                                <!-- Fotos / Docs -->
                                <template x-if="(f.type === 'photo' || f.type === 'doc') && f.files && f.files.length > 0">
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                                        <template x-for="file in f.files">
                                            <div class="aspect-square bg-neutral rounded border border-secondary/10 overflow-hidden shadow-xs hover:scale-105 transition-transform">
                                                <template x-if="f.type === 'photo'">
                                                    <a :href="file.url" target="_blank">
                                                        <img :src="file.url" class="w-full h-full object-cover">
                                                    </a>
                                                </template>
                                                <template x-if="f.type === 'doc'">
                                                    <a :href="file.url" target="_blank" class="w-full h-full flex flex-col items-center justify-center p-4 text-center">
                                                        <i data-core-icon="file-text" class="w-7 h-7 text-red-500 mb-2"></i>
                                                        <span class="text-[10px] font-mono truncate w-full" x-text="file.name"></span>
                                                    </a>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="p-6 bg-neutral border-t border-secondary/10 flex justify-between items-center">
                    <div class="flex items-center gap-2">
                         <div class="w-8 h-8 rounded-full bg-primary text-on_primary flex items-center justify-center font-bold text-xs" x-text="selectedReport.user_name.substring(0,1)"></div>
                         <div class="text-xs">
                             <span class="block font-bold text-primary uppercase" x-text="selectedReport.user_name"></span>
                             <span class="text-secondary opacity-60">Operario asignado</span>
                         </div>
                    </div>
                    <button class="inline-flex items-center justify-center gap-2 bg-tertiary text-on_primary px-6 py-2 rounded-md font-bold label-mono text-xs uppercase tracking-widest shadow-lg hover:opacity-90 hover:-translate-y-0.5 transition-all">
                        <i data-core-icon="printer" class="w-4 h-4 mr-2"></i> Imprimir Reporte
                    </button>
                </div>

            </div>
        </div>
    </template>
</div>
