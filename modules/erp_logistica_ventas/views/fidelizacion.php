<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_sales_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'movement'], true);
$clientContextId = (int) ($_GET['client_id'] ?? 0);

$accounts = [];
$movements = [];
$clients = [];
$clientContextName = '';

try {
    $accounts = erp_sales_fetch_loyalty_accounts($pdo);
    $movements = erp_sales_fetch_loyalty_movements($pdo);
    $clients = erp_sales_fetch_loyalty_client_options($pdo);
    if ($clientContextId > 0) {
        $accounts = array_values(array_filter($accounts, static function (array $account) use ($clientContextId): bool {
            return (int) ($account['client_id'] ?? 0) === $clientContextId;
        }));
        $movements = array_values(array_filter($movements, static function (array $movement) use ($clientContextId): bool {
            return (int) ($movement['client_id'] ?? 0) === $clientContextId;
        }));
        foreach ($clients as $clientRow) {
            if ((int) ($clientRow['id'] ?? 0) === $clientContextId) {
                $clientContextName = (string) ($clientRow['name'] ?? '');
                break;
            }
        }
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar la fidelización.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(13,68,88,.96), rgba(42,161,168,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 36%);";
$baseAdminUrl = 'admin.php?view=erp_log_ventas_fidelizacion' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$baseRouteUrl = 'router.php?view=erp_log_ventas_fidelizacion' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$movementOptions = erp_sales_loyalty_movement_options();
$positiveBalances = 0;
$totalPoints = 0;
foreach ($accounts as $account) {
    $points = (int) ($account['points_balance'] ?? 0);
    if ($points > 0) {
        $positiveBalances++;
    }
    $totalPoints += $points;
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Fidelizacion';
    $moduleHeroDescription = 'Gestión operativa de Fidelizacion.';
    ob_start();
?>
<button type="button"
                        hx-get="<?php echo s($baseRouteUrl . '&open_create=movement'); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl . '&open_create=movement'); ?>"
                        class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nuevo ajuste
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<style>
    .erp-grid-card { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148, 163, 184, .10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148, 163, 184, .12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148, 163, 184, .05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-panel { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-panel[hidden] { display: none !important; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-sales-loyalty-view">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">
                    <?php if ($clientContextId > 0 && $clientContextName !== ''): ?>
                        Contexto filtrado al cliente <?php echo s($clientContextName); ?> para revisar saldo, cuentas y movimientos de fidelización vinculados.
                    <?php else: ?>
                        Saldo comercial por cliente y movimientos internos conectados al mismo ecosistema de ventas.
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-3 gap-3 min-w-[360px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Clientes</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($accounts); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Con saldo</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $positiveBalances; ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Puntos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $totalPoints; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta inline</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo ajuste de saldo</h3>
                    <p class="text-sm text-secondary mt-2">Primer alcance: movimientos manuales sobre saldo por cliente, sin capa promocional compleja todavía.</p>
                </div>
                <button type="button"
                        hx-get="<?php echo s($baseRouteUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                        class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                    Cerrar alta
                </button>
            </div>

            <form method="post"
                  action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_save_loyalty'); ?>"
                  hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_save_loyalty'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($baseAdminUrl); ?>"
                  hx-sync="#main-content:replace"
                  class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                    <label class="space-y-1 xl:col-span-2">
                        <span class="label-mono text-[10px] text-secondary">Cliente *</span>
                        <select name="client_id" required data-core-select data-core-select-placeholder="Selecciona cliente" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <option value="">Selecciona cliente</option>
                            <?php foreach ($clients as $client): ?>
                                <option value="<?php echo (int) $client['id']; ?>" <?php echo ((int) $client['id'] === $clientContextId) ? 'selected' : ''; ?>><?php echo s((string) $client['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1 xl:col-span-1">
                        <span class="label-mono text-[10px] text-secondary">Puntos *</span>
                        <input type="number" step="1" name="points_delta" value="10" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                    </label>
                    <label class="space-y-1 xl:col-span-1">
                        <span class="label-mono text-[10px] text-secondary">Tipo</span>
                        <select name="movement_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <?php foreach ($movementOptions as $key => $label): ?>
                                <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1 xl:col-span-4">
                        <span class="label-mono text-[10px] text-secondary">Notas</span>
                        <textarea name="notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Motivo del ajuste o contexto comercial"></textarea>
                    </label>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                        Cancelar
                    </button>
                    <button type="submit" class="px-5 h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">
                        Guardar ajuste
                    </button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-sales-loyalty-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-sales-loyalty-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="points_desc">Orden: saldo alto-bajo</option>
            <option value="points_asc">Orden: saldo bajo-alto</option>
            <option value="name_asc">Orden: cliente A-Z</option>
        </select>
        <button type="button" id="erp-sales-loyalty-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-sales-loyalty-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="erp-sales-loyalty-search" type="text" placeholder="Buscar por cliente o email..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-sales-loyalty-filter-balance" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Saldo: todos</option>
                <option value="positive">Saldo positivo</option>
                <option value="zero">Saldo cero</option>
                <option value="negative">Saldo negativo</option>
            </select>
            <select id="erp-sales-loyalty-filter-orders" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Pedidos: todos</option>
                <option value="with_orders">Con pedidos</option>
                <option value="without_orders">Sin pedidos</option>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-sales-loyalty-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-loyalty-col-toggle="client" checked> Cliente</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-loyalty-col-toggle="email" checked> Email</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-loyalty-col-toggle="orders" checked> Pedidos</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-loyalty-col-toggle="returns" checked> Devoluciones</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-loyalty-col-toggle="points" checked> Saldo</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'erp-sales-loyalty-columns-panel';
        $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
        include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th data-erp-sales-loyalty-col="client">Cliente</th>
                        <th data-erp-sales-loyalty-col="email">Email</th>
                        <th data-erp-sales-loyalty-col="orders" class="text-center">Pedidos</th>
                        <th data-erp-sales-loyalty-col="returns" class="text-center">Devoluciones</th>
                        <th data-erp-sales-loyalty-col="points" class="text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody id="erp-sales-loyalty-body">
                    <?php if ($accounts === []): ?>
                        <tr data-erp-sales-loyalty-empty-row="1">
                            <td colspan="5" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay cuentas de fidelización creadas.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($accounts as $account): ?>
                            <?php
                            $clientName = (string) ($account['client_name'] ?? 'Cliente eliminado');
                            $clientEmail = (string) ($account['client_email'] ?? '');
                            $searchIndex = mb_strtolower(trim($clientName . ' ' . $clientEmail), 'UTF-8');
                            $points = (int) ($account['points_balance'] ?? 0);
                            $ordersCount = (int) ($account['orders_count'] ?? 0);
                            $returnsCount = (int) ($account['returns_count'] ?? 0);
                            $balanceState = $points > 0 ? 'positive' : ($points < 0 ? 'negative' : 'zero');
                            ?>
                            <tr class="erp-grid-row"
                                data-erp-sales-loyalty-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-balance="<?php echo s($balanceState); ?>"
                                data-orders="<?php echo $ordersCount > 0 ? 'with_orders' : 'without_orders'; ?>"
                                data-points="<?php echo s((string) $points); ?>"
                                data-name="<?php echo s(mb_strtolower($clientName, 'UTF-8')); ?>">
                                <td data-erp-sales-loyalty-col="client" class="font-bold text-primary"><?php echo s($clientName); ?></td>
                                <td data-erp-sales-loyalty-col="email" class="text-sm text-secondary"><?php echo s($clientEmail !== '' ? $clientEmail : 'Sin email'); ?></td>
                                <td data-erp-sales-loyalty-col="orders" class="text-center font-bold text-primary"><?php echo $ordersCount; ?></td>
                                <td data-erp-sales-loyalty-col="returns" class="text-center font-bold text-primary"><?php echo $returnsCount; ?></td>
                                <td data-erp-sales-loyalty-col="points" class="text-right font-bold <?php echo $points >= 0 ? 'text-primary' : 'text-red-600'; ?>"><?php echo $points; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
        $tableFooterSummary = 'Mostrando 0 de ' . count($accounts) . ' clientes';
        $tableFooterPerPageControl = '<select id="erp-sales-loyalty-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>';
        $tableFooterNav = '<button type="button" id="erp-sales-loyalty-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-sales-loyalty-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-sales-loyalty-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
        $tableFooterClass = 'mt-3 erp-sales-loyalty-footer';
        include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="px-5 py-4 border-b border-secondary/10">
            <p class="label-mono text-secondary">Timeline</p>
            <h3 class="text-lg font-display font-bold text-primary uppercase mt-2">Movimientos recientes</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Tipo</th>
                        <th>Origen</th>
                        <th class="text-right">Puntos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($movements === []): ?>
                        <tr>
                            <td colspan="5" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay movimientos de fidelización.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($movements as $movement): ?>
                            <?php
                            $origin = '';
                            if (!empty($movement['order_number'])) {
                                $origin = 'Pedido ' . (string) $movement['order_number'];
                            } elseif (!empty($movement['return_number'])) {
                                $origin = 'Devolución ' . (string) $movement['return_number'];
                            } else {
                                $origin = (string) ($movement['notes'] ?? 'Movimiento interno');
                            }
                            $delta = (int) ($movement['points_delta'] ?? 0);
                            ?>
                            <tr class="erp-grid-row">
                                <td class="label-mono text-[10px] text-secondary"><?php echo s((string) ($movement['created_at'] ?? '')); ?></td>
                                <td class="font-bold text-primary"><?php echo s((string) ($movement['client_name'] ?? 'Cliente')); ?></td>
                                <td class="text-sm text-secondary"><?php echo s(erp_sales_loyalty_movement_label((string) ($movement['movement_type'] ?? 'adjustment'))); ?></td>
                                <td class="text-sm text-secondary"><?php echo s($origin); ?></td>
                                <td class="text-right font-bold <?php echo $delta >= 0 ? 'text-primary' : 'text-red-600'; ?>"><?php echo $delta >= 0 ? '+' : ''; ?><?php echo $delta; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
(function () {
    const root = document.getElementById('erp-sales-loyalty-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-sales-loyalty-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-sales-loyalty-empty-row="1"]');
    const body = root.querySelector('#erp-sales-loyalty-body');
    const search = root.querySelector('#erp-sales-loyalty-search');
    const balance = root.querySelector('#erp-sales-loyalty-filter-balance');
    const orders = root.querySelector('#erp-sales-loyalty-filter-orders');
    const sort = root.querySelector('#erp-sales-loyalty-sort');
    const perPage = root.querySelector('#erp-sales-loyalty-per-page');
    const prev = root.querySelector('#erp-sales-loyalty-prev');
    const next = root.querySelector('#erp-sales-loyalty-next');
    const summaryWrap = root.querySelector('.erp-sales-loyalty-footer .label-mono');
    const pageLabel = root.querySelector('#erp-sales-loyalty-page-label');
    const reset = root.querySelector('#erp-sales-loyalty-reset');
    const filtersPanel = root.querySelector('#erp-sales-loyalty-filters-panel');
    const columnsPanel = root.querySelector('#erp-sales-loyalty-columns-panel');
    const filterToggle = root.querySelector('#erp-sales-loyalty-filter-toggle');
    const columnsToggle = root.querySelector('#erp-sales-loyalty-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-sales-loyalty-col-toggle]'));
    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-sales-loyalty-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-sales-loyalty-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const searchValue = (search?.value || '').trim().toLowerCase();
        const balanceValue = (balance?.value || '').trim().toLowerCase();
        const ordersValue = (orders?.value || '').trim().toLowerCase();

        return rows.filter((row) => {
            if (searchValue && !String(row.dataset.search || '').includes(searchValue)) return false;
            if (balanceValue && String(row.dataset.balance || '') !== balanceValue) return false;
            if (ordersValue && String(row.dataset.orders || '') !== ordersValue) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'points_desc';
        items.sort((a, b) => {
            if (mode === 'points_asc') return parseInt(a.dataset.points || '0', 10) - parseInt(b.dataset.points || '0', 10);
            if (mode === 'name_asc') return String(a.dataset.name || '').localeCompare(String(b.dataset.name || ''), 'es');
            return parseInt(b.dataset.points || '0', 10) - parseInt(a.dataset.points || '0', 10);
        });
        return items;
    }

    function render() {
        if (!body) return;
        const ordered = sortRows(filteredRows());
        const pageSize = parseInt(perPage?.value || '25', 10);
        const total = ordered.length;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        if (currentPage > pages) currentPage = pages;
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        const visibleSet = new Set(ordered.slice(start, end));

        rows.forEach((row) => {
            row.style.display = visibleSet.has(row) ? '' : 'none';
        });
        ordered.forEach((row) => body.appendChild(row));

        if (emptyRow) emptyRow.style.display = total === 0 ? '' : 'none';
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' clientes';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (balance) balance.value = '';
        if (orders) orders.value = '';
        if (sort) sort.value = 'points_desc';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => { toggle.checked = true; });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, balance, orders, sort, perPage].forEach((node) => {
        if (!node) return;
        node.addEventListener('input', () => { currentPage = 1; render(); });
        node.addEventListener('change', () => { currentPage = 1; render(); });
    });
    colToggles.forEach((toggle) => toggle.addEventListener('change', updateColumns));
    if (prev) prev.addEventListener('click', () => { currentPage -= 1; render(); });
    if (next) next.addEventListener('click', () => { currentPage += 1; render(); });
    if (reset) reset.addEventListener('click', resetView);
    if (filterToggle && filtersPanel) filterToggle.addEventListener('click', () => filtersPanel.classList.toggle('hidden'));
    if (columnsToggle && columnsPanel) columnsToggle.addEventListener('click', () => columnsPanel.classList.toggle('hidden'));

    updateColumns();
    render();
})();
</script>
