<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_shipping_ensure_schema($pdo);
$result = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$notes = erp_shipping_fetch_delivery_notes($pdo);
$shipments = array_values(array_filter(erp_shipping_fetch_shipments($pdo), static function (array $shipment): bool {
    return in_array((string) ($shipment['status'] ?? ''), ['dispatched', 'delivered'], true);
}));
$documented = array_flip(array_map(static fn(array $row): int => (int) $row['shipment_id'], $notes));
$baseAdminUrl = 'admin.php?view=erp_log_env_albaranes';
$baseRouteUrl = 'router.php?view=erp_log_env_albaranes';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Albaranes de venta';
    $moduleHeroDescription = 'Gestión operativa de Albaranes de venta.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-delivery-notes-view">
    <?php if ($result): ?>
        <div data-action-feedback="1" data-feedback-type="<?php echo ($result['ok'] ?? false) ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s((string) (($result['message'] ?? $result['error'] ?? 'Operación finalizada'))); ?>" class="rounded-xl px-4 py-3 <?php echo ($result['ok'] ?? false) ? 'bg-emerald-500/10 border border-emerald-500/30' : 'bg-red-500/10 border border-red-500/30'; ?>">
            <p class="label-mono text-[10px]"><?php echo s((string) ($result['message'] ?? $result['error'] ?? 'Operación finalizada')); ?></p>
        </div>
    <?php endif; ?>
    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="background:linear-gradient(135deg, rgba(71,48,16,.96), rgba(181,126,31,.86)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div><p class="label-mono text-white/70 mb-2">ERP Logística</p><p class="text-sm text-white/80 mt-3 max-w-3xl">Documento operativo de entrega enlazado a una expedición. No sustituye una factura ni crea obligaciones fiscales.</p></div>
            <div class="grid grid-cols-2 gap-3 min-w-[260px]"><div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Emitidos</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($notes); ?></p></div><div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Pendientes</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($shipments) - count($documented); ?></p></div></div>
        </div>
    </section>
    <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
        <div class="px-5 py-4 border-b border-secondary/10"><p class="label-mono text-secondary">Documentos operativos</p><h3 class="text-xl font-display font-bold text-primary uppercase">Registro de albaranes</h3></div>
        <div class="overflow-x-auto"><table class="w-full text-sm"><thead class="bg-slate-50 text-left label-mono text-[10px] text-secondary"><tr><th class="px-5 py-3">Albarán</th><th class="px-5 py-3">Expedición / pedido</th><th class="px-5 py-3">Cliente</th><th class="px-5 py-3">Almacén</th><th class="px-5 py-3 text-right">Líneas</th><th class="px-5 py-3">Fecha</th></tr></thead><tbody>
        <?php if ($notes === []): ?><tr><td colspan="6" class="px-5 py-12 text-center text-secondary">Todavía no hay albaranes de venta generados.</td></tr><?php endif; ?>
        <?php foreach ($notes as $note): ?><tr class="border-t border-secondary/10"><td class="px-5 py-4"><p class="font-bold text-primary"><?php echo s((string) $note['delivery_note_number']); ?></p><a href="router.php?view=erp_log_env_albaranes&amp;action=erp_logistica_envios_download_delivery_note&amp;delivery_note_id=<?php echo (int) $note['id']; ?>" target="_blank" class="label-mono text-[10px] text-blue-700 mt-1 inline-block">DESCARGAR PDF</a></td><td class="px-5 py-4"><p class="font-semibold text-primary"><?php echo s((string) $note['shipment_number']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $note['order_number']); ?></p></td><td class="px-5 py-4 text-secondary"><?php echo s((string) ($note['client_name'] ?: 'Cliente')); ?></td><td class="px-5 py-4 text-secondary"><?php echo s((string) $note['warehouse_name']); ?></td><td class="px-5 py-4 text-right font-bold text-primary"><?php echo (int) ($note['lines_count'] ?? 0); ?></td><td class="px-5 py-4 text-secondary"><?php echo s((string) $note['issued_at']); ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
    <section class="rounded-[1.25rem] border border-secondary/10 bg-white p-5 md:p-6"><p class="label-mono text-secondary mb-1">Expediciones disponibles</p><h3 class="text-xl font-display font-bold text-primary uppercase mb-4">Generar albarán</h3><div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
        <?php foreach ($shipments as $shipment): ?><?php $shipmentId = (int) $shipment['id']; ?><div class="rounded-2xl border border-secondary/10 bg-slate-50/70 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4"><div><p class="font-bold text-primary"><?php echo s((string) $shipment['shipment_number']); ?> · <?php echo s((string) $shipment['order_number']); ?></p><p class="text-sm text-secondary mt-1"><?php echo s((string) ($shipment['client_name'] ?: 'Cliente')); ?> · <?php echo s(erp_shipping_status_label((string) $shipment['status'])); ?></p></div><?php if (isset($documented[$shipmentId])): ?><span class="label-mono text-[10px] text-emerald-700">YA DOCUMENTADA</span><?php else: ?><form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_create_delivery_note'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_create_delivery_note'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>"><input type="hidden" name="shipment_id" value="<?php echo $shipmentId; ?>"><button type="submit" class="px-4 h-10 rounded-xl bg-primary text-white label-mono text-[10px]">GENERAR ALBARÁN</button></form><?php endif; ?></div><?php endforeach; ?>
        <?php if ($shipments === []): ?><p class="text-sm text-secondary">Cuando una expedición se marque como enviada o entregada aparecerá aquí.</p><?php endif; ?>
    </div></section>
</div>
