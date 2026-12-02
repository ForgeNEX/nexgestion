<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$totalMovimientos = 0;
$ingresos = 0.0;
$gastos = 0.0;
$balance = 0.0;
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');

try {
    $stmt = $pdo->prepare('
        SELECT type, amount
        FROM expenses_transactions
        WHERE transaction_date >= :month_start
          AND transaction_date <= :month_end
    ');
    $stmt->execute([
        ':month_start' => $monthStart,
        ':month_end' => $monthEnd,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $totalMovimientos = count($rows);
    foreach ($rows as $row) {
        $amount = (float) ($row['amount'] ?? 0);
        if (($row['type'] ?? '') === 'ingreso') {
            $ingresos += $amount;
        } elseif (($row['type'] ?? '') === 'gasto') {
            $gastos += $amount;
        }
    }
    $balance = $ingresos - $gastos;
} catch (Throwable $e) {
    $totalMovimientos = 0;
}
?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Gestion de gastos</p>
    <button hx-get="router.php?view=gastos_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir modulo</button>
</div>
<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-emerald-700">Ingresos</p>
        <p class="text-xl font-display font-bold text-emerald-700"><?php echo number_format($ingresos, 2); ?></p>
    </div>
    <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-red-700">Gastos</p>
        <p class="text-xl font-display font-bold text-red-700"><?php echo number_format($gastos, 2); ?></p>
    </div>
</div>
<div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
    <p class="label-mono text-[9px] text-secondary">Balance (mes actual)</p>
    <p class="text-xl font-display font-bold <?php echo $balance >= 0 ? 'text-emerald-700' : 'text-red-700'; ?>"><?php echo number_format($balance, 2); ?></p>
    <p class="label-mono text-[9px] text-secondary mt-1">Movimientos: <?php echo (int) $totalMovimientos; ?> · <?php echo s($monthStart); ?> a <?php echo s($monthEnd); ?></p>
</div>
