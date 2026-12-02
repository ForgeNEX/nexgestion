<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/views/inventory.php
require_once __DIR__ . '/../../../db.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$items = [];
try {
    $stmt = $pdo->query('SELECT * FROM mod_sat_inventory ORDER BY name ASC LIMIT 500');
    $items = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $actionError = 'Error al cargar el inventario.';
}

// Estadísticas de inventario
$totalValue = 0;
$lowStock = 0;
foreach ($items as $item) {
    $totalValue += $item['stock_quantity'] * $item['cost_price'];
    if ($item['stock_quantity'] <= $item['min_stock_alert']) $lowStock++;
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Inventario';
    $moduleHeroDescription = 'Gestión operativa de Inventario.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Inventario actualizado correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex gap-2">
            <button hx-get="router.php?view=sat_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:bg-neutral/50 transition-all inline-flex items-center">
                <i data-core-icon="wrench" class="w-4 h-4 mr-2"></i> Órdenes
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Total Referencias</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo count($items); ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Valor Stock (Costo)</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo number_format($totalValue, 2); ?> €</p>
        </article>
        <article class="bg-surface rounded-lg border <?php echo $lowStock > 0 ? 'border-amber-500/50 bg-amber-500/5' : 'border-secondary/10'; ?> p-4">
            <p class="label-mono text-[10px] <?php echo $lowStock > 0 ? 'text-amber-700' : 'text-secondary'; ?> mb-1">Avisos Stock Bajo</p>
            <p class="text-3xl font-display font-bold <?php echo $lowStock > 0 ? 'text-amber-600' : 'text-emerald-600'; ?>"><?php echo $lowStock; ?></p>
        </article>
    </div>

    <div x-data="{ modal: false, activeItem: {} }">
        <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20 flex justify-between items-center">
                <p class="label-mono text-[10px] text-secondary">Catálogo de recambios</p>
                <button @click="activeItem = {id:0, sku:'', name:'', description:'', stock_quantity:0, min_stock_alert:5, cost_price:0, sale_price:0}; modal = true;" class="px-4 py-1.5 rounded-md bg-tertiary text-white font-display font-bold text-xs uppercase tracking-tight shadow-xs hover:shadow-md transition-all">
                    + Nueva Pieza
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[800px]">
                    <thead>
                        <tr class="bg-neutral/40 border-b border-secondary/10">
                            <th class="px-6 py-4 label-mono text-secondary">SKU / Ref</th>
                            <th class="px-6 py-4 label-mono text-secondary">Artículo</th>
                            <th class="px-6 py-4 label-mono text-secondary text-right">Stock</th>
                            <th class="px-6 py-4 label-mono text-secondary text-right">Costo / Venta</th>
                            <th class="px-6 py-4 label-mono text-secondary text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($items)): ?>
                            <tr><td colspan="5" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay artículos en el inventario.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $item): 
                                $isLow = $item['stock_quantity'] <= $item['min_stock_alert'];
                                $stockColor = $isLow ? 'text-amber-600 font-bold' : 'text-primary';
                                $stockBg = $isLow ? 'bg-amber-500/10 border-amber-500/30' : 'bg-neutral border-secondary/10';
                            ?>
                                <tr class="hover:bg-neutral/20 transition-colors">
                                    <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s($item['sku'] ?: 'S/N'); ?></td>
                                    <td class="px-6 py-4">
                                        <p class="font-bold text-sm text-primary"><?php echo s($item['name']); ?></p>
                                        <p class="text-xs text-secondary truncate max-w-xs"><?php echo s($item['description']); ?></p>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <span class="inline-block px-2 py-1 rounded border <?php echo $stockBg; ?> <?php echo $stockColor; ?> text-sm min-w-[3rem] text-center">
                                            <?php echo (int) $item['stock_quantity']; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <p class="text-xs text-secondary"><?php echo number_format($item['cost_price'], 2); ?> €</p>
                                        <p class="font-bold text-sm text-tertiary"><?php echo number_format($item['sale_price'], 2); ?> €</p>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end gap-2">
                                            <button type="button" @click="activeItem = JSON.parse($el.dataset.item); modal = true;" data-item="<?php echo htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all">Editar</button>
                                            <form hx-post="router.php?view=sat_inventory&action=delete_item" hx-target="#main-content" class="inline" hx-confirm="¿Borrar este artículo del inventario?">
                                                <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                                                <button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px] hover:bg-red-500/10 transition-all">Eliminar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- MODAL ITEM -->
        <div x-show="modal" style="display: none;" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4">
            <div @click.away="modal = false" class="bg-surface rounded-xl shadow-2xl w-full max-w-lg border border-secondary/20 p-6">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="font-display font-bold text-xl text-primary" x-text="activeItem.id > 0 ? 'Editar Pieza/Artículo' : 'Nuevo Artículo'"></h3>
                    <button @click="modal = false" class="text-secondary hover:text-primary"><i data-core-icon="x" class="w-5 h-5"></i></button>
                </div>
                <form hx-post="router.php?view=sat_inventory&action=save_item" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
                    <input type="hidden" name="id" :value="activeItem.id">
                    
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Nombre de la pieza *</label>
                        <input type="text" name="name" x-model="activeItem.name" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">SKU / Referencia</label>
                            <input type="text" name="sku" x-model="activeItem.sku" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Alerta Stock Bajo</label>
                            <input type="number" name="min_stock_alert" x-model="activeItem.min_stock_alert" required min="0" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                    </div>

                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Stock Actual *</label>
                        <input type="number" name="stock_quantity" x-model="activeItem.stock_quantity" required class="w-full bg-indigo-50 px-3 py-2 rounded-md text-xl font-bold text-indigo-700 border border-indigo-200 outline-hidden">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Precio Coste (€)</label>
                            <input type="number" step="0.01" name="cost_price" x-model="activeItem.cost_price" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Precio Venta (€)</label>
                            <input type="number" step="0.01" name="sale_price" x-model="activeItem.sale_price" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden font-bold text-tertiary">
                        </div>
                    </div>

                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Descripción</label>
                        <textarea name="description" x-model="activeItem.description" rows="2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
                    </div>

                    <div class="flex justify-end pt-4 border-t border-secondary/10">
                        <button type="submit" class="px-6 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar Artículo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
