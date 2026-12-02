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
tr_workshop_ensure_supplier_orders_schema($pdo);
$settings = tr_settings_get($pdo);

$supplierId = (int) ($_GET['supplier_id'] ?? 0);
$supplierName = trim((string) ($_GET['supplier_name'] ?? ''));

$supplier = null;
$rows = [];
$totalCost = 0.0;
$orderHistory = [];
$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
}

try {
    if ($supplierId > 0) {
        $supplierStmt = $pdo->prepare('SELECT * FROM mod_tr_suppliers WHERE id = ? LIMIT 1');
        $supplierStmt->execute([$supplierId]);
        $supplier = $supplierStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($supplier) {
            $supplierName = trim((string) ($supplier['name'] ?? $supplierName));
        }
    }

    $where = ["COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')"];
    $params = [];
    if ($supplierId > 0) {
        $where[] = 'COALESCE(pu.supplier_id, 0) = :supplier_id';
        $params[':supplier_id'] = $supplierId;
    } else {
        $where[] = "COALESCE(NULLIF(TRIM(pu.supplier_name), ''), 'Proveedor libre') = :supplier_name";
        $params[':supplier_name'] = $supplierName !== '' ? $supplierName : 'Proveedor libre';
    }
    $whereSql = implode(' AND ', $where);

    $sql = "SELECT pu.*, o.public_code, c.name AS client_name, v.plate, v.brand, v.model
        FROM mod_tr_parts_used pu
        INNER JOIN mod_tr_work_orders o ON o.id = pu.work_order_id
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_tr_vehicles v ON v.id = o.vehicle_id
        WHERE {$whereSql}
        ORDER BY
            CASE COALESCE(pu.supply_status, 'stock')
                WHEN 'to_order' THEN 1
                WHEN 'ordered' THEN 2
                ELSE 3
            END,
            pu.expected_at IS NULL ASC,
            pu.expected_at ASC,
            pu.id DESC";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $totalCost += ((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_cost'] ?? 0));
    }

    $historyWhere = [];
    $historyParams = [];
    if ($supplierId > 0) {
        $historyWhere[] = 'COALESCE(supplier_id, 0) = ?';
        $historyParams[] = $supplierId;
    } else {
        $historyWhere[] = 'supplier_name = ?';
        $historyParams[] = $supplierName;
    }
    $historyStmt = $pdo->prepare("
        SELECT *
        FROM mod_tr_supplier_orders
        WHERE " . implode(' AND ', $historyWhere) . "
        ORDER BY created_at DESC, id DESC
        LIMIT 12
    ");
    $historyStmt->execute($historyParams);
    $orderHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $rows = [];
}

if ($supplierName === '') {
    $supplierName = 'Proveedor libre';
}
$lineStatus = trim((string) ($_GET['line_status'] ?? ''));
$lineStatusOptions = ['to_order' => 'Pendiente de pedir', 'ordered' => 'Pedida'];
if (!isset($lineStatusOptions[$lineStatus])) {
    $lineStatus = '';
}
if ($lineStatus !== '') {
    $rows = array_values(array_filter($rows, static fn(array $row): bool => (string) ($row['supply_status'] ?? '') === $lineStatus));
}
$totalCost = 0.0;
foreach ($rows as $row) {
    $totalCost += ((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_cost'] ?? 0));
}
$historyStatus = trim((string) ($_GET['history_status'] ?? ''));
$historyStatusOptions = [];
foreach ($orderHistory as $history) {
    $historyValue = trim((string) ($history['status'] ?? 'draft'));
    if ($historyValue !== '') {
        $historyStatusOptions[$historyValue] = ucfirst($historyValue);
    }
}
if ($historyStatus !== '' && !isset($historyStatusOptions[$historyStatus])) {
    $historyStatus = '';
}
if ($historyStatus !== '') {
    $orderHistory = array_values(array_filter($orderHistory, static fn(array $history): bool => (string) ($history['status'] ?? 'draft') === $historyStatus));
}
$orderDate = date('d/m/Y H:i');
?>
<div class="space-y-6" id="tr-supplier-order-root">
    <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?></p></div><?php endif; ?>
    <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" id="tr-print-supplier-order" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Imprimir</button><button type="button" id="tr-export-supplier-order-pdf" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Exportar PDF</button><button type="button" hx-get="router.php?view=tr_pedidos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = $supplierName; $moduleHeroDescription = 'Pedido preparado el ' . $orderDate . ' · ' . count($rows) . ' líneas.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

    <section class="grid grid-cols-1 xl:grid-cols-4 gap-4">
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Proveedor</p>
            <p class="text-lg font-display font-bold text-primary mt-1"><?php echo s($supplierName); ?></p>
            <?php if ($supplier): ?>
                <p class="label-mono text-[9px] text-secondary mt-2"><?php echo s((string) ($supplier['contact_name'] ?? '')); ?></p>
                <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($supplier['email'] ?? '')); ?></p>
                <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($supplier['phone'] ?? '')); ?></p>
            <?php endif; ?>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Líneas</p>
            <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo count($rows); ?></p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Coste aprox.</p>
            <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo number_format($totalCost, 2); ?> EUR</p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Estados</p>
            <p class="label-mono text-[9px] text-secondary mt-2">Solo líneas `Pendiente de pedir` o `Pedida`.</p>
        </article>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Confirmación</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Generar pedido interno</h3>
            </div>
            <span class="label-mono text-[10px] text-secondary">Marca las líneas como pedidas</span>
        </div>
        <form hx-post="router.php?view=tr_pedido_proveedor&supplier_id=<?php echo $supplierId; ?>&supplier_name=<?php echo urlencode($supplierName); ?>&action=create_supplier_order" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 xl:grid-cols-5 gap-3">
            <input type="hidden" name="supplier_id" value="<?php echo $supplierId; ?>">
            <input type="hidden" name="supplier_name" value="<?php echo s($supplierName); ?>">
            <div class="xl:col-span-4">
                <label class="label-mono text-[10px] text-secondary block mb-1">Notas internas del pedido</label>
                <input type="text" name="notes" placeholder="Referencia comercial, observaciones, condiciones..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div class="flex items-end justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Confirmar pedido</button>
            </div>
        </form>
    </section>

    <?php
    $supplierContext = http_build_query(['supplier_id' => $supplierId, 'supplier_name' => $supplierName], '', '&', PHP_QUERY_RFC3986);
    $lineRows = array_map(static function (array $row): array {
        $row['line_label'] = (string) ($row['part_name'] ?? '');
        $row['line_meta'] = (string) (($row['supply_notes'] ?? '') !== '' ? $row['supply_notes'] : 'Sin notas');
        $row['supplier_reference'] = (string) (($row['supplier_reference'] ?? '') !== '' ? $row['supplier_reference'] : 'Sin ref.');
        $row['expected_at'] = (string) (($row['expected_at'] ?? '') !== '' ? $row['expected_at'] : 'Sin fecha');
        $row['line_cost'] = ((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_cost'] ?? 0));
        $row['order_label'] = '#' . (int) ($row['work_order_id'] ?? 0);
        $row['vehicle_label'] = trim((string) ($row['plate'] ?? '') . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? ''));
        return $row;
    }, $rows);
    ob_start();
    ?><label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="line_status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todas las líneas</option><?php foreach ($lineStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $lineStatus === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label><?php
    $coreListFilterControlsHtml = trim((string) ob_get_clean());
    $coreListDefinition = new ListDefinition(
        'tr-supplier-order-lines',
        'Pedido preparado para proveedor',
        [
            ListColumn::meta('pieza', 'Pieza', 'line_label', 'line_meta'),
            ListColumn::text('referencia', 'Referencia', 'supplier_reference'),
            new ListColumn('cantidad', 'Cantidad', static fn(array $row): string => number_format((float) ($row['quantity'] ?? 0), 2), align: 'right'),
            new ListColumn('coste', 'Coste', static fn(array $row): string => number_format((float) ($row['line_cost'] ?? 0), 2) . ' EUR', align: 'right'),
            new ListColumn('estado', 'Estado', static fn(array $row): string => ui_render_badge(tr_part_supply_status_label((string) ($row['supply_status'] ?? 'stock')), (string) ($row['supply_status'] ?? '') === 'ordered' ? 'amber' : 'red')),
            ListColumn::text('prevista', 'Prevista', 'expected_at'),
            ListColumn::meta('orden', 'Orden', 'order_label', 'public_code'),
            ListColumn::meta('vehiculo', 'Vehículo', 'client_name', 'vehicle_label'),
        ],
        filters: [new ListFilter('line_status', 'Estado', 'select', $lineStatusOptions)],
        rowActions: [new ListAction('edit', 'Editar orden', attributes: static function (array $row): array {
            $id = (int) ($row['work_order_id'] ?? 0);
            $adminUrl = 'admin.php?view=tr_orden&id=' . $id;
            return ['href' => $adminUrl, 'hx-get' => 'router.php?view=tr_orden&id=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
        }, icon: 'pencil')],
        search: ListSearch::client('lines_q', 'Buscar pieza, referencia, orden o vehículo…', ['part_name', 'supplier_reference', 'public_code', 'client_name', 'plate']),
        sort: ListSort::disabled('El pedido conserva la prioridad operativa de suministro.'),
        pagination: ListPagination::disabled('El pedido se prepara como una única selección contextual del proveedor.'),
        navigation: new ListNavigation('router.php?view=tr_pedido_proveedor&' . $supplierContext, 'admin.php?view=tr_pedido_proveedor&' . $supplierContext),
        surface: new ListSurface('tr-supplier-order-lines', 'taller_reparaciones:pedido_proveedor:lines:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: trim((string) ($_GET['lines_q'] ?? '')), filters: ['line_status' => $lineStatus]);
    $coreListResult = new ListResult($lineRows, count($lineRows), 'No hay líneas pendientes para este proveedor.');
    $coreListRowsMode = 'columns';
    $coreListSurfaceClass = 'space-y-2';
    $coreListTableClass = 'min-w-[1200px] w-full text-left border-collapse text-sm';
    ?>
    <section class="space-y-3 rounded-lg border border-secondary/10 bg-surface p-4"><div><p class="label-mono text-[10px] text-secondary">Aprovisionamiento</p><h3 class="font-display font-bold uppercase tracking-tight text-primary">Pedido preparado para proveedor</h3></div><?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?></section>

    <?php
    $historyRows = array_map(static function (array $history): array {
        $history['order_label'] = (string) ($history['public_code'] ?? 'Pedido interno');
        $history['status_label'] = ucfirst((string) ($history['status'] ?? 'draft'));
        $history['sent_at'] = (string) (($history['sent_at'] ?? '') !== '' ? $history['sent_at'] : 'No');
        $history['notes'] = (string) (($history['notes'] ?? '') !== '' ? $history['notes'] : '-');
        return $history;
    }, $orderHistory);
    ob_start();
    ?><label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="history_status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los estados</option><?php foreach ($historyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $historyStatus === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label><?php
    $coreListFilterControlsHtml = trim((string) ob_get_clean());
    $coreListDefinition = new ListDefinition(
        'tr-supplier-order-history',
        'Pedidos internos generados',
        [
            ListColumn::meta('pedido', 'Pedido', 'order_label', 'supplier_name'),
            new ListColumn('estado', 'Estado', static fn(array $row): string => ui_render_badge((string) ($row['status_label'] ?? 'Borrador'), (string) ($row['status'] ?? 'draft') === 'sent' ? 'sky' : 'amber')),
            new ListColumn('coste', 'Coste', static fn(array $row): string => number_format((float) ($row['total_cost'] ?? 0), 2) . ' EUR', align: 'right'),
            ListColumn::text('creado', 'Creado', 'created_at'),
            ListColumn::text('enviado', 'Enviado', 'sent_at'),
            ListColumn::text('notas', 'Notas', 'notes'),
        ],
        filters: [new ListFilter('history_status', 'Estado', 'select', $historyStatusOptions)],
        search: ListSearch::client('history_q', 'Buscar pedido, estado o notas…', ['public_code', 'supplier_name', 'status', 'notes']),
        sort: ListSort::disabled('La trazabilidad ya llega ordenada por fecha de creación.'),
        pagination: ListPagination::disabled('La trazabilidad contextual se limita a los últimos pedidos del proveedor.'),
        navigation: new ListNavigation('router.php?view=tr_pedido_proveedor&' . $supplierContext, 'admin.php?view=tr_pedido_proveedor&' . $supplierContext),
        surface: new ListSurface('tr-supplier-order-history', 'taller_reparaciones:pedido_proveedor:history:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: trim((string) ($_GET['history_q'] ?? '')), filters: ['history_status' => $historyStatus]);
    $coreListResult = new ListResult($historyRows, count($historyRows), 'Todavía no se ha generado ningún pedido interno.');
    $coreListRowsMode = 'columns';
    $coreListSurfaceClass = 'space-y-2';
    $coreListTableClass = 'min-w-[980px] w-full text-left border-collapse text-sm';
    ?>
    <section class="space-y-3 rounded-lg border border-secondary/10 bg-surface p-4"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Trazabilidad</p><h3 class="font-display font-bold uppercase tracking-tight text-primary">Pedidos internos generados</h3></div><span class="label-mono text-[10px] text-secondary"><?php echo count($historyRows); ?> registros</span></div><?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?></section>
</div>
<script src="assets/vendor/jspdf/jspdf.umd.min.js"></script>
<script>
(() => {
    const printBtn = document.getElementById('tr-print-supplier-order');
    const pdfBtn = document.getElementById('tr-export-supplier-order-pdf');
    const root = document.getElementById('tr-supplier-order-root');
    const supplierName = <?php echo json_encode($supplierName, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const rows = <?php echo json_encode(array_map(static function (array $row): array {
        return [
            'part_name' => (string) ($row['part_name'] ?? ''),
            'reference' => (string) ($row['supplier_reference'] ?? ''),
            'quantity' => number_format((float) ($row['quantity'] ?? 0), 2, '.', ''),
            'line_cost' => number_format(((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_cost'] ?? 0)), 2, '.', ''),
            'status' => tr_part_supply_status_label((string) ($row['supply_status'] ?? 'stock')),
            'expected_at' => (string) ($row['expected_at'] ?? ''),
            'order' => '#' . (int) ($row['work_order_id'] ?? 0) . ' · ' . (string) ($row['public_code'] ?? ''),
            'vehicle' => trim((string) ($row['plate'] ?? '') . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? '')),
        ];
    }, $rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const totalCost = <?php echo json_encode(number_format($totalCost, 2, '.', '')); ?>;

    printBtn?.addEventListener('click', () => window.print());

    pdfBtn?.addEventListener('click', () => {
        if (!window.jspdf?.jsPDF) {
            return;
        }
        const doc = new window.jspdf.jsPDF({ unit: 'pt', format: 'a4' });
        let y = 48;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(18);
        doc.text(`Pedido proveedor · ${supplierName}`, 40, y);
        y += 20;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(10);
        doc.text(`Generado: ${new Date().toLocaleString('es-ES')}`, 40, y);
        y += 14;
        doc.text(`Total líneas: ${rows.length} · Coste aprox.: ${totalCost} EUR`, 40, y);
        y += 24;

        rows.forEach((row, index) => {
            if (y > 760) {
                doc.addPage();
                y = 48;
            }
            doc.setFont('helvetica', 'bold');
            doc.text(`${index + 1}. ${row.part_name}`, 40, y);
            y += 12;
            doc.setFont('helvetica', 'normal');
            doc.text(`Ref: ${row.reference || 'Sin ref.'} · Cant: ${row.quantity} · Coste: ${row.line_cost} EUR`, 52, y);
            y += 12;
            doc.text(`Estado: ${row.status} · Prevista: ${row.expected_at || 'Sin fecha'}`, 52, y);
            y += 12;
            doc.text(`Orden: ${row.order}`, 52, y);
            y += 12;
            doc.text(`Vehículo: ${row.vehicle}`, 52, y);
            y += 16;
        });

        doc.save(`pedido-${supplierName.toLowerCase().replace(/[^a-z0-9]+/gi, '-') || 'proveedor'}.pdf`);
    });

    if (window.CorePines?.mountAll && root) {
        window.CorePines.mountAll(root);
    }
})();
</script>
