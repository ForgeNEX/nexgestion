<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/views/admin.php
require_once __DIR__ . '/../../../db.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$warningDays = 30;
$categories = [];

try {
    $warningStmt = $pdo->query('SELECT warning_days FROM recurrent_service_settings ORDER BY id ASC LIMIT 1');
    $warningDays = (int) ($warningStmt ? $warningStmt->fetchColumn() : 30);
    if ($warningDays <= 0) {
        $warningDays = 30;
    }

    $catStmt = $pdo->query('
        SELECT id, name, renewal_days, is_active, sort_order
        FROM recurrent_service_categories
        ORDER BY sort_order ASC, name ASC
    ');
    $categories = $catStmt ? $catStmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar la administración de servicios.';
    error_log('Error servicios admin: ' . $e->getMessage());
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Configuración guardada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <p class="label-mono text-secondary mb-1">Configuración del módulo</p>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Servicios · Administración</h2>
        </div>
        <button
            hx-get="router.php?view=servicios_panel"
            hx-target="#main-content"
            class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"
        >Volver al panel</button>
    </div>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Avisos de vencimiento</h3>
        <form hx-post="router.php?view=servicios_admin&action=save_settings" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-col md:flex-row items-end gap-3">
            <div class="w-full md:w-72">
                <label class="label-mono text-[10px] text-secondary block mb-1">Días previos para alerta</label>
                <input type="number" name="warning_days" min="1" max="365" value="<?php echo (int) $warningDays; ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar</button>
        </form>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Categorías</h3>

        <form hx-post="router.php?view=servicios_admin&action=save_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input type="hidden" name="category_id" value="0">
            <input type="text" name="name" required placeholder="Nombre categoría" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="number" name="renewal_days" min="1" max="3650" value="365" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="number" name="sort_order" min="1" max="9999" value="100" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-secondary/30">
                <span class="label-mono text-[10px] text-primary">Activa</span>
            </label>
            <div class="md:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Crear categoría</button>
            </div>
        </form>

        <div class="space-y-3">
            <?php if (empty($categories)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin categorías.</p>
            <?php else: ?>
                <?php foreach ($categories as $category): ?>
                    <article class="border border-secondary/10 rounded-md p-3 bg-neutral/20">
                        <form hx-post="router.php?view=servicios_admin&action=save_category" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-2 items-end">
                            <input type="hidden" name="category_id" value="<?php echo (int) ($category['id'] ?? 0); ?>">
                            <input type="text" name="name" required value="<?php echo s((string) ($category['name'] ?? '')); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="number" name="renewal_days" min="1" max="3650" value="<?php echo (int) ($category['renewal_days'] ?? 365); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <input type="number" name="sort_order" min="1" max="9999" value="<?php echo (int) ($category['sort_order'] ?? 100); ?>" class="bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <label class="flex items-center gap-2 bg-surface px-3 py-2 rounded-md border border-secondary/20">
                                <input type="checkbox" name="is_active" value="1" <?php echo (int) ($category['is_active'] ?? 0) === 1 ? 'checked' : ''; ?> class="rounded border-secondary/30">
                                <span class="label-mono text-[10px] text-primary">Activa</span>
                            </label>
                            <div class="flex items-center justify-end gap-2 md:col-span-1">
                                <button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary">Guardar</button>
                            </div>
                        </form>
                        <div class="mt-2 flex justify-end">
                            <form hx-post="router.php?view=servicios_admin&action=delete_category" hx-target="#main-content" hx-swap="innerHTML" class="inline">
                                <input type="hidden" name="category_id" value="<?php echo (int) ($category['id'] ?? 0); ?>">
                                <button type="submit" class="px-3 py-2 rounded-md border border-red-500/30 label-mono text-[10px] text-red-700" hx-confirm="¿Eliminar categoría?">Eliminar</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>
