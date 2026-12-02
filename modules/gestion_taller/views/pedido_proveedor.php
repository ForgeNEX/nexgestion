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
require_once __DIR__ . '/../lib/panel_indicadores.php';
require_once __DIR__ . '/../lib/compras.php';

gt_workshop_ensure_operational_schema($pdo);
gt_workshop_ensure_providers_schema($pdo);
gt_workshop_ensure_supplier_orders_schema($pdo);
$settings = gt_settings_get($pdo);

$supplierId = (int) ($_GET['supplier_id'] ?? 0);
$supplierName = trim((string) ($_GET['supplier_name'] ?? ''));

$supplier = null;
$rows = [];
$totalCost = 0.0;
$orderHistory = [];
$actionOk = null;
$actionError = null;
$actionMessage = '';
$actionPedidoId = 0;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
    $actionPedidoId = (int) ($module_action_result['id'] ?? 0);
}

try {
    if ($supplierId > 0) {
        $supplierStmt = $pdo->prepare('SELECT * FROM mod_gt_suppliers WHERE id = ? LIMIT 1');
        $supplierStmt->execute([$supplierId]);
        $supplier = $supplierStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($supplier) {
            $supplierName = trim((string) ($supplier['name'] ?? $supplierName));
        }
    }

    // Solo lo que de verdad falta pedir: «Pendiente de pedir» y fuera de cualquier pedido
    // de compra vivo (las «Pedida» y las que ya están en un borrador no se vuelven a pedir).
    $where = ["COALESCE(pu.supply_status, 'stock') = 'to_order'", gtcmp_sql_sin_pedido_activo('pu')];
    $params = [];
    if ($supplierId > 0) {
        // Sin COALESCE (igual que create_supplier_order): en SQLite COALESCE no tiene afinidad
        // y el parámetro ligado como texto no se igualaba al entero; la lista salía vacía.
        $where[] = 'pu.supplier_id = :supplier_id';
        $params[':supplier_id'] = $supplierId;
    } else {
        $where[] = "COALESCE(NULLIF(TRIM(pu.supplier_name), ''), 'Proveedor libre') = :supplier_name";
        $params[':supplier_name'] = $supplierName !== '' ? $supplierName : 'Proveedor libre';
    }
    $whereSql = implode(' AND ', $where);

    $sql = "SELECT pu.*, o.public_code, c.name AS client_name, v.plate, v.brand, v.model
        FROM mod_gt_parts_used pu
        INNER JOIN mod_gt_work_orders o ON o.id = pu.work_order_id
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
        WHERE {$whereSql}
        ORDER BY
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
        $historyWhere[] = 'supplier_id = ?'; // sin COALESCE: comparación entera también en SQLite
        $historyParams[] = $supplierId;
    } else {
        $historyWhere[] = 'supplier_name = ?';
        $historyParams[] = $supplierName;
    }
    $historyStmt = $pdo->prepare("
        SELECT *
        FROM mod_gt_supplier_orders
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
$historyStatus = trim((string) ($_GET['history_status'] ?? ''));
$historyStatusOptions = [];
foreach ($orderHistory as $history) {
    $historyValue = trim((string) ($history['status'] ?? 'draft'));
    if ($historyValue !== '') {
        $historyStatusOptions[$historyValue] = gtcmp_estado($historyValue)[0];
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
<style>
    /* Tablas que no se salen de la vista (incidencia 20). `contain: inline-size` hace que la caja
       mida lo que le da el CRM y no lo que pide la tabla, aunque algún contenedor del core sea
       un elemento flex sin min-width:0; la tabla se desplaza dentro y la última columna
       (Acciones) queda fija a la derecha, siempre visible. */
    [data-gt-lista-ajustada] .gt-lista-caja { contain: inline-size; max-width: 100%; min-width: 0; }
    [data-gt-lista-ajustada] .gt-lista-caja div:has(table) { max-width: 100%; min-width: 0; }
    [data-gt-lista-ajustada] .gt-lista-caja div:has(> table) { overflow-x: auto; }
    [data-gt-lista-ajustada] .gt-lista-caja table { min-width: 0; }
    [data-gt-lista-ajustada] .gt-lista-caja table tr > :last-child { position: sticky; right: 0; z-index: 1; background: var(--color-surface, Canvas); box-shadow: -8px 0 8px -8px rgb(0 0 0 / .25); }
</style>
<div class="space-y-6" id="gt-supplier-order-root" data-gt-lista-ajustada="1">
    <?php $gtpaSectionActive = 'gt_pedidos'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?><?php if ($actionPedidoId > 0): ?> <a <?php echo gtinv_nav('gtcmp_pedido', ['id' => $actionPedidoId]); ?> class="text-tertiary hover:underline">Abrir el pedido de compra</a><?php endif; ?></p></div><?php endif; ?>
    <?php if ($actionError): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" id="gt-print-supplier-order" data-guia="pp-imprimir" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Imprimir</button><button type="button" id="gt-export-supplier-order-pdf" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Exportar PDF</button><button type="button" data-guia="pp-volver" hx-get="router.php?view=gt_pedidos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_pedidos" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = $supplierName; $moduleHeroDescription = 'Piezas pendientes de pedir a este proveedor el ' . $orderDate . ' · ' . count($rows) . ' líneas.'; require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_pedido_proveedor'); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

    <section class="grid grid-cols-1 xl:grid-cols-4 gap-4" data-guia="pp-resumen">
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
            <p class="label-mono text-[9px] text-secondary mt-2">Solo piezas Pendiente de pedir que aún no están en ningún pedido de compra.</p>
        </article>
    </section>

    <?php if ($rows !== []): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-guia="pp-crear">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Confirmación</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Crear pedido de compra</h3>
            </div>
            <span class="label-mono text-[10px] text-secondary">Se crea en borrador en Compras: allí se envía (o se manda por email) y se recibe con albarán</span>
        </div>
        <form method="post" action="router.php?view=gt_pedido_proveedor&supplier_id=<?php echo $supplierId; ?>&supplier_name=<?php echo urlencode($supplierName); ?>&action=create_supplier_order" hx-post="router.php?view=gt_pedido_proveedor&supplier_id=<?php echo $supplierId; ?>&supplier_name=<?php echo urlencode($supplierName); ?>&action=create_supplier_order" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 xl:grid-cols-5 gap-3">
            <input type="hidden" name="supplier_id" value="<?php echo $supplierId; ?>">
            <input type="hidden" name="supplier_name" value="<?php echo s($supplierName); ?>">
            <div class="xl:col-span-4">
                <label class="label-mono text-[10px] text-secondary block mb-1">Notas internas del pedido</label>
                <input type="text" name="notes" placeholder="Referencia comercial, observaciones, condiciones..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
            </div>
            <div class="flex items-end justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Crear pedido de compra</button>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <?php
    $supplierContext = http_build_query(['supplier_id' => $supplierId, 'supplier_name' => $supplierName], '', '&', PHP_QUERY_RFC3986);
    $lineRows = array_map(static function (array $row): array {
        $row['line_label'] = (string) ($row['part_name'] ?? '');
        $row['line_meta'] = (string) (($row['supply_notes'] ?? '') !== '' ? $row['supply_notes'] : 'Sin notas');
        $row['supplier_reference'] = (string) (($row['supplier_reference'] ?? '') !== '' ? $row['supplier_reference'] : 'Sin ref.');
        $row['expected_at'] = ($gtFechaPrevista = gt_panel_fecha_corta((string) ($row['expected_at'] ?? ''))) !== '' ? $gtFechaPrevista : 'Sin fecha';
        $row['line_cost'] = ((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_cost'] ?? 0));
        $row['order_label'] = '#' . (int) ($row['work_order_id'] ?? 0);
        $row['vehicle_label'] = trim((string) ($row['plate'] ?? '') . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? ''));
        return $row;
    }, $rows);
    $coreListFilterControlsHtml = '';
    $coreListDefinition = new ListDefinition(
        'gt-supplier-order-lines',
        'Pedido preparado para proveedor',
        [
            ListColumn::meta('pieza', 'Pieza', 'line_label', 'line_meta'),
            ListColumn::text('referencia', 'Referencia', 'supplier_reference'),
            new ListColumn('cantidad', 'Cantidad', static fn(array $row): string => number_format((float) ($row['quantity'] ?? 0), 2), align: 'right'),
            new ListColumn('coste', 'Coste', static fn(array $row): string => number_format((float) ($row['line_cost'] ?? 0), 2) . ' EUR', align: 'right'),
            new ListColumn('estado', 'Estado', static fn(array $row): string => ui_render_badge(gt_part_supply_status_label((string) ($row['supply_status'] ?? 'stock')), 'red')),
            ListColumn::text('prevista', 'Prevista', 'expected_at'),
            ListColumn::meta('orden', 'Orden', 'order_label', 'public_code'),
            ListColumn::meta('vehiculo', 'Vehículo', 'client_name', 'vehicle_label'),
        ],
        rowActions: [new ListAction('edit', 'Editar orden', attributes: static function (array $row): array {
            $id = (int) ($row['work_order_id'] ?? 0);
            $adminUrl = 'admin.php?view=gtot_orden&id=' . $id . '&tab=materiales';
            return ['href' => $adminUrl, 'hx-get' => 'router.php?view=gtot_orden&id=' . $id . '&tab=materiales', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
        }, icon: 'pencil')],
        search: ListSearch::client('lines_q', 'Buscar pieza, referencia, orden o vehículo…', ['part_name', 'supplier_reference', 'public_code', 'client_name', 'plate']),
        sort: ListSort::disabled('El pedido conserva la prioridad operativa de suministro.'),
        pagination: ListPagination::disabled('El pedido se prepara como una única selección contextual del proveedor.'),
        navigation: new ListNavigation('router.php?view=gt_pedido_proveedor&' . $supplierContext, 'admin.php?view=gt_pedido_proveedor&' . $supplierContext),
        surface: new ListSurface('gt-supplier-order-lines', 'gestion_taller:pedido_proveedor:lines:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: trim((string) ($_GET['lines_q'] ?? '')));
    $coreListResult = new ListResult($lineRows, count($lineRows), 'No hay piezas pendientes de pedir a este proveedor: las ya pedidas o en un borrador se siguen en Compras.');
    $coreListRowsMode = 'columns';
    $coreListSurfaceClass = 'space-y-2';
    $coreListTableClass = 'w-full text-left border-collapse text-sm';
    ?>
    <section class="space-y-3 rounded-lg border border-secondary/10 bg-surface p-4" data-guia="pp-lineas"><div><p class="label-mono text-[10px] text-secondary">Aprovisionamiento</p><h3 class="font-display font-bold uppercase tracking-tight text-primary">Pedido preparado para proveedor</h3></div><div class="gt-lista-caja"><?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?></div></section>

    <?php
    $historyRows = array_map(static function (array $history): array {
        $history['order_label'] = (string) ($history['public_code'] ?? 'Pedido interno');
        $history['status_label'] = gtcmp_estado((string) ($history['status'] ?? 'draft'))[0];
        $history['sent_at'] = (string) (($history['sent_at'] ?? '') !== '' ? $history['sent_at'] : 'No');
        $history['notes'] = (string) (($history['notes'] ?? '') !== '' ? $history['notes'] : '-');
        return $history;
    }, $orderHistory);
    ob_start();
    ?><label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="history_status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los estados</option><?php foreach ($historyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $historyStatus === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label><?php
    $coreListFilterControlsHtml = trim((string) ob_get_clean());
    $coreListDefinition = new ListDefinition(
        'gt-supplier-order-history',
        'Pedidos de compra a este proveedor',
        [
            // Código PROV enlazado a su ficha en Compras.
            new ListColumn('pedido', 'Pedido', static fn(array $row): string => '<div data-core-list-cell="meta"><p data-core-list-cell="primary">' . ((int) ($row['id'] ?? 0) > 0 ? gtcmp_enlace_pedido(['id' => (int) $row['id'], 'public_code' => (string) ($row['order_label'] ?? '')]) : s((string) ($row['order_label'] ?? ''))) . '</p><p data-core-list-cell="secondary">' . s((string) ($row['supplier_name'] ?? '')) . '</p></div>'),
            new ListColumn('estado', 'Estado', static fn(array $row): string => ui_render_badge((string) ($row['status_label'] ?? 'Borrador'), match ((string) ($row['status'] ?? 'draft')) { 'sent' => 'sky', 'partial' => 'amber', 'received' => 'emerald', 'cancelled' => 'slate', default => 'amber' })),
            new ListColumn('coste', 'Coste', static fn(array $row): string => number_format((float) ($row['total_cost'] ?? 0), 2) . ' EUR', align: 'right'),
            ListColumn::text('creado', 'Creado', 'created_at'),
            ListColumn::text('enviado', 'Enviado', 'sent_at'),
            ListColumn::text('notas', 'Notas', 'notes'),
        ],
        filters: [new ListFilter('history_status', 'Estado', 'select', $historyStatusOptions)],
        search: ListSearch::client('history_q', 'Buscar pedido, estado o notas…', ['public_code', 'supplier_name', 'status_label', 'notes']),
        sort: ListSort::disabled('La trazabilidad ya llega ordenada por fecha de creación.'),
        pagination: ListPagination::disabled('La trazabilidad contextual se limita a los últimos pedidos del proveedor.'),
        navigation: new ListNavigation('router.php?view=gt_pedido_proveedor&' . $supplierContext, 'admin.php?view=gt_pedido_proveedor&' . $supplierContext),
        surface: new ListSurface('gt-supplier-order-history', 'gestion_taller:pedido_proveedor:history:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: trim((string) ($_GET['history_q'] ?? '')), filters: ['history_status' => $historyStatus]);
    $coreListResult = new ListResult($historyRows, count($historyRows), 'Todavía no hay pedidos de compra a este proveedor.');
    $coreListRowsMode = 'columns';
    $coreListSurfaceClass = 'space-y-2';
    $coreListTableClass = 'w-full text-left border-collapse text-sm';
    ?>
    <section class="space-y-3 rounded-lg border border-secondary/10 bg-surface p-4" data-guia="pp-historial"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Trazabilidad</p><h3 class="font-display font-bold uppercase tracking-tight text-primary">Pedidos de compra a este proveedor</h3></div><span class="label-mono text-[10px] text-secondary"><?php echo count($historyRows); ?> registros</span></div><div class="gt-lista-caja"><?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?></div></section>
</div>
<script src="assets/vendor/jspdf/jspdf.umd.min.js"></script>
<script>
(() => {
    const printBtn = document.getElementById('gt-print-supplier-order');
    const pdfBtn = document.getElementById('gt-export-supplier-order-pdf');
    const root = document.getElementById('gt-supplier-order-root');
    const supplierName = <?php echo json_encode($supplierName, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const rows = <?php echo json_encode(array_map(static function (array $row): array {
        return [
            'part_name' => (string) ($row['part_name'] ?? ''),
            'reference' => (string) ($row['supplier_reference'] ?? ''),
            'quantity' => number_format((float) ($row['quantity'] ?? 0), 2, '.', ''),
            'line_cost' => number_format(((float) ($row['quantity'] ?? 0)) * ((float) ($row['unit_cost'] ?? 0)), 2, '.', ''),
            'status' => gt_part_supply_status_label((string) ($row['supply_status'] ?? 'stock')),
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
