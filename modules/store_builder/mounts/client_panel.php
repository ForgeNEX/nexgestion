<?php

require_once dirname(__DIR__) . '/lib/orders.php';

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$orders = [];
$totalOrders = 0;
$paidOrders = 0;
$totalVolumeCents = 0;

try {
    $orders = store_builder_fetch_orders_by_client($pdo, $clientId, 6);
} catch (Throwable $e) {
    $orders = [];
}

foreach ($orders as $order) {
    $totalOrders++;
    $totalVolumeCents += (int) ($order['amount_total_cents'] ?? 0);
    if (strtolower((string) ($order['status'] ?? '')) === 'paid') {
        $paidOrders++;
    }
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary">STORE BUILDER</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Pedidos tienda</h3>
        </div>
        <a href="admin.php?view=store_builder_orders" hx-get="router.php?view=store_builder_orders" hx-target="#main-content" hx-push-url="admin.php?view=store_builder_orders" class="label-mono text-[10px] text-tertiary border border-tertiary/30 px-3 py-2 rounded-md hover:bg-tertiary/10">Abrir bandeja</a>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <article class="rounded-xl border border-secondary/10 bg-neutral/30 px-4 py-3">
            <p class="label-mono text-[10px] text-secondary">TOTAL</p>
            <p class="text-lg font-bold text-primary mt-1"><?php echo (int) $totalOrders; ?></p>
        </article>
        <article class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">PAGADOS</p>
            <p class="text-lg font-bold text-emerald-800 mt-1"><?php echo (int) $paidOrders; ?></p>
        </article>
        <article class="rounded-xl border border-secondary/10 bg-neutral/30 px-4 py-3">
            <p class="label-mono text-[10px] text-secondary">VOLUMEN</p>
            <p class="text-lg font-bold text-primary mt-1"><?php echo number_format($totalVolumeCents / 100, 2, ',', '.'); ?> EUR</p>
        </article>
    </div>

    <?php if ($orders === []): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente todavía no tiene pedidos asociados a la tienda.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($orders as $order): ?>
                <?php $status = strtolower((string) ($order['status'] ?? 'pending')); ?>
                <article class="rounded-xl border border-secondary/10 bg-neutral/30 px-4 py-3 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-primary"><?php echo s((string) ($order['order_code'] ?? 'Pedido')); ?></p>
                        <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($order['created_at'] ?? '')); ?></p>
                        <p class="text-xs text-secondary mt-2">
                            <?php echo s((string) (($order['shipping_method_label'] ?? '') !== '' ? $order['shipping_method_label'] : ($order['shipping_method_code'] ?? ''))); ?>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                        <span class="inline-flex px-3 h-7 rounded-full items-center text-[11px] font-semibold border <?php echo $status === 'paid' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : ($status === 'failed' ? 'border-red-200 bg-red-50 text-red-700' : 'border-slate-200 bg-slate-100 text-slate-700'); ?>">
                            <?php echo s($status === 'paid' ? 'Pagado' : ($status === 'failed' ? 'Fallido' : 'Pendiente')); ?>
                        </span>
                        <span class="font-semibold text-primary"><?php echo number_format(((int) ($order['amount_total_cents'] ?? 0)) / 100, 2, ',', '.'); ?> EUR</span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
