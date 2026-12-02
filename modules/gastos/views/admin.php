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
try {
    $accountsStmt = $pdo->query('
        SELECT id, name, type, currency, opening_balance, current_balance, color, icon, is_active, sort_order
        FROM expenses_accounts
        ORDER BY sort_order ASC, name ASC
    ');
    $accounts = $accountsStmt ? $accountsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $categoriesStmt = $pdo->query('
        SELECT id, name, type, color, icon, is_system, is_active, sort_order
        FROM expenses_categories
        ORDER BY sort_order ASC, name ASC
    ');
    $categories = $categoriesStmt ? $categoriesStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar la administracion del modulo.';
    error_log('Error gastos admin: ' . $e->getMessage());
}
?>
<div class="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Configuracion guardada correctamente.</p>
        </div>
    <?php elseif (is_string($actionError) && $actionError !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <p class="label-mono text-secondary mb-1">Administracion del modulo</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Gastos · Admin</h2>
        </div>
        <button
            hx-get="router.php?view=gastos_panel"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"
        >Volver al panel</button>
    </div>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Nueva cuenta</h3>
        <form hx-post="router.php?view=gastos_admin&action=save_account" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <input type="hidden" name="account_id" value="0">
            <input type="text" name="name" required placeholder="Nombre de cuenta" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <select name="type" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="bank">Banco</option>
                <option value="cash">Efectivo</option>
                <option value="card">Tarjeta</option>
                <option value="savings">Ahorro</option>
                <option value="investment">Inversion</option>
                <option value="other">Otra</option>
            </select>
            <input type="text" name="currency" value="EUR" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="number" name="opening_balance" step="0.01" min="0" value="0.00" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="number" name="sort_order" min="1" max="9999" value="100" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="color" value="#3B82F6" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="icon" value="wallet" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-secondary/30">
                <span class="label-mono text-[10px] text-primary">Activa</span>
            </label>
            <div class="md:col-span-5 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Crear cuenta</button>
            </div>
        </form>
        <?php if (empty($accounts)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay cuentas registradas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($accounts as $account): ?>
                    <article class="border border-secondary/10 rounded-md p-3 bg-neutral/20">
                        <form hx-post="router.php?view=gastos_admin&action=save_account" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-6 gap-2 items-end">
                            <input type="hidden" name="account_id" value="<?php echo (int) ($account['id'] ?? 0); ?>">
                            <input type="text" name="name" required value="<?php echo s((string) ($account['name'] ?? '')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <select name="type" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                                <?php foreach (['bank' => 'Banco', 'cash' => 'Efectivo', 'card' => 'Tarjeta', 'savings' => 'Ahorro', 'investment' => 'Inversion', 'other' => 'Otra'] as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo ((string) ($account['type'] ?? 'bank') === $key) ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="currency" value="<?php echo s((string) ($account['currency'] ?? 'EUR')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="number" name="opening_balance" step="0.01" min="0" value="<?php echo s((string) ($account['opening_balance'] ?? '0')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="number" name="sort_order" min="1" max="9999" value="<?php echo (int) ($account['sort_order'] ?? 100); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <label class="flex items-center gap-2 bg-surface px-3 py-2 rounded-md border border-secondary/20">
                                <input type="checkbox" name="is_active" value="1" <?php echo (int) ($account['is_active'] ?? 0) === 1 ? 'checked' : ''; ?> class="rounded border-secondary/30">
                                <span class="label-mono text-[10px] text-primary">Activa</span>
                            </label>
                            <input type="text" name="color" value="<?php echo s((string) ($account['color'] ?? '#3B82F6')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="text" name="icon" value="<?php echo s((string) ($account['icon'] ?? 'wallet')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <div class="md:col-span-6 flex justify-end">
                                <button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary">Guardar cuenta</button>
                            </div>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Categorias</h3>
        <form hx-post="router.php?view=gastos_admin&action=save_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <input type="hidden" name="category_id" value="0">
            <input type="text" name="name" required placeholder="Nombre categoria" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <select name="type" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="gasto">Gasto</option>
                <option value="ingreso">Ingreso</option>
                <option value="transferencia">Transferencia</option>
                <option value="ambos">Ambos</option>
            </select>
            <input type="text" name="color" value="#6B7280" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="icon" value="tag" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="number" name="sort_order" min="1" max="9999" value="100" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-secondary/30">
                <span class="label-mono text-[10px] text-primary">Activa</span>
            </label>
            <div class="md:col-span-5 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Crear categoria</button>
            </div>
        </form>
        <?php if (empty($categories)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay categorias registradas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($categories as $category): ?>
                    <article class="border border-secondary/10 rounded-md p-3 bg-neutral/20">
                        <form hx-post="router.php?view=gastos_admin&action=save_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-6 gap-2 items-end">
                            <input type="hidden" name="category_id" value="<?php echo (int) ($category['id'] ?? 0); ?>">
                            <input type="text" name="name" required value="<?php echo s((string) ($category['name'] ?? '')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <select name="type" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                                <?php foreach (['gasto', 'ingreso', 'transferencia', 'ambos'] as $type): ?>
                                    <option value="<?php echo s($type); ?>" <?php echo ((string) ($category['type'] ?? 'gasto') === $type) ? 'selected' : ''; ?>><?php echo s(ucfirst($type)); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="color" value="<?php echo s((string) ($category['color'] ?? '#6B7280')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="text" name="icon" value="<?php echo s((string) ($category['icon'] ?? 'tag')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="number" name="sort_order" min="1" max="9999" value="<?php echo (int) ($category['sort_order'] ?? 100); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <label class="flex items-center gap-2 bg-surface px-3 py-2 rounded-md border border-secondary/20">
                                <input type="checkbox" name="is_active" value="1" <?php echo (int) ($category['is_active'] ?? 0) === 1 ? 'checked' : ''; ?> class="rounded border-secondary/30">
                                <span class="label-mono text-[10px] text-primary">Activa</span>
                            </label>
                            <div class="md:col-span-6 flex items-center justify-between">
                                <?php if ((int) ($category['is_system'] ?? 0) === 1): ?>
                                    <span class="label-mono text-[9px] text-secondary">Categoria del sistema</span>
                                <?php else: ?>
                                    <span></span>
                                <?php endif; ?>
                                <button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary">Guardar categoria</button>
                            </div>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
