<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_purchases_ensure_schema($pdo);
$moduleAction = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : [];
$suppliers = erp_purchases_fetch_supplier_options($pdo);
$orders = erp_purchases_fetch_orders($pdo);
$invoices = erp_purchases_fetch_supplier_invoices($pdo);
$baseRoute = 'router.php?view=erp_log_compras_facturas_proveedor';
$baseAdmin = 'admin.php?view=erp_log_compras_facturas_proveedor';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Facturas de proveedor';
    $moduleHeroDescription = 'Gestión operativa de Facturas proveedor.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="erp-supplier-invoices-view" class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if (array_key_exists('ok', $moduleAction)): ?>
        <div class="rounded-xl border px-4 py-3 <?php echo !empty($moduleAction['ok']) ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-red-300 bg-red-50 text-red-800'; ?>">
            <p class="text-sm font-semibold"><?php echo s((string) (!empty($moduleAction['ok']) ? ($moduleAction['message'] ?? 'Operación completada.') : ($moduleAction['error'] ?? 'No se pudo completar la operación.'))); ?></p>
        </div>
    <?php endif; ?>

    <section class="overflow-hidden rounded-[1.5rem] border border-secondary/10 p-6 text-white" style="background:linear-gradient(135deg,#334155,#0f766e)">
        <p class="label-mono text-white/70">ERP Compras · Finanzas core</p>
        <p class="mt-3 max-w-3xl text-sm text-white/80">Cada factura con comprobante crea un gasto real en el core. No genera una factura fiscal propia ni duplica el registro financiero.</p>
    </section>

    <section class="rounded-[1.25rem] border border-secondary/10 bg-surface p-5 md:p-6">
        <div class="mb-5"><p class="label-mono text-secondary">Nuevo registro</p><h3 class="mt-1 text-xl font-display font-bold text-primary">Registrar factura y gasto</h3></div>
        <form method="post" action="<?php echo s($baseRoute . '&action=erp_logistica_compras_register_supplier_invoice'); ?>" hx-post="<?php echo s($baseRoute . '&action=erp_logistica_compras_register_supplier_invoice'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdmin); ?>" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Proveedor *</span><select name="supplier_id" required data-core-select data-core-select-placeholder="Proveedor" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5"><option value="">Selecciona proveedor</option><?php foreach ($suppliers as $supplier): ?><option value="<?php echo (int) $supplier['id']; ?>"><?php echo s((string) $supplier['name']); ?></option><?php endforeach; ?></select></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Pedido relacionado</span><select name="purchase_order_id" data-core-select data-core-select-placeholder="Sin pedido" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5"><option value="">Sin pedido relacionado</option><?php foreach ($orders as $order): ?><option value="<?php echo (int) $order['id']; ?>"><?php echo s((string) $order['order_number'] . ' · ' . ($order['supplier_name'] ?? '')); ?></option><?php endforeach; ?></select></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Número de factura *</span><input name="invoice_number" required maxlength="120" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5"></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Fecha *</span><input name="invoice_date" type="date" required value="<?php echo s(date('Y-m-d')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5"></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Importe total *</span><input name="amount" type="number" required min="0.01" step="0.01" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5" placeholder="0,00"></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Categoría del gasto</span><input name="category" value="Compras" maxlength="80" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5"></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Comprobante *</span><input id="erp-supplier-invoice-media-id" type="hidden" name="media_id" required><button id="erp-supplier-invoice-media-picker" type="button" class="flex h-[42px] w-full items-center justify-between rounded-xl border border-secondary/15 bg-neutral px-3 text-sm text-secondary"><span>Seleccionar archivo</span><span class="label-mono text-[10px]">ARCHIVO</span></button></label>
            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Notas</span><input name="notes" maxlength="1000" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5" placeholder="Opcional"></label>
            <div class="md:col-span-2 xl:col-span-4 flex justify-end"><button type="submit" class="h-11 rounded-xl bg-primary px-5 text-sm font-bold uppercase text-white">Registrar gasto core</button></div>
        </form>
    </section>

    <section class="overflow-hidden rounded-[1.25rem] border border-secondary/10 bg-surface">
        <div class="border-b border-secondary/10 px-5 py-4"><p class="label-mono text-secondary">Trazabilidad</p><h3 class="mt-1 text-xl font-display font-bold text-primary">Facturas registradas</h3></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-sm"><thead class="bg-neutral/60 text-left label-mono text-[10px] text-secondary"><tr><th class="px-5 py-3">Factura</th><th class="px-5 py-3">Proveedor</th><th class="px-5 py-3">Fecha</th><th class="px-5 py-3">Importe</th><th class="px-5 py-3">Gasto core</th><th class="px-5 py-3">Evidencia</th></tr></thead><tbody><?php if ($invoices === []): ?><tr><td colspan="6" class="px-5 py-10 text-center text-secondary">Aún no hay facturas de proveedor registradas.</td></tr><?php endif; ?><?php foreach ($invoices as $invoice): ?><tr class="border-t border-secondary/10"><td class="px-5 py-4 font-semibold text-primary"><?php echo s((string) $invoice['invoice_number']); ?></td><td class="px-5 py-4"><?php echo s((string) $invoice['supplier_name']); ?></td><td class="px-5 py-4"><?php echo s((string) $invoice['invoice_date']); ?></td><td class="px-5 py-4"><?php echo number_format((float) $invoice['amount'], 2, ',', '.'); ?> <?php echo s((string) $invoice['currency_code']); ?></td><td class="px-5 py-4"><a hx-get="router.php?view=gestion&section=gastos&mode=list" hx-target="#main-content" hx-push-url="admin.php?view=gestion&section=gastos&mode=list" class="font-semibold text-tertiary">#<?php echo (int) $invoice['core_expense_id']; ?></a></td><td class="px-5 py-4"><button type="button" data-erp-supplier-invoice-open-media="<?php echo (int) $invoice['core_expense_id']; ?>" class="rounded-lg border border-secondary/15 px-3 py-2 text-xs font-semibold">Ver comprobante</button></td></tr><?php endforeach; ?></tbody></table></div>
    </section>
</div>

<?php include __DIR__ . '/../../../views/partials/media_picker_modal.php'; ?>
<script>
(() => {
    const root = document.getElementById('erp-supplier-invoices-view');
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';
    window.CoreSelect?.mountAll?.(root);
    const input = root.querySelector('#erp-supplier-invoice-media-id');
    const picker = root.querySelector('#erp-supplier-invoice-media-picker');
    picker?.addEventListener('click', () => window.coreOpenMediaPicker?.({ targetInputId: 'erp-supplier-invoice-media-id', targetLabel: 'Comprobante de factura de proveedor' }));
    window.addEventListener('core:media-picker:selected', (event) => {
        if (event.detail?.targetInputId !== 'erp-supplier-invoice-media-id') return;
        picker?.querySelector('span')?.replaceChildren(document.createTextNode('Comprobante #' + String(event.detail.mediaId)));
    });
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-erp-supplier-invoice-open-media]');
        if (!button) return;
        window.coreOpenMediaPicker?.({ entityType: 'expense', entityId: Number(button.dataset.erpSupplierInvoiceOpenMedia || 0), lockContext: true, targetLabel: 'Comprobante de la factura' });
    });
})();
</script>
