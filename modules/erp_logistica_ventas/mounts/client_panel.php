<?php
/**
 * Hook ERP en ficha de cliente.
 */

require_once dirname(__DIR__) . '/lib.php';

/** @var PDO $pdo */

$clientId = (int) ($module_mount_client_id ?? $clientId ?? 0);
if ($clientId <= 0 || !isset($pdo) || !($pdo instanceof PDO)) {
    return;
}

$erpHook = erp_sales_fetch_client_hook_data($pdo, $clientId);
$summary = (array) ($erpHook['summary'] ?? []);
$recentOrders = (array) ($erpHook['recent_orders'] ?? []);
$recentReturns = (array) ($erpHook['recent_returns'] ?? []);
$loyalty = is_array($erpHook['loyalty_account'] ?? null) ? $erpHook['loyalty_account'] : null;
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-5">
    <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4">
        <div>
            <p class="label-mono text-[10px] text-secondary mb-1">Hook transversal ERP</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight text-xl">Ventas y operacion del cliente</h3>
            <p class="text-sm text-secondary mt-2">Pedidos, devoluciones, expediciones y saldo de fidelizacion visibles desde la ficha CRM.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button
                hx-get="router.php?view=erp_log_dashboard"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_dashboard"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Dashboard ERP</button>
            <button
                hx-get="router.php?view=erp_log_ventas_pedidos&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_ventas_pedidos&client_id=<?php echo (int) $clientId; ?>"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Pedidos</button>
            <button
                hx-get="router.php?view=erp_log_ventas_devoluciones&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_ventas_devoluciones&client_id=<?php echo (int) $clientId; ?>"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Devoluciones</button>
            <button
                hx-get="router.php?view=erp_log_ventas_fidelizacion&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_ventas_fidelizacion&client_id=<?php echo (int) $clientId; ?>"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Fidelizacion</button>
            <button
                hx-get="router.php?view=erp_log_env_procesar&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_env_procesar&client_id=<?php echo (int) $clientId; ?>"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Procesar envios</button>
            <button
                hx-get="router.php?view=erp_log_env_trazabilidad&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_env_trazabilidad&client_id=<?php echo (int) $clientId; ?>"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Trazabilidad</button>
            <button
                hx-get="router.php?view=erp_log_env_garantias&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_env_garantias&client_id=<?php echo (int) $clientId; ?>"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Garantias</button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
            <p class="label-mono text-[10px] text-secondary uppercase">Pedidos</p>
            <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['orders_count'] ?? 0); ?></p>
            <p class="text-xs text-secondary mt-1"><?php echo s(number_format((float) ($summary['orders_amount'] ?? 0), 2, ',', '.')); ?> EUR acumulados</p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
            <p class="label-mono text-[10px] text-secondary uppercase">En cola</p>
            <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['open_orders_count'] ?? 0); ?></p>
            <p class="text-xs text-secondary mt-1">Borrador, confirmado o preparado</p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
            <p class="label-mono text-[10px] text-secondary uppercase">Expediciones activas</p>
            <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['active_shipments_count'] ?? 0); ?></p>
            <p class="text-xs text-secondary mt-1">Salidas pendientes de cierre</p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
            <p class="label-mono text-[10px] text-secondary uppercase">Fidelizacion</p>
            <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['loyalty_points'] ?? 0); ?></p>
            <p class="text-xs text-secondary mt-1"><?php echo (int) ($summary['open_returns_count'] ?? 0); ?> devoluciones abiertas</p>
        </article>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <article class="rounded-lg border border-secondary/10 bg-neutral/20 overflow-hidden">
            <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Ultimos pedidos</h4>
                <span class="label-mono text-[10px] text-secondary"><?php echo count($recentOrders); ?> visibles</span>
            </div>
            <?php if ($recentOrders === []): ?>
                <div class="p-4">
                    <p class="label-mono text-[10px] text-secondary">No hay pedidos ERP para este cliente todavia.</p>
                </div>
            <?php else: ?>
                <div class="divide-y divide-secondary/10">
                    <?php foreach ($recentOrders as $row): ?>
                        <div class="px-4 py-3 flex flex-col md:flex-row md:items-center md:justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-semibold text-primary truncate"><?php echo s((string) ($row['order_number'] ?? 'Pedido')); ?></p>
                                <p class="label-mono text-[10px] text-secondary mt-1">
                                    <?php echo s((string) ($row['warehouse_name'] ?? 'Sin almacen')); ?> · lineas: <?php echo (int) ($row['lines_count'] ?? 0); ?> · <?php echo s((string) ($row['created_at'] ?? '')); ?>
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] bg-sky-500/10 text-sky-700 uppercase"><?php echo s((string) ($row['status'] ?? 'draft')); ?></span>
                                <span class="font-semibold text-primary"><?php echo s(number_format((float) ($row['total_amount'] ?? 0), 2, ',', '.')); ?> EUR</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>

        <article class="rounded-lg border border-secondary/10 bg-neutral/20 overflow-hidden">
            <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-2">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Devoluciones y cuenta</h4>
                <span class="label-mono text-[10px] text-secondary"><?php echo $loyalty ? 'Cuenta activa' : 'Sin cuenta'; ?></span>
            </div>
            <div class="p-4 space-y-4">
                <?php if ($loyalty): ?>
                    <div class="rounded-md border border-secondary/10 bg-surface px-3 py-3">
                        <p class="label-mono text-[10px] text-secondary uppercase">Saldo fidelizacion</p>
                        <p class="text-xl font-display font-bold text-primary mt-2"><?php echo (int) ($loyalty['points_balance'] ?? 0); ?> puntos</p>
                    </div>
                <?php endif; ?>

                <?php if ($recentReturns === []): ?>
                    <p class="label-mono text-[10px] text-secondary">No hay devoluciones registradas para este cliente.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($recentReturns as $row): ?>
                            <div class="rounded-md border border-secondary/10 bg-surface px-3 py-3 flex flex-col md:flex-row md:items-center md:justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-primary truncate"><?php echo s((string) ($row['return_number'] ?? 'Devolucion')); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1">
                                        <?php echo s((string) ($row['reason_code'] ?? 'general')); ?> · líneas: <?php echo (int) ($row['lines_count'] ?? 0); ?> · <?php echo s((string) ($row['created_at'] ?? '')); ?>
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] bg-amber-500/10 text-amber-700 uppercase"><?php echo s((string) ($row['status'] ?? 'requested')); ?></span>
                                    <span class="font-semibold text-primary"><?php echo s(number_format((float) ($row['total_amount'] ?? 0), 2, ',', '.')); ?> EUR</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </article>
    </div>
</section>
