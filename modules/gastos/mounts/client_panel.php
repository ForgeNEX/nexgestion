<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$totalIncome = 0.0;
$totalExpense = 0.0;
$rows = [];

if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare('
            SELECT
                t.id,
                t.type,
                t.amount,
                t.description,
                t.transaction_date,
                a.name AS account_name,
                c.name AS category_name
            FROM expenses_transactions t
            INNER JOIN expenses_accounts a ON a.id = t.account_id
            LEFT JOIN expenses_categories c ON c.id = t.category_id
            WHERE t.client_id = :client_id
            ORDER BY t.transaction_date DESC, t.id DESC
            LIMIT 40
        ');
        $stmt->execute([':client_id' => $clientId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $amount = (float) ($row['amount'] ?? 0);
            if (($row['type'] ?? '') === 'ingreso') {
                $totalIncome += $amount;
            } elseif (($row['type'] ?? '') === 'gasto') {
                $totalExpense += $amount;
            }
        }
    } catch (Throwable $e) {
        $rows = [];
    }
}

$clientBalance = $totalIncome - $totalExpense;
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Gastos del cliente</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Panel financiero</h3>
        </div>
        <button hx-get="router.php?view=gastos_panel&client_id=<?php echo (int) $clientId; ?>" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Gestionar en modulo</button>
    </div>

    <?php if ($clientId <= 0): ?>
        <p class="label-mono text-[10px] text-secondary">Cliente invalido para el modulo de gastos.</p>
    <?php elseif (empty($rows)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene movimientos financieros vinculados.</p>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
            <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
                <p class="label-mono text-[9px] text-emerald-700">Ingresos</p>
                <p class="text-lg font-display font-bold text-emerald-700"><?php echo number_format($totalIncome, 2); ?></p>
            </div>
            <div class="rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2">
                <p class="label-mono text-[9px] text-red-700">Gastos</p>
                <p class="text-lg font-display font-bold text-red-700"><?php echo number_format($totalExpense, 2); ?></p>
            </div>
            <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
                <p class="label-mono text-[9px] text-secondary">Balance</p>
                <p class="text-lg font-display font-bold <?php echo $clientBalance >= 0 ? 'text-emerald-700' : 'text-red-700'; ?>"><?php echo number_format($clientBalance, 2); ?></p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[720px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-3 py-2 label-mono text-secondary">Fecha</th>
                        <th class="px-3 py-2 label-mono text-secondary">Tipo</th>
                        <th class="px-3 py-2 label-mono text-secondary">Cuenta</th>
                        <th class="px-3 py-2 label-mono text-secondary">Detalle</th>
                        <th class="px-3 py-2 label-mono text-secondary text-right">Importe</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $type = (string) ($row['type'] ?? '');
                        $amountClass = $type === 'gasto' ? 'text-red-700' : 'text-emerald-700';
                        ?>
                        <tr>
                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['transaction_date'] ?? '')); ?></td>
                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s($type); ?></td>
                            <td class="px-3 py-2 text-xs text-primary"><?php echo s((string) ($row['account_name'] ?? 'Cuenta')); ?></td>
                            <td class="px-3 py-2 text-xs text-primary">
                                <?php echo s((string) (($row['description'] ?? '') !== '' ? $row['description'] : 'Sin descripcion')); ?>
                                <?php if ((string) ($row['category_name'] ?? '') !== ''): ?>
                                    <div class="label-mono text-[9px] text-secondary"><?php echo s((string) $row['category_name']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-3 py-2 text-right font-display font-bold <?php echo s($amountClass); ?>">
                                <?php echo number_format((float) ($row['amount'] ?? 0), 2); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
