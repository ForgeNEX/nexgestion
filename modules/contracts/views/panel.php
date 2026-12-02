<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/contracts/views/panel.php
require_once __DIR__ . '/../../../db.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = strtolower(trim((string) ($_GET['status_filter'] ?? 'all')));
if (!in_array($statusFilter, ['all', 'draft', 'sent', 'signed', 'cancelled'], true)) $statusFilter = 'all';
$dueFilter = strtolower(trim((string) ($_GET['due_filter'] ?? 'all')));
if (!in_array($dueFilter, ['all', 'expired', 'due_30', 'no_due_date'], true)) $dueFilter = 'all';
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, [10, 25, 50, 100], true)) $perPage = 25;
$page = max(1, (int) ($_GET['page'] ?? 1));

$contractsRoute = static function (array $overrides = []) use ($q, $statusFilter, $dueFilter, $perPage, $page): string {
    $params = [
        'view' => 'contracts_panel',
        'q' => $q,
        'status_filter' => $statusFilter,
        'due_filter' => $dueFilter,
        'per_page' => $perPage,
        'page' => $page,
    ];
    foreach ($overrides as $key => $value) {
        $params[(string) $key] = $value;
    }
    return 'router.php?' . http_build_query($params);
};

$contracts = [];
$contractsTotal = 0;
$contractsPages = 1;
$offset = 0;
$stats = ['total' => 0, 'signed' => 0, 'draft' => 0, 'expired' => 0, 'due_30' => 0];
$expiredContracts = [];
$dueSoonContracts = [];
$draftContracts = [];
$today = new DateTimeImmutable('today');
try {
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = "(c.title LIKE ? OR cl.name LIKE ?)";
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($statusFilter !== 'all') {
        $where[] = "c.status = ?";
        $params[] = $statusFilter;
    }
    if ($dueFilter === 'expired') {
        $where[] = "c.valid_until IS NOT NULL AND c.valid_until <> '' AND c.valid_until < CURDATE()";
    } elseif ($dueFilter === 'due_30') {
        $where[] = "c.valid_until IS NOT NULL AND c.valid_until <> '' AND c.valid_until >= CURDATE() AND c.valid_until <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
    } elseif ($dueFilter === 'no_due_date') {
        $where[] = "(c.valid_until IS NULL OR c.valid_until = '')";
    }
    $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $whereSql = str_replace(
            ["CURDATE()", "DATE_ADD(CURDATE(), INTERVAL 30 DAY)"],
            ["date('now','localtime')", "date('now','localtime','+30 day')"],
            $whereSql
        );
    }

    $summaryStmt = $pdo->prepare("
        SELECT c.id, c.title, c.status, c.valid_until, cl.name AS client_name
        FROM mod_contracts c
        LEFT JOIN clients cl ON c.client_id = cl.id
        $whereSql
        ORDER BY c.created_at DESC
    ");
    $summaryStmt->execute($params);
    $summaryRows = $summaryStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $contractsTotal = count($summaryRows);
    $stats['total'] = $contractsTotal;
    foreach ($summaryRows as $summary) {
        $status = strtolower((string) ($summary['status'] ?? ''));
        if ($status === 'signed') $stats['signed']++;
        if ($status === 'draft') {
            $stats['draft']++;
            if (count($draftContracts) < 8) $draftContracts[] = $summary;
        }
        $validUntilRaw = trim((string) ($summary['valid_until'] ?? ''));
        if ($validUntilRaw === '') continue;
        $validDate = DateTimeImmutable::createFromFormat('Y-m-d', substr($validUntilRaw, 0, 10));
        if (!$validDate instanceof DateTimeImmutable) continue;
        if ($validDate < $today) {
            $stats['expired']++;
            if (count($expiredContracts) < 8) $expiredContracts[] = $summary;
        } else {
            $days = (int) $today->diff($validDate)->format('%r%a');
            if ($days <= 30) {
                $stats['due_30']++;
                if (count($dueSoonContracts) < 8) $dueSoonContracts[] = $summary;
            }
        }
    }

    $contractsPages = max(1, (int) ceil($contractsTotal / $perPage));
    $page = min($page, $contractsPages);
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("
        SELECT c.*, cl.name as client_name,
               COALESCE(cm.media_count, 0) AS media_count
        FROM mod_contracts c
        LEFT JOIN clients cl ON c.client_id = cl.id
        LEFT JOIN (
            SELECT entity_id, COUNT(*) AS media_count
            FROM core_media
            WHERE entity_type = 'contract'
            GROUP BY entity_id
        ) cm ON cm.entity_id = c.id
        $whereSql
        ORDER BY c.created_at DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $contracts = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $actionError = 'Error al cargar los contratos.';
}
?>
<?php
    ob_start();
?>
    <button
        type="button"
        id="contracts-open-activity-slideover"
        class="inline-flex items-center justify-center gap-2 px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary hover:border-tertiary/30 transition-all"
    >Actividad rápida</button>
    <button
        hx-get="router.php?view=contracts_form&id=0"
        hx-target="#main-content"
        hx-push-url="admin.php?view=contracts_form&id=0"
        class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight shadow-md hover:shadow-lg transition-all"
    ><i data-core-icon="plus" class="w-4 h-4" aria-hidden="true"></i> Nuevo contrato</button>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Contratos';
    $moduleHeroDescription = 'Gestión operativa de Contratos.';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="Operación ejecutada correctamente.">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Total Documentos</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['total']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Borradores</p>
            <p class="text-3xl font-display font-bold text-amber-600"><?php echo $stats['draft']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Firmados</p>
            <p class="text-3xl font-display font-bold text-emerald-600"><?php echo $stats['signed']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Vencidos</p>
            <p class="text-3xl font-display font-bold text-red-600"><?php echo $stats['expired']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Por vencer (30d)</p>
            <p class="text-3xl font-display font-bold text-amber-600"><?php echo $stats['due_30']; ?></p>
        </article>
    </div>

    <?php ob_start(); ?>
        <form
            hx-get="<?php echo s($contractsRoute(['page' => 1])); ?>"
            hx-target="#main-content"
            hx-swap="innerHTML"
            hx-push-url="true"
            class="min-w-0 flex-1 basis-[18rem]"
        >
            <label for="contracts-search-input" class="sr-only">Buscar contratos</label>
            <input
                id="contracts-search-input"
                type="search"
                name="q"
                value="<?php echo s($q); ?>"
                autocomplete="off"
                placeholder="Buscar por título o cliente…"
                class="w-full bg-neutral px-3 h-10 rounded-md text-sm border border-secondary/20 focus:border-tertiary focus:ring-0 outline-hidden"
            >
        </form>
        <?php
            ob_start();
        ?>
            <form hx-get="<?php echo s($contractsRoute(['page' => 1])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="space-y-3">
                <div class="grid grid-cols-1 gap-3">
                    <label class="space-y-1">
                        <span class="label-mono text-[9px] text-secondary">Estado</span>
                        <select name="status_filter" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
                            <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>Todos</option>
                            <option value="draft" <?php echo $statusFilter === 'draft' ? 'selected' : ''; ?>>Borrador</option>
                            <option value="sent" <?php echo $statusFilter === 'sent' ? 'selected' : ''; ?>>Enviado</option>
                            <option value="signed" <?php echo $statusFilter === 'signed' ? 'selected' : ''; ?>>Firmado</option>
                            <option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>>Cancelado</option>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[9px] text-secondary">Vencimiento</span>
                        <select name="due_filter" data-core-select data-core-select-search="false" data-core-select-placeholder="Vencimiento" class="w-full bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
                            <option value="all" <?php echo $dueFilter === 'all' ? 'selected' : ''; ?>>Todos</option>
                            <option value="expired" <?php echo $dueFilter === 'expired' ? 'selected' : ''; ?>>Vencidos</option>
                            <option value="due_30" <?php echo $dueFilter === 'due_30' ? 'selected' : ''; ?>>Por vencer (30 días)</option>
                            <option value="no_due_date" <?php echo $dueFilter === 'no_due_date' ? 'selected' : ''; ?>>Sin fecha fin</option>
                        </select>
                    </label>
                </div>
                <button type="submit" class="w-full px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase hover:brightness-110 transition-all">Aplicar filtros</button>
            </form>
        <?php
            $tableFiltersPopoverContentHtml = trim((string) ob_get_clean());
            $tableFiltersWrapId = 'contracts-filters-wrap';
            $tableFiltersButtonId = 'contracts-filters-toggle';
            $tableFiltersPopoverId = 'contracts-filters-popover';
            $tableFiltersButtonLabel = 'Filtros';
            $tableFiltersPopoverWidthClass = 'w-[280px]';
            $tableFiltersCoreListPanel = 'filters';
            include __DIR__ . '/../../../views/partials/core_table_filters_popover.php';
        ?>
        <button type="button" data-core-list-toggle="columns" aria-expanded="false" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary transition-all">Columnas</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        ob_start();
        $tableToolbarAttributes = ['data-core-list-toolbar' => 'contracts'];
        $tableToolbarClass = 'mb-0 min-w-0';
        include __DIR__ . '/../../../views/partials/core_table_toolbar.php';
    ?>
    <?php $coreListSurfaceToolbarHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap gap-3">
            <?php foreach ([
                'titulo' => 'Título',
                'cliente' => 'Cliente',
                'tipo_valor' => 'Tipo / valor',
                'vigencia' => 'Vigencia',
                'estado' => 'Estado',
                'documentos' => 'Documentos',
                'acciones' => 'Acciones',
            ] as $columnId => $columnLabel): ?>
                <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1">
                    <input type="checkbox" data-core-list-column-toggle="<?php echo s($columnId); ?>" checked>
                    <?php echo s($columnLabel); ?>
                </label>
            <?php endforeach; ?>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'contracts-columns-panel';
        $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
        $tableColumnsAttributes = ['data-core-list-panel' => 'columns'];
        ob_start();
        include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
        $coreListSurfaceColumnsHtml = trim((string) ob_get_clean());
    ?>

    <?php ob_start(); ?>
        <?php foreach ($contracts as $c): ?>
            <?php
                $statusClass = 'bg-slate-500/10 text-slate-500 border-slate-500/30';
                $statusText = 'Borrador';
                if (($c['status'] ?? '') === 'sent') {
                    $statusClass = 'bg-indigo-500/10 text-indigo-700 border-indigo-500/30';
                    $statusText = 'Enviado';
                } elseif (($c['status'] ?? '') === 'signed') {
                    $statusClass = 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30';
                    $statusText = 'Firmado';
                } elseif (($c['status'] ?? '') === 'cancelled') {
                    $statusClass = 'bg-red-500/10 text-red-700 border-red-500/30';
                    $statusText = 'Cancelado';
                }
                $vu = trim((string) ($c['valid_until'] ?? ''));
                $vuLabel = $vu !== '' ? date('d/m/Y', strtotime($vu)) : 'Sin fecha';
                $vuClass = 'text-secondary';
                if ($vu !== '') {
                    $dtVu = DateTimeImmutable::createFromFormat('Y-m-d', substr($vu, 0, 10));
                    if ($dtVu instanceof DateTimeImmutable) {
                        if ($dtVu < $today) $vuClass = 'text-red-600';
                        elseif ((int) $today->diff($dtVu)->format('%r%a') <= 30) $vuClass = 'text-amber-600';
                        else $vuClass = 'text-emerald-600';
                    }
                }
            ?>
            <tr class="hover:bg-neutral/20 transition-colors">
                <td data-core-list-column="titulo" class="px-4 py-3 min-w-[220px]">
                    <p class="font-bold text-sm text-primary truncate max-w-[280px]" title="<?php echo s((string) $c['title']); ?>"><?php echo s((string) $c['title']); ?></p>
                    <p class="label-mono text-[9px] text-secondary">Creado: <?php echo s(date('d/m/Y', strtotime((string) $c['created_at']))); ?></p>
                </td>
                <td data-core-list-column="cliente" class="px-4 py-3 text-sm text-secondary max-w-[180px] truncate"><?php echo s($c['client_name'] ?? 'Sin cliente'); ?></td>
                <td data-core-list-column="tipo_valor" class="px-4 py-3">
                    <p class="text-sm font-semibold text-primary tabular-nums"><?php echo number_format((float) $c['amount'], 2, ',', '.'); ?> €</p>
                    <p class="label-mono text-[9px] text-secondary uppercase"><?php echo ($c['type'] ?? '') === 'recurring' ? 'Recurrente' : 'Pago único'; ?></p>
                </td>
                <td data-core-list-column="vigencia" class="px-4 py-3"><p class="text-sm font-semibold <?php echo s($vuClass); ?> tabular-nums"><?php echo s($vuLabel); ?></p></td>
                <td data-core-list-column="estado" class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s($statusClass); ?>"><?php echo s($statusText); ?></span></td>
                <td data-core-list-column="documentos" class="px-4 py-3 label-mono text-[10px] text-secondary">
                    <span class="inline-flex items-center gap-1"><i data-core-icon="folder-open" class="w-4 h-4 text-blue-400" aria-hidden="true"></i><?php echo (int) ($c['media_count'] ?? 0); ?> archivo(s)</span>
                </td>
                <td data-core-list-column="acciones" class="px-4 py-3 text-right">
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button type="button" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all contract-open-media" data-contract-id="<?php echo (int) $c['id']; ?>">Medios</button>
                        <?php if (($c['status'] ?? '') === 'signed'): ?>
                            <a href="router.php?view=contracts_panel&action=download_signed_pdf&id=<?php echo (int) $c['id']; ?>" target="_blank" rel="noopener" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px] hover:bg-emerald-500/10 transition-all">PDF firmado</a>
                        <?php endif; ?>
                        <button type="button" hx-get="router.php?view=contracts_form&id=<?php echo (int) $c['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all">Editar</button>
                        <form hx-post="router.php?view=contracts_panel&action=delete_contract" hx-target="#main-content" hx-swap="innerHTML" class="inline" hx-confirm="¿Eliminar definitivamente este contrato?">
                            <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                            <button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px] hover:bg-red-500/10 transition-all">Eliminar</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php $tableRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumns = [
            ['id' => 'titulo', 'label' => 'Título del documento', 'class' => 'px-4 py-3 label-mono text-secondary'],
            ['id' => 'cliente', 'label' => 'Cliente', 'class' => 'px-4 py-3 label-mono text-secondary'],
            ['id' => 'tipo_valor', 'label' => 'Tipo / valor', 'class' => 'px-4 py-3 label-mono text-secondary'],
            ['id' => 'vigencia', 'label' => 'Vigencia', 'class' => 'px-4 py-3 label-mono text-secondary'],
            ['id' => 'estado', 'label' => 'Estado', 'class' => 'px-4 py-3 label-mono text-secondary'],
            ['id' => 'documentos', 'label' => 'Documentos', 'class' => 'px-4 py-3 label-mono text-secondary'],
            ['id' => 'acciones', 'label' => 'Acciones', 'align' => 'right', 'class' => 'px-4 py-3 label-mono text-secondary'],
        ];
        $tableEmptyMessage = 'No hay contratos registrados con los filtros actuales.';
        $tableWrapperClass = 'bg-surface rounded-lg border border-secondary/10 overflow-hidden';
        $tableScrollClass = 'overflow-x-auto';
        $tableClass = 'w-full text-left border-collapse min-w-[980px]';
        ob_start();
        include __DIR__ . '/../../../views/partials/core_table.php';
        $coreListSurfaceDataHtml = trim((string) ob_get_clean());
    ?>

    <?php
        $from = $contractsTotal > 0 ? $offset + 1 : 0;
        $to = min($contractsTotal, $offset + count($contracts));
        ob_start();
    ?>
        <select
            name="per_page"
            data-core-select
            data-core-select-engine="native"
            data-core-select-search="false"
            data-core-select-placeholder="Por página"
            class="min-w-[92px] bg-neutral px-2 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"
            hx-get="<?php echo s($contractsRoute(['page' => 1, 'per_page' => null])); ?>"
            hx-trigger="change"
            hx-target="#main-content"
            hx-swap="innerHTML"
            hx-push-url="true"
        >
            <?php foreach ([10, 25, 50, 100] as $perPageOption): ?>
                <option value="<?php echo $perPageOption; ?>" <?php echo $perPage === $perPageOption ? 'selected' : ''; ?>><?php echo $perPageOption; ?></option>
            <?php endforeach; ?>
        </select>
    <?php $tableFooterPerPageControl = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php if ($page > 1): ?>
            <a href="<?php echo s($contractsRoute(['page' => $page - 1])); ?>" hx-get="<?php echo s($contractsRoute(['page' => $page - 1])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary">Anterior</a>
        <?php else: ?>
            <button type="button" disabled class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary/40 cursor-not-allowed">Anterior</button>
        <?php endif; ?>
        <span class="label-mono text-[10px] text-secondary">Página <?php echo $page; ?> de <?php echo $contractsPages; ?></span>
        <?php if ($page < $contractsPages): ?>
            <a href="<?php echo s($contractsRoute(['page' => $page + 1])); ?>" hx-get="<?php echo s($contractsRoute(['page' => $page + 1])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary">Siguiente</a>
        <?php else: ?>
            <button type="button" disabled class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary/40 cursor-not-allowed">Siguiente</button>
        <?php endif; ?>
    <?php $tableFooterNav = trim((string) ob_get_clean()); ?>
    <?php
        $tableFooterSummary = sprintf('Mostrando %d-%d de %d contratos', $from, $to, $contractsTotal);
        $tableFooterPerPageLabel = 'Por página';
        $tableFooterClass = 'mt-0';
        $tableFooterId = 'contracts-table-footer';
        $tableFooterAttributes = ['data-core-list-footer-scope' => 'contracts'];
        $tableFooterSummaryAttributes = ['aria-live' => 'polite'];
        ob_start();
        include __DIR__ . '/../../../views/partials/core_table_footer.php';
        $coreListSurfaceFooterHtml = trim((string) ob_get_clean());
    ?>
    <?php
        $coreListSurfaceId = 'contracts-core-list-surface';
        $coreListSurfaceAttributes = [
            'data-core-list' => 'contracts',
            'data-core-list-contract' => 'v1',
            'data-core-list-preferences' => 'contracts_columns_v1',
        ];
        $coreListSurfaceDataMode = 'table';
        include __DIR__ . '/../../../views/partials/core_list_surface.php';
    ?>
</div>
<template id="contracts-activity-slideover-template">
    <div class="space-y-4">
        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Vencidos</h4>
            <?php if (empty($expiredContracts)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay contratos vencidos.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($expiredContracts as $c): ?>
                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                            <p class="text-xs text-primary"><?php echo s((string) ($c['title'] ?? 'Contrato')); ?></p>
                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($c['valid_until'] ?? '')); ?> · <?php echo s((string) ($c['client_name'] ?? 'Sin cliente')); ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Por vencer (30d)</h4>
            <?php if (empty($dueSoonContracts)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin contratos por vencer en 30 días.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($dueSoonContracts as $c): ?>
                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                            <p class="text-xs text-primary"><?php echo s((string) ($c['title'] ?? 'Contrato')); ?></p>
                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($c['valid_until'] ?? '')); ?> · <?php echo s((string) ($c['client_name'] ?? 'Sin cliente')); ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Borradores recientes</h4>
            <?php if (empty($draftContracts)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay borradores en esta vista.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($draftContracts as $c): ?>
                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2 flex items-center justify-between gap-2">
                            <div>
                                <p class="text-xs text-primary"><?php echo s((string) ($c['title'] ?? 'Contrato')); ?></p>
                                <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($c['client_name'] ?? 'Sin cliente')); ?></p>
                            </div>
                            <button
                                hx-get="router.php?view=contracts_form&id=<?php echo (int) ($c['id'] ?? 0); ?>"
                                hx-target="#main-content"
                                class="px-2 py-1 rounded-md border border-secondary/20 label-mono text-[9px] text-secondary hover:text-primary"
                            >Editar</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <div class="flex flex-wrap gap-2">
            <button
                hx-get="router.php?view=contracts_form&id=0"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary"
            >Nuevo contrato</button>
            <button
                hx-get="router.php?view=contracts_panel&status_filter=draft"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary"
            >Ver borradores</button>
        </div>
    </div>
</template>
<script>
(() => {
    const activityBtn = document.getElementById('contracts-open-activity-slideover');
    const activityTemplate = document.getElementById('contracts-activity-slideover-template');
    const buttons = document.querySelectorAll('.contract-open-media[data-contract-id]');
    activityBtn?.addEventListener('click', () => {
        if (!(activityTemplate instanceof HTMLTemplateElement)) return;
        if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
        window.CorePines.openSlideover({
            title: 'Actividad rápida · Contratos',
            html: activityTemplate.innerHTML
        });
        const slideoverRoot = document.getElementById('core-pines-slideover-root');
        if (slideoverRoot && window.htmx && typeof window.htmx.process === 'function') {
            window.htmx.process(slideoverRoot);
        }
    });
    if (!buttons.length) return;
    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const contractId = parseInt(String(btn.getAttribute('data-contract-id') || '0'), 10) || 0;
            if (contractId <= 0) return;
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    entityType: 'contract',
                    entityId: contractId,
                    contextTitle: 'Contrato #' + contractId,
                    targetInputId: '',
                    targetLabelId: ''
                });
                return;
            }
            window.crmNotify ? window.crmNotify('No se pudo abrir Medios en este momento.', 'error') : null;
        });
    });
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
