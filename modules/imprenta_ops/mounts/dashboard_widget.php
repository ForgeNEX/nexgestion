<?php
$jobCount = 0;
$machineCount = 0;

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmtJobs = $pdo->query('SELECT COUNT(*) FROM mod_print_jobs');
        $jobCount = $stmtJobs ? (int) $stmtJobs->fetchColumn() : 0;
        $stmtMachines = $pdo->query('SELECT COUNT(*) FROM mod_print_machines');
        $machineCount = $stmtMachines ? (int) $stmtMachines->fetchColumn() : 0;
    }
} catch (Throwable $e) {
    $jobCount = 0;
    $machineCount = 0;
}
?>
<a href="router.php?view=imprenta_ops_trabajos" hx-get="router.php?view=imprenta_ops_trabajos" hx-target="#main-content" class="block rounded-lg border border-secondary/15 bg-surface p-4 space-y-2 transition hover:border-tertiary/30 hover:bg-neutral/20">
    <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-secondary">Imprenta Ops</p>
    <div class="flex items-end justify-between gap-3">
        <div>
            <p class="text-2xl font-display font-bold text-primary"><?php echo (int) $jobCount; ?></p>
            <p class="text-sm text-secondary">Trabajos técnicos</p>
        </div>
        <div class="text-right">
            <p class="text-sm font-semibold text-primary"><?php echo (int) $machineCount; ?></p>
            <p class="label-mono text-[10px] text-secondary uppercase">Máquinas</p>
        </div>
    </div>
</a>
