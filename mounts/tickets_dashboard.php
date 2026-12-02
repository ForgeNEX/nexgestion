<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

$pendingTickets = 0;
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM mod_tickets WHERE status = 'open' OR status = 'answered_customer'");
    $pendingTickets = (int) ($stmt ? $stmt->fetchColumn() : 0);
} catch (Throwable) {
    $pendingTickets = 0;
}
?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Soporte / Leads</p>
    <button hx-get="router.php?view=tickets" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ir a Tickets</button>
</div>

<div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2 flex items-center justify-between">
    <span class="label-mono text-[9px] text-secondary">Tickets Pendientes</span>
    <span class="text-xl font-display font-bold <?php echo $pendingTickets > 0 ? 'text-amber-500' : 'text-emerald-500'; ?>">
        <?php echo $pendingTickets; ?>
    </span>
</div>
