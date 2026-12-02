<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$accounts = [];
$categories = [];
$clients = [];
$transactions = [];
$transactionFiles = [];

$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'account_id' => (int) ($_GET['account_id'] ?? 0),
    'category_id' => (int) ($_GET['category_id'] ?? 0),
    'client_id' => (int) ($_GET['client_id'] ?? 0),
    'type' => strtolower(trim((string) ($_GET['type'] ?? ''))),
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
];

$validTypes = ['ingreso', 'gasto', 'transferencia'];
if (!in_array($filters['type'], $validTypes, true)) {
    $filters['type'] = '';
}
if ($filters['date_from'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'])) {
    $filters['date_from'] = '';
}
if ($filters['date_to'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'])) {
    $filters['date_to'] = '';
}

$kpiIncome = 0.0;
$kpiExpense = 0.0;
$kpiBalance = 0.0;

try {
    $accountsStmt = $pdo->query('
        SELECT id, name, type, currency, opening_balance, current_balance, color, icon, is_active, sort_order
        FROM expenses_accounts
        ORDER BY is_active DESC, sort_order ASC, name ASC
    ');
    $accounts = $accountsStmt ? $accountsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $categoriesStmt = $pdo->query('
        SELECT id, name, type, color, icon, is_active, sort_order
        FROM expenses_categories
        ORDER BY is_active DESC, sort_order ASC, name ASC
    ');
    $categories = $categoriesStmt ? $categoriesStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $clientsStmt = $pdo->query('
        SELECT id, name
        FROM clients
        ORDER BY name ASC
        LIMIT 400
    ');
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $where = [];
    $params = [];
    if ($filters['q'] !== '') {
        $where[] = '(COALESCE(t.description, \'\') LIKE :q OR COALESCE(t.notes, \'\') LIKE :q OR COALESCE(t.reference_code, \'\') LIKE :q)';
        $params[':q'] = '%' . $filters['q'] . '%';
    }
    if ($filters['account_id'] > 0) {
        $where[] = '(t.account_id = :account_id OR t.destination_account_id = :account_id)';
        $params[':account_id'] = $filters['account_id'];
    }
    if ($filters['category_id'] > 0) {
        $where[] = 't.category_id = :category_id';
        $params[':category_id'] = $filters['category_id'];
    }
    if ($filters['client_id'] > 0) {
        $where[] = 't.client_id = :client_id';
        $params[':client_id'] = $filters['client_id'];
    }
    if ($filters['type'] !== '') {
        $where[] = 't.type = :type';
        $params[':type'] = $filters['type'];
    }
    if ($filters['date_from'] !== '') {
        $where[] = 't.transaction_date >= :date_from';
        $params[':date_from'] = $filters['date_from'];
    }
    if ($filters['date_to'] !== '') {
        $where[] = 't.transaction_date <= :date_to';
        $params[':date_to'] = $filters['date_to'];
    }

    $sql = '
        SELECT
            t.id,
            t.account_id,
            t.destination_account_id,
            t.category_id,
            t.client_id,
            t.type,
            t.amount,
            t.description,
            t.notes,
            t.transaction_date,
            t.transaction_time,
            t.reference_code,
            t.created_at,
            a.name AS account_name,
            da.name AS destination_account_name,
            c.name AS category_name,
            cl.name AS client_name,
            u.name AS created_by_name
        FROM expenses_transactions t
        INNER JOIN expenses_accounts a ON a.id = t.account_id
        LEFT JOIN expenses_accounts da ON da.id = t.destination_account_id
        LEFT JOIN expenses_categories c ON c.id = t.category_id
        LEFT JOIN clients cl ON cl.id = t.client_id
        LEFT JOIN users u ON u.id = t.created_by
    ';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY t.transaction_date DESC, t.id DESC LIMIT 250';

    $txStmt = $pdo->prepare($sql);
    $txStmt->execute($params);
    $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

    $txIds = [];
    foreach ($transactions as $row) {
        $txIds[] = (int) ($row['id'] ?? 0);
        $amount = (float) ($row['amount'] ?? 0);
        if (($row['type'] ?? '') === 'ingreso') {
            $kpiIncome += $amount;
        } elseif (($row['type'] ?? '') === 'gasto') {
            $kpiExpense += $amount;
        }
    }
    $kpiBalance = $kpiIncome - $kpiExpense;

    $txIds = array_values(array_unique(array_filter($txIds, static function (int $id): bool {
        return $id > 0;
    })));
    if ($txIds !== []) {
        $placeholders = implode(',', array_fill(0, count($txIds), '?'));
        $filesStmt = $pdo->prepare("
            SELECT id, transaction_id, original_name, mime_type, file_size, storage_path, created_at
            FROM expenses_transaction_files
            WHERE transaction_id IN ($placeholders)
            ORDER BY id DESC
        ");
        foreach ($txIds as $idx => $txId) {
            $filesStmt->bindValue($idx + 1, $txId, PDO::PARAM_INT);
        }
        $filesStmt->execute();
        $filesRows = $filesStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filesRows as $fileRow) {
            $txId = (int) ($fileRow['transaction_id'] ?? 0);
            if ($txId <= 0) {
                continue;
            }
            if (!isset($transactionFiles[$txId])) {
                $transactionFiles[$txId] = [];
            }
            $transactionFiles[$txId][] = $fileRow;
        }
    }
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar el panel de gastos.';
    error_log('Error gastos panel: ' . $e->getMessage());
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Gastos';
    $moduleHeroDescription = 'Gestión operativa de Gastos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operacion ejecutada correctamente.</p>
        </div>
    <?php elseif (is_string($actionError) && $actionError !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex flex-wrap gap-2">
            <button
                hx-get="router.php?view=gastos_admin"
                hx-target="#main-content"
                hx-swap="innerHTML"
                class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"
            >Ajustes del modulo</button>
        </div>
    </div>

    <div class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-3">
        <?php
        $expenseKpiCards = [
            ['id' => 'gastos_ingresos', 'label' => 'Ingresos', 'value' => number_format($kpiIncome, 2), 'tone' => 'success'],
            ['id' => 'gastos_gastos', 'label' => 'Gastos', 'value' => number_format($kpiExpense, 2), 'tone' => 'danger'],
            ['id' => 'gastos_balance', 'label' => 'Balance', 'value' => number_format($kpiBalance, 2), 'tone' => $kpiBalance >= 0 ? 'success' : 'danger'],
        ];
        foreach ($expenseKpiCards as $coreKpiCard):
            $coreKpiCard['surface'] = true;
            include __DIR__ . '/../../../views/partials/core_kpi_card.php';
        endforeach;
        unset($coreKpiCard, $expenseKpiCards);
        ?>
    </div>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Nuevo movimiento</h3>
        <form hx-post="router.php?view=gastos_panel&action=save_transaction" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3" id="gastos-form-tx">
            <select name="type" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="gasto">Gasto</option>
                <option value="ingreso">Ingreso</option>
                <option value="transferencia">Transferencia</option>
            </select>
            <select name="account_id" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Cuenta origen</option>
                <?php foreach ($accounts as $account): ?>
                    <?php if ((int) ($account['is_active'] ?? 0) !== 1) { continue; } ?>
                    <option value="<?php echo (int) ($account['id'] ?? 0); ?>"><?php echo s((string) ($account['name'] ?? 'Cuenta')); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="destination_account_id" data-transfer-field="1" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden hidden">
                <option value="">Cuenta destino</option>
                <?php foreach ($accounts as $account): ?>
                    <?php if ((int) ($account['is_active'] ?? 0) !== 1) { continue; } ?>
                    <option value="<?php echo (int) ($account['id'] ?? 0); ?>"><?php echo s((string) ($account['name'] ?? 'Cuenta')); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="category_id" data-category-field="1" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Categoria (opcional)</option>
                <?php foreach ($categories as $category): ?>
                    <?php if ((int) ($category['is_active'] ?? 0) !== 1) { continue; } ?>
                    <option value="<?php echo (int) ($category['id'] ?? 0); ?>"><?php echo s((string) ($category['name'] ?? 'Categoria')); ?> · <?php echo s((string) ($category['type'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" name="amount" min="0.01" step="0.01" required placeholder="Importe" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="transaction_date" value="<?php echo s(date('Y-m-d')); ?>" required data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="transaction_time" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Hora" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <select name="client_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Cliente (opcional)</option>
                <?php foreach ($clients as $client): ?>
                    <option value="<?php echo (int) ($client['id'] ?? 0); ?>"><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="reference_code" placeholder="Referencia (opcional)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="description" placeholder="Descripcion" class="md:col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <textarea name="notes" rows="2" placeholder="Notas (opcional)" class="md:col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
            <div class="md:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar movimiento</button>
            </div>
        </form>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Filtros</h3>
        <form hx-get="router.php?view=gastos_panel" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input type="text" name="q" value="<?php echo s($filters['q']); ?>" placeholder="Buscar descripcion, notas o referencia" class="md:col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <select name="type" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Tipo (todos)</option>
                <?php foreach ($validTypes as $type): ?>
                    <option value="<?php echo s($type); ?>" <?php echo $filters['type'] === $type ? 'selected' : ''; ?>><?php echo s(ucfirst($type)); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="account_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="0">Cuenta (todas)</option>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?php echo (int) ($account['id'] ?? 0); ?>" <?php echo $filters['account_id'] === (int) ($account['id'] ?? 0) ? 'selected' : ''; ?>>
                        <?php echo s((string) ($account['name'] ?? 'Cuenta')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="category_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="0">Categoria (todas)</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo (int) ($category['id'] ?? 0); ?>" <?php echo $filters['category_id'] === (int) ($category['id'] ?? 0) ? 'selected' : ''; ?>>
                        <?php echo s((string) ($category['name'] ?? 'Categoria')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="client_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="0">Cliente (todos)</option>
                <?php foreach ($clients as $client): ?>
                    <option value="<?php echo (int) ($client['id'] ?? 0); ?>" <?php echo $filters['client_id'] === (int) ($client['id'] ?? 0) ? 'selected' : ''; ?>>
                        <?php echo s((string) ($client['name'] ?? 'Cliente')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="date_from" value="<?php echo s($filters['date_from']); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="date_to" value="<?php echo s($filters['date_to']); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <div class="md:col-span-4 flex flex-wrap gap-2 justify-end">
                <button type="button" hx-get="router.php?view=gastos_panel" hx-target="#main-content" hx-swap="innerHTML" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary">Limpiar</button>
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Aplicar filtros</button>
            </div>
        </form>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20 flex items-center justify-between">
            <p class="label-mono text-[10px] text-secondary">Movimientos</p>
            <p class="label-mono text-[10px] text-secondary"><?php echo (int) count($transactions); ?> registros</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1100px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-4 py-3 label-mono text-secondary">Fecha</th>
                        <th class="px-4 py-3 label-mono text-secondary">Tipo</th>
                        <th class="px-4 py-3 label-mono text-secondary">Cuenta</th>
                        <th class="px-4 py-3 label-mono text-secondary">Detalle</th>
                        <th class="px-4 py-3 label-mono text-secondary">Importe</th>
                        <th class="px-4 py-3 label-mono text-secondary">Adjuntos</th>
                        <th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay movimientos con los filtros actuales.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $tx): ?>
                            <?php
                            $txId = (int) ($tx['id'] ?? 0);
                            $type = (string) ($tx['type'] ?? '');
                            $typeClass = 'text-secondary';
                            if ($type === 'ingreso') {
                                $typeClass = 'text-emerald-700';
                            } elseif ($type === 'gasto') {
                                $typeClass = 'text-red-700';
                            } elseif ($type === 'transferencia') {
                                $typeClass = 'text-blue-700';
                            }
                            $files = $transactionFiles[$txId] ?? [];
                            ?>
                            <tr>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary">
                                    <?php echo s((string) ($tx['transaction_date'] ?? '')); ?>
                                    <?php if ((string) ($tx['transaction_time'] ?? '') !== ''): ?>
                                        <div><?php echo s((string) ($tx['transaction_time'] ?? '')); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] <?php echo s($typeClass); ?>">
                                        <?php echo s($type); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs text-primary">
                                    <p class="font-semibold"><?php echo s((string) ($tx['account_name'] ?? 'Cuenta')); ?></p>
                                    <?php if ((string) ($tx['destination_account_name'] ?? '') !== ''): ?>
                                        <p class="label-mono text-[9px] text-secondary">→ <?php echo s((string) ($tx['destination_account_name'] ?? '')); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-xs text-primary">
                                    <p class="font-semibold"><?php echo s((string) (($tx['description'] ?? '') !== '' ? $tx['description'] : 'Sin descripcion')); ?></p>
                                    <p class="label-mono text-[9px] text-secondary">
                                        <?php if ((string) ($tx['category_name'] ?? '') !== ''): ?><?php echo s((string) $tx['category_name']); ?><?php endif; ?>
                                        <?php if ((string) ($tx['client_name'] ?? '') !== ''): ?> · <?php echo s((string) $tx['client_name']); ?><?php endif; ?>
                                        <?php if ((string) ($tx['reference_code'] ?? '') !== ''): ?> · Ref: <?php echo s((string) $tx['reference_code']); ?><?php endif; ?>
                                    </p>
                                    <?php if ((string) ($tx['notes'] ?? '') !== ''): ?>
                                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) $tx['notes']); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-display font-bold <?php echo $type === 'gasto' ? 'text-red-700' : 'text-emerald-700'; ?>">
                                        <?php echo number_format((float) ($tx['amount'] ?? 0), 2); ?>
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="space-y-2">
                                        <form
                                            hx-post="router.php?view=gastos_panel&action=upload_transaction_file"
                                            hx-target="#main-content"
                                            hx-swap="innerHTML"
                                            hx-encoding="multipart/form-data"
                                            class="flex items-center gap-2"
                                        >
                                            <input type="hidden" name="transaction_id" value="<?php echo $txId; ?>">
                                            <input type="file" name="attachment" required class="label-mono text-[9px] text-secondary max-w-[210px]">
                                            <button type="submit" class="px-2 py-1 rounded border border-secondary/20 label-mono text-[9px] text-secondary hover:text-primary">Subir</button>
                                        </form>
                                        <?php if (!empty($files)): ?>
                                            <ul class="space-y-1">
                                                <?php foreach ($files as $file): ?>
                                                    <li class="flex items-center justify-between gap-2 border border-secondary/10 rounded px-2 py-1">
                                                        <span class="label-mono text-[9px] text-secondary truncate max-w-[160px]"><?php echo s((string) ($file['original_name'] ?? 'Adjunto')); ?></span>
                                                        <form hx-post="router.php?view=gastos_panel&action=remove_transaction_file" hx-target="#main-content" hx-swap="innerHTML">
                                                            <input type="hidden" name="file_id" value="<?php echo (int) ($file['id'] ?? 0); ?>">
                                                            <button type="submit" class="px-2 py-1 rounded border border-red-500/30 label-mono text-[9px] text-red-700">Quitar</button>
                                                        </form>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form hx-post="router.php?view=gastos_panel&action=delete_transaction" hx-target="#main-content" hx-swap="innerHTML" class="inline">
                                        <input type="hidden" name="transaction_id" value="<?php echo $txId; ?>">
                                        <button type="submit" class="px-3 py-1 rounded border border-red-500/30 label-mono text-[9px] text-red-700" hx-confirm="¿Eliminar movimiento y sus adjuntos?">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<script>
(() => {
    const form = document.getElementById('gastos-form-tx');
    if (!form) return;
    const typeSelect = form.querySelector('select[name="type"]');
    const transferField = form.querySelector('[data-transfer-field="1"]');
    const categoryField = form.querySelector('[data-category-field="1"]');
    if (!typeSelect || !transferField || !categoryField) return;

    const refreshType = () => {
        const isTransfer = typeSelect.value === 'transferencia';
        transferField.classList.toggle('hidden', !isTransfer);
        transferField.required = isTransfer;
        categoryField.classList.toggle('hidden', isTransfer);
        if (isTransfer) {
            categoryField.value = '';
            categoryField.required = false;
        } else {
            transferField.value = '';
            transferField.required = false;
        }
    };

    typeSelect.addEventListener('change', refreshType);
    refreshType();
})();
</script>
