<?php
/**
 * Hook ERP en ficha de prospecto.
 */

require_once dirname(__DIR__) . '/lib.php';

/** @var PDO $pdo */

$prospectId = (int) ($module_mount_prospect_id ?? $leadId ?? 0);
$convertedClientId = (int) ($module_mount_client_id ?? 0);
if ($prospectId <= 0 || !isset($pdo) || !($pdo instanceof PDO)) {
    return;
}

$erpProspectHook = erp_sales_fetch_prospect_hook_data($pdo, $prospectId, $convertedClientId);
$clientHook = is_array($erpProspectHook['client_hook'] ?? null) ? $erpProspectHook['client_hook'] : null;
$summary = is_array($clientHook['summary'] ?? null) ? $clientHook['summary'] : [];
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4">
        <div>
            <p class="label-mono text-[10px] text-secondary mb-1">Hook transversal ERP</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight text-xl">Contexto ERP del prospecto</h3>
            <p class="text-sm text-secondary mt-2">Visibilidad comercial/logistica desde la ficha del prospecto sin salir del CRM.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button
                hx-get="router.php?view=erp_log_dashboard"
                hx-target="#main-content"
                hx-push-url="admin.php?view=erp_log_dashboard"
                class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
            >Dashboard ERP</button>
            <?php if ($convertedClientId > 0): ?>
                <button
                    hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $convertedClientId; ?>&tab=erp_logistica"
                    hx-target="#main-content"
                    hx-push-url="admin.php?view=clientes&modo=detalle&id=<?php echo (int) $convertedClientId; ?>&tab=erp_logistica"
                    class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all"
                >Abrir cliente ERP</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($convertedClientId <= 0 || $clientHook === null): ?>
        <div class="rounded-lg border border-amber-500/20 bg-amber-500/5 p-4">
            <p class="font-semibold text-primary">Todavia no hay cliente ERP vinculado.</p>
            <p class="text-sm text-secondary mt-2">Este prospecto aun no se ha convertido en cliente, asi que el ERP no tiene pedidos, devoluciones ni saldo de fidelizacion asociados.</p>
        </div>
    <?php else: ?>
        <div class="rounded-lg border border-secondary/10 bg-neutral/20 p-4">
            <p class="label-mono text-[10px] text-secondary uppercase">Cliente relacionado</p>
            <p class="font-semibold text-primary mt-2">Cliente #<?php echo (int) $convertedClientId; ?> vinculado a este prospecto</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
                <p class="label-mono text-[10px] text-secondary uppercase">Pedidos</p>
                <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['orders_count'] ?? 0); ?></p>
            </article>
            <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
                <p class="label-mono text-[10px] text-secondary uppercase">En cola</p>
                <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['open_orders_count'] ?? 0); ?></p>
            </article>
            <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
                <p class="label-mono text-[10px] text-secondary uppercase">Expediciones</p>
                <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['active_shipments_count'] ?? 0); ?></p>
            </article>
            <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 min-w-0">
                <p class="label-mono text-[10px] text-secondary uppercase">Puntos</p>
                <p class="text-2xl font-display font-bold text-primary mt-2"><?php echo (int) ($summary['loyalty_points'] ?? 0); ?></p>
            </article>
        </div>
    <?php endif; ?>
</section>
