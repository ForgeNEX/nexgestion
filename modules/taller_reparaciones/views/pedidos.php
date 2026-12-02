<?php
use App\UI\List\ListAction;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
tr_workshop_ensure_operational_schema($pdo);
tr_workshop_ensure_providers_schema($pdo);
$settings = tr_settings_get($pdo);

$q = trim((string) ($_GET['q'] ?? ''));
$supplierId = (int) ($_GET['supplier_id'] ?? 0);
$status = trim((string) ($_GET['supply_status'] ?? ''));
$overdueOnly = isset($_GET['overdue_only']) && (string) $_GET['overdue_only'] === '1';
$sort = trim((string) ($_GET['sort'] ?? 'supply_priority'));
$sortOptions = ['supply_priority' => 'Prioridad de suministro', 'expected_asc' => 'Llegada más próxima', 'updated_desc' => 'Actividad reciente'];
if (!isset($sortOptions[$sort])) {
    $sort = 'supply_priority';
}
$perPage = (int) ($_GET['per_page'] ?? 20);
if (!in_array($perPage, [10, 20, 50, 100], true)) {
    $perPage = 20;
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$suppliers = tr_fetch_suppliers_basic($pdo, false, 400);
$supplierOptions = ['0' => 'Proveedor libre'];
foreach ($suppliers as $supplier) {
    $id = (int) ($supplier['id'] ?? 0);
    if ($id > 0) {
        $supplierOptions[(string) $id] = (string) ($supplier['name'] ?? '');
    }
}
$supplyStatusOptions = tr_part_supply_status_options();
$allowedStatuses = array_keys($supplyStatusOptions);
if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$rows = [];
$total = 0;
$supplierGroups = [];
$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
}

try {
    $where = ["COALESCE(pu.supply_status, 'stock') <> 'stock'"];
    $params = [];
    if ($supplierId > 0) {
        $where[] = 'COALESCE(pu.supplier_id, 0) = :supplier_id';
        $params[':supplier_id'] = $supplierId;
    }
    if ($status !== '') {
        $where[] = "COALESCE(pu.supply_status, 'stock') = :supply_status";
        $params[':supply_status'] = $status;
    }
    if ($overdueOnly) {
        $where[] = "COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered') AND pu.expected_at IS NOT NULL AND pu.expected_at <> '' AND pu.expected_at < CURRENT_TIMESTAMP";
    }
    if ($q !== '') {
        $where[] = '(pu.part_name LIKE :q OR COALESCE(pu.supplier_name, \'\') LIKE :q OR COALESCE(pu.supplier_reference, \'\') LIKE :q OR c.name LIKE :q OR v.plate LIKE :q OR o.public_code LIKE :q)';
        $params[':q'] = '%' . $q . '%';
    }
    $whereSql = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_tr_parts_used pu INNER JOIN mod_tr_work_orders o ON o.id = pu.work_order_id INNER JOIN clients c ON c.id = o.client_id INNER JOIN mod_tr_vehicles v ON v.id = o.vehicle_id WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $perPage;
    $orderBy = match ($sort) {
        'expected_asc' => "pu.expected_at IS NULL ASC, pu.expected_at ASC, pu.id DESC",
        'updated_desc' => 'pu.id DESC',
        default => "CASE COALESCE(pu.supply_status, 'stock') WHEN 'to_order' THEN 1 WHEN 'ordered' THEN 2 WHEN 'received' THEN 3 WHEN 'installed' THEN 4 WHEN 'cancelled' THEN 5 ELSE 6 END, pu.expected_at IS NULL ASC, pu.expected_at ASC, pu.id DESC",
    };
    $stmt = $pdo->prepare("SELECT pu.*, o.public_code, o.status AS work_order_status, o.promised_delivery_at, c.name AS client_name, v.plate, v.brand, v.model
        FROM mod_tr_parts_used pu
        INNER JOIN mod_tr_work_orders o ON o.id = pu.work_order_id
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_tr_vehicles v ON v.id = o.vehicle_id
        WHERE {$whereSql}
        ORDER BY {$orderBy}
        LIMIT :lim OFFSET :off");
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $supplierGroups = $pdo->query("SELECT COALESCE(pu.supplier_id, 0) AS supplier_id, COALESCE(NULLIF(TRIM(pu.supplier_name), ''), 'Proveedor libre') AS supplier_name, COUNT(*) AS parts_total, SUM(CASE WHEN COALESCE(pu.supply_status, 'stock') = 'to_order' THEN 1 ELSE 0 END) AS to_order_total, SUM(CASE WHEN COALESCE(pu.supply_status, 'stock') = 'ordered' THEN 1 ELSE 0 END) AS ordered_total, SUM(CASE WHEN COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered') AND pu.expected_at IS NOT NULL AND pu.expected_at <> '' AND pu.expected_at < CURRENT_TIMESTAMP THEN 1 ELSE 0 END) AS overdue_total, COALESCE(SUM(pu.quantity * pu.unit_cost), 0) AS supplier_cost_total FROM mod_tr_parts_used pu WHERE COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered','received') GROUP BY COALESCE(pu.supplier_id, 0), COALESCE(NULLIF(TRIM(pu.supplier_name), ''), 'Proveedor libre') ORDER BY supplier_name ASC LIMIT 24")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $rows = [];
    $supplierGroups = [];
    $total = 0;
}

$statusBadgeColors = ['to_order' => 'red', 'ordered' => 'amber', 'received' => 'sky', 'installed' => 'emerald', 'cancelled' => 'slate'];
ob_start();
?>
<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Proveedor</span><select name="supplier_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los proveedores</option><?php foreach ($supplierOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $supplierId === (int) $value && $supplierId > 0 ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="supply_status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los estados</option><?php foreach ($supplyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Fecha prevista</span><select name="overdue_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todas las fechas</option><option value="1" <?php echo $overdueOnly ? 'selected' : ''; ?>>Solo retrasadas</option></select></label>
</div>
<?php
$coreListFilterControlsHtml = trim((string) ob_get_clean());
$coreListDefinition = new ListDefinition(
    'tr-pedidos',
    'Pedidos y Piezas',
    [
        new ListColumn('pieza', 'Pieza', static function (array $row): string {
            $html = '<div data-core-list-cell="meta"><p data-core-list-cell="primary">' . s((string) ($row['part_name'] ?? '')) . '</p><p data-core-list-cell="secondary">Cant: ' . number_format((float) ($row['quantity'] ?? 0), 2) . ' · Ref: ' . s((string) (($row['supplier_reference'] ?? '') !== '' ? $row['supplier_reference'] : 'Sin ref.')) . '</p><p data-core-list-cell="secondary">Coste: ' . number_format((float) ($row['unit_cost'] ?? 0), 2) . ' · PVP: ' . number_format((float) ($row['unit_price'] ?? 0), 2) . '</p></div>';
            return $html;
        }),
        new ListColumn('orden', 'Orden', static function (array $row): string {
            $id = (int) ($row['work_order_id'] ?? 0);
            $adminUrl = 'admin.php?view=tr_orden&id=' . $id;
            $routerUrl = 'router.php?view=tr_orden&id=' . $id;
            return '<a href="' . s($adminUrl) . '" hx-get="' . s($routerUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($adminUrl) . '" class="text-left text-primary transition-colors hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><span class="block font-bold">#' . $id . ' · ' . s((string) ($row['public_code'] ?? '')) . '</span><span class="block text-sm">' . s((string) ($row['client_name'] ?? '')) . '</span><span class="block label-mono text-[9px] text-secondary">' . s(trim((string) ($row['plate'] ?? '') . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? ''))) . '</span></a>';
        }),
        ListColumn::meta('proveedor', 'Proveedor', 'supplier_label', 'supplier_meta'),
        new ListColumn('estado', 'Estado', static function (array $row) use ($supplyStatusOptions, $statusBadgeColors): string {
            $status = (string) ($row['supply_status'] ?? 'stock');
            $expected = trim((string) ($row['expected_at'] ?? ''));
            $isOverdue = $expected !== '' && in_array($status, ['to_order', 'ordered'], true) && strtotime($expected) !== false && strtotime($expected) < time();
            $html = ui_render_badge($supplyStatusOptions[$status] ?? 'En stock', $statusBadgeColors[$status] ?? 'slate');
            return $isOverdue ? '<div class="space-y-1">' . $html . ui_render_badge('Retrasada', 'red') . '</div>' : $html;
        }),
        new ListColumn('fechas', 'Fechas', static function (array $row): string {
            $html = '<div data-core-list-cell="meta"><p data-core-list-cell="primary">Prevista: ' . s((string) (($row['expected_at'] ?? '') !== '' ? $row['expected_at'] : 'Sin fecha')) . '</p><p data-core-list-cell="secondary">Pedida: ' . s((string) (($row['ordered_at'] ?? '') !== '' ? $row['ordered_at'] : 'No')) . '</p><p data-core-list-cell="secondary">Recibida: ' . s((string) (($row['received_at'] ?? '') !== '' ? $row['received_at'] : 'No')) . '</p><p data-core-list-cell="secondary">Montada: ' . s((string) (($row['installed_at'] ?? '') !== '' ? $row['installed_at'] : 'No')) . '</p></div>';
            return $html;
        }),
        new ListColumn('seguimiento', 'Seguimiento', static function (array $row) use ($suppliers, $supplyStatusOptions): string {
            $partId = (int) ($row['id'] ?? 0);
            $orderId = (int) ($row['work_order_id'] ?? 0);
            $rowStatus = (string) ($row['supply_status'] ?? 'stock');
            $expected = (string) ($row['expected_at'] ?? '');
            $expectedValue = $expected !== '' ? str_replace(' ', 'T', substr($expected, 0, 16)) : '';
            $html = '<form method="post" action="router.php?view=tr_pedidos&action=update_part_supply" hx-post="router.php?view=tr_pedidos&action=update_part_supply" hx-target="#main-content" hx-swap="innerHTML" class="grid gap-2 min-w-[210px]"><input type="hidden" name="part_id" value="' . $partId . '"><input type="hidden" name="work_order_id" value="' . $orderId . '"><select name="supplier_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-9 w-full rounded-md border border-secondary/20 bg-neutral px-2 text-xs"><option value="0">Proveedor libre</option>';
            foreach ($suppliers as $supplier) {
                $supplierOptionId = (int) ($supplier['id'] ?? 0);
                $html .= '<option value="' . $supplierOptionId . '"' . ((int) ($row['supplier_id'] ?? 0) === $supplierOptionId ? ' selected' : '') . '>' . s((string) ($supplier['name'] ?? '')) . '</option>';
            }
            $html .= '</select><div class="grid grid-cols-2 gap-2"><select name="supply_status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-9 w-full rounded-md border border-secondary/20 bg-neutral px-2 text-xs">';
            foreach ($supplyStatusOptions as $value => $label) {
                $html .= '<option value="' . s($value) . '"' . ($rowStatus === $value ? ' selected' : '') . '>' . s($label) . '</option>';
            }
            $html .= '</select><input type="text" name="expected_at" value="' . s($expectedValue) . '" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\\TH:i" placeholder="Prevista…" class="h-9 w-full rounded-md border border-secondary/20 bg-neutral px-2 text-xs"></div><input type="text" name="supplier_reference" value="' . s((string) ($row['supplier_reference'] ?? '')) . '" placeholder="Referencia…" class="h-9 w-full rounded-md border border-secondary/20 bg-neutral px-2 text-xs"><input type="text" name="supply_notes" value="' . s((string) ($row['supply_notes'] ?? '')) . '" placeholder="Notas…" class="h-9 w-full rounded-md border border-secondary/20 bg-neutral px-2 text-xs"><button type="submit" class="h-9 rounded-md bg-tertiary px-3 label-mono text-[10px] uppercase text-white transition-colors hover:brightness-110 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Actualizar</button></form>';
            return $html;
        }),
    ],
    filters: [
        new ListFilter('supplier_id', 'Proveedor', 'select', $supplierOptions),
        new ListFilter('supply_status', 'Estado', 'select', $supplyStatusOptions),
        new ListFilter('overdue_only', 'Fecha prevista', 'select', ['1' => 'Solo retrasadas']),
    ],
    rowActions: [
        new ListAction('edit', 'Editar orden', attributes: static function (array $row): array {
            $id = (int) ($row['work_order_id'] ?? 0);
            $adminUrl = 'admin.php?view=tr_orden&id=' . $id;
            return ['href' => $adminUrl, 'hx-get' => 'router.php?view=tr_orden&id=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
        }, icon: 'pencil'),
    ],
    search: ListSearch::server('q', 'Buscar pieza, proveedor, matrícula o código…', ['part_name', 'supplier_name', 'supplier_reference', 'client_name', 'plate', 'public_code']),
    sort: new ListSort($sortOptions, 'supply_priority'),
    pagination: ListPagination::paged([10, 20, 50, 100], 20),
    navigation: new ListNavigation('router.php?view=tr_pedidos', 'admin.php?view=tr_pedidos'),
    surface: new ListSurface('tr-pedidos', 'taller_reparaciones:pedidos:v2', contractVersion: 'v2')
);
$coreListState = new ListState(search: $q, filters: ['supplier_id' => $supplierId > 0 ? (string) $supplierId : '', 'supply_status' => $status, 'overdue_only' => $overdueOnly ? '1' : ''], sort: $sort, page: $page, perPage: $perPage);
$coreListResult = new ListResult(array_map(static function (array $row): array {
    $row['supplier_label'] = (string) (($row['supplier_name'] ?? '') !== '' ? $row['supplier_name'] : 'Proveedor libre');
    $row['supplier_meta'] = (int) ($row['supplier_id'] ?? 0) > 0 ? 'Catálogo · #' . (int) $row['supplier_id'] : 'Sin proveedor de catálogo';
    return $row;
}, $rows), $total, 'No hay piezas en seguimiento que coincidan con los filtros actuales.');
$coreListRowsMode = 'columns';
$coreListSurfaceClass = 'space-y-2';
$coreListTableClass = 'min-w-[1380px] w-full text-left border-collapse text-sm';
$coreListFeedbackHtml = '';
if ($actionOk === true || $actionError) {
    $feedbackText = (string) ($actionOk === true ? ($actionMessage !== '' ? $actionMessage : 'Operación completada.') : $actionError);
    $feedbackTone = $actionOk === true ? 'emerald' : 'red';
    $coreListFeedbackHtml = '<div data-action-feedback="1" data-feedback-type="' . ($actionOk === true ? 'success' : 'error') . '" data-feedback-message="' . s($feedbackText) . '" role="alert" class="rounded-md border border-' . $feedbackTone . '-500/30 bg-' . $feedbackTone . '-500/10 px-4 py-3 text-' . $feedbackTone . '-700"><p class="label-mono text-[10px]">' . s($feedbackText) . '</p></div>';
}
?>
<div class="space-y-6">
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" hx-get="router.php?view=tr_config" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase transition-colors hover:border-tertiary/40 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Gestionar proveedores</button><button type="button" hx-get="router.php?view=tr_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase transition-colors hover:border-tertiary/40 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Órdenes activas</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = 'Pedidos y Piezas'; $moduleHeroDescription = 'Seguimiento de aprovisionamiento, proveedores y fechas de llegada.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <section class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
        <?php foreach ([['key' => 'to_order', 'label' => 'Pendiente de pedir', 'url' => 'router.php?view=tr_pedidos&supply_status=to_order', 'tone' => 'red'], ['key' => 'ordered', 'label' => 'Pedidas', 'url' => 'router.php?view=tr_pedidos&supply_status=ordered', 'tone' => 'amber'], ['key' => 'received', 'label' => 'Recibidas', 'url' => 'router.php?view=tr_pedidos&supply_status=received', 'tone' => 'sky'], ['key' => 'overdue', 'label' => 'Retrasadas', 'url' => 'router.php?view=tr_pedidos&overdue_only=1', 'tone' => 'orange']] as $card): ?>
            <?php $count = 0; if ($card['key'] !== 'overdue') { try { $count = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_parts_used WHERE COALESCE(supply_status, 'stock') = '" . $card['key'] . "'")->fetchColumn(); } catch (Throwable $e) { $count = 0; } } else { try { $count = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_parts_used WHERE COALESCE(supply_status, 'stock') IN ('to_order','ordered') AND expected_at IS NOT NULL AND expected_at <> '' AND expected_at < CURRENT_TIMESTAMP")->fetchColumn(); } catch (Throwable $e) { $count = 0; } } ?>
            <button type="button" hx-get="<?php echo s($card['url']); ?>" hx-target="#main-content" class="text-left rounded-lg border border-<?php echo s($card['tone']); ?>-500/25 bg-<?php echo s($card['tone']); ?>-500/10 p-4 transition-colors hover:border-<?php echo s($card['tone']); ?>-500/50 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><p class="label-mono text-[10px] text-<?php echo s($card['tone']); ?>-700"><?php echo s($card['label']); ?></p><p class="mt-1 text-2xl font-display font-bold tabular-nums text-primary"><?php echo $count; ?></p></button>
        <?php endforeach; ?>
    </section>
    <section class="space-y-4 rounded-lg border border-secondary/10 bg-surface p-5">
        <div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Agrupación</p><h3 class="font-display font-bold uppercase tracking-tight text-primary">Pedidos por proveedor</h3></div><span class="label-mono text-[10px] text-secondary"><?php echo count($supplierGroups); ?> grupos</span></div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            <?php if (empty($supplierGroups)): ?><article class="rounded-lg border border-secondary/10 bg-neutral/20 px-4 py-10 text-center md:col-span-2 xl:col-span-3"><p class="label-mono text-[10px] text-secondary">No hay grupos de pedido todavía.</p></article><?php endif; ?>
            <?php foreach ($supplierGroups as $group): ?><article class="space-y-3 rounded-lg border border-secondary/10 bg-neutral/20 p-4"><div class="flex items-start justify-between gap-3"><div><p class="font-bold text-primary"><?php echo s((string) ($group['supplier_name'] ?? 'Proveedor libre')); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo (int) ($group['parts_total'] ?? 0); ?> piezas · Coste aprox. <?php echo number_format((float) ($group['supplier_cost_total'] ?? 0), 2); ?> EUR</p></div><?php if ((int) ($group['overdue_total'] ?? 0) > 0): ?><?php echo ui_render_badge((int) $group['overdue_total'] . ' retrasadas', 'red'); ?><?php endif; ?></div><div class="grid grid-cols-3 gap-2"><div class="rounded-md border border-secondary/10 bg-surface px-3 py-2"><p class="label-mono text-[9px] text-secondary">Por pedir</p><p class="text-lg font-display font-bold tabular-nums text-primary"><?php echo (int) ($group['to_order_total'] ?? 0); ?></p></div><div class="rounded-md border border-secondary/10 bg-surface px-3 py-2"><p class="label-mono text-[9px] text-secondary">Pedidas</p><p class="text-lg font-display font-bold tabular-nums text-primary"><?php echo (int) ($group['ordered_total'] ?? 0); ?></p></div><div class="rounded-md border border-secondary/10 bg-surface px-3 py-2"><p class="label-mono text-[9px] text-secondary">Total</p><p class="text-lg font-display font-bold tabular-nums text-primary"><?php echo (int) ($group['parts_total'] ?? 0); ?></p></div></div><div class="flex justify-end"><button type="button" hx-get="router.php?view=tr_pedido_proveedor&supplier_id=<?php echo (int) ($group['supplier_id'] ?? 0); ?>&supplier_name=<?php echo urlencode((string) ($group['supplier_name'] ?? 'Proveedor libre')); ?>" hx-target="#main-content" class="rounded-md bg-tertiary px-3 py-2 label-mono text-[10px] uppercase text-white transition-colors hover:brightness-110 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Preparar pedido</button></div></article><?php endforeach; ?>
        </div>
    </section>
    <?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?>
</div>
<script data-fragment-script="taller-pedidos-runtime">(() => { if (window.CorePines?.mountAll) window.CorePines.mountAll(document.currentScript?.previousElementSibling || document); })();</script>
