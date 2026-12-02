<?php
declare(strict_types=1);

$itKpi = [
    'clients_with_services' => 0,
    'active_services' => 0,
    'next_7_days' => 0,
    'quick_access_total' => 0,
];

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $itKpi['clients_with_services'] = (int) ($pdo->query('SELECT COUNT(DISTINCT client_id) FROM mod_it_client_services')->fetchColumn() ?: 0);
    $itKpi['active_services'] = (int) ($pdo->query("SELECT COUNT(*) FROM mod_it_client_services WHERE status = 'activo'")->fetchColumn() ?: 0);
    if ($driver === 'sqlite') {
        $itKpi['next_7_days'] = (int) ($pdo->query("SELECT COUNT(*) FROM mod_it_client_services WHERE next_charge_at IS NOT NULL AND date(next_charge_at) BETWEEN date('now') AND date('now', '+7 day')")->fetchColumn() ?: 0);
    } else {
        $itKpi['next_7_days'] = (int) ($pdo->query("SELECT COUNT(*) FROM mod_it_client_services WHERE next_charge_at IS NOT NULL AND next_charge_at BETWEEN CURRENT_DATE() AND DATE_ADD(CURRENT_DATE(), INTERVAL 7 DAY)")->fetchColumn() ?: 0);
    }
    $itKpi['quick_access_total'] = (int) ($pdo->query('SELECT COUNT(*) FROM mod_it_quick_access WHERE is_active = 1')->fetchColumn() ?: 0);
} catch (Throwable) {
    $itKpi = [
        'clients_with_services' => 0,
        'active_services' => 0,
        'next_7_days' => 0,
        'quick_access_total' => 0,
    ];
}
?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Informatica TI</p>
    <button hx-get="router.php?view=it_servicios" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir módulo</button>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-2">
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Clientes con servicios</p>
        <p class="text-lg font-display font-bold text-primary"><?php echo $itKpi['clients_with_services']; ?></p>
    </div>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Servicios activos</p>
        <p class="text-lg font-display font-bold text-primary"><?php echo $itKpi['active_services']; ?></p>
    </div>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Cobros próximos (7d)</p>
        <p class="text-lg font-display font-bold text-amber-700"><?php echo $itKpi['next_7_days']; ?></p>
    </div>
    <div class="rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Accesos activos</p>
        <p class="text-lg font-display font-bold text-primary"><?php echo $itKpi['quick_access_total']; ?></p>
    </div>
</div>
