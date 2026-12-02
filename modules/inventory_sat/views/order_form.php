<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/views/order_form.php
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_GET['id'] ?? 0);
$order = [
    'id' => 0, 'client_id' => 0, 'device_type' => '', 'device_brand' => '', 'device_model' => '',
    'device_sn' => '', 'reported_issue' => '', 'technical_notes' => '', 'status' => 'received',
    'labor_cost' => 0.00, 'estimated_delivery' => ''
];
$clients = [];
$parts = [];
$inventory = [];

try {
    $stmtC = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500');
    $clients = $stmtC ? $stmtC->fetchAll(PDO::FETCH_ASSOC) : [];

    // Obtener inventario para el desplegable (solo items con stock)
    $stmtI = $pdo->query('SELECT id, name, sku, stock_quantity, sale_price FROM mod_sat_inventory WHERE stock_quantity > 0 ORDER BY name ASC');
    $inventory = $stmtI ? $stmtI->fetchAll(PDO::FETCH_ASSOC) : [];

    if ($id > 0) {
        $stmtO = $pdo->prepare('SELECT * FROM mod_sat_orders WHERE id = ?');
        $stmtO->execute([$id]);
        $row = $stmtO->fetch(PDO::FETCH_ASSOC);
        if ($row) $order = $row;

        // Obtener piezas asignadas a esta orden
        $stmtP = $pdo->prepare('
            SELECT op.*, i.name as item_name, i.sku as item_sku 
            FROM mod_sat_order_parts op
            JOIN mod_sat_inventory i ON op.inventory_id = i.id
            WHERE op.order_id = ?
        ');
        $stmtP->execute([$id]);
        $parts = $stmtP->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    echo '<div class="p-6 text-red-500">Error al cargar datos de la reparación.</div>';
    return;
}

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$partsTotal = 0;
foreach ($parts as $p) {
    $partsTotal += ($p['quantity'] * $p['unit_price']);
}
$grandTotal = $partsTotal + $order['labor_cost'];
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    
    <div class="flex items-center gap-3">
        <button hx-get="router.php?view=sat_panel" hx-target="#main-content" class="text-secondary hover:text-primary"><i data-core-icon="arrow-left" class="w-4 h-4"></i> Volver</button>
        <div>
            <p class="label-mono text-secondary mb-1">Taller y SAT</p>
            <h2 class="text-2xl font-display font-bold tracking-tight text-primary uppercase">
                <?php echo $id > 0 ? 'Orden #' . str_pad($id, 5, '0', STR_PAD_LEFT) : 'Nueva Reparación'; ?>
            </h2>
        </div>
    </div>

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Cambios guardados correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- COLUMNA PRINCIPAL: Datos del Equipo y Diagnóstico -->
        <div class="lg:col-span-2 space-y-6">
            <form hx-post="router.php?view=sat_order_form&action=save_order" hx-target="#main-content" hx-swap="innerHTML" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-6">
                <input type="hidden" name="id" value="<?php echo $id; ?>">

                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight border-b border-secondary/10 pb-2 mb-4">1. Recepción y Equipo</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Cliente / Propietario *</label>
                            <select name="client_id" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                                <option value="">Seleccionar cliente...</option>
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?php echo $client['id']; ?>" <?php echo $order['client_id'] == $client['id'] ? 'selected' : ''; ?>><?php echo s($client['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Tipo de Equipo *</label>
                            <input type="text" name="device_type" required value="<?php echo s($order['device_type']); ?>" placeholder="Ej: Portátil, Smartphone, Coche..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Marca</label>
                            <input type="text" name="device_brand" value="<?php echo s($order['device_brand']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Modelo</label>
                            <input type="text" name="device_model" value="<?php echo s($order['device_model']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">S/N o Matrícula</label>
                            <input type="text" name="device_sn" value="<?php echo s($order['device_sn']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden font-mono">
                        </div>
                    </div>
                </div>

                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight border-b border-secondary/10 pb-2 mb-4">2. Diagnóstico del Taller</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Problema Reportado (Lo que dice el cliente) *</label>
                            <textarea name="reported_issue" required rows="2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"><?php echo s($order['reported_issue']); ?></textarea>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Notas Técnicas (Diagnóstico del profesional)</label>
                            <textarea name="technical_notes" rows="4" class="w-full bg-indigo-50/30 px-3 py-2 rounded-md text-sm border border-indigo-100 focus:border-indigo-300 outline-hidden resize-none"><?php echo s($order['technical_notes']); ?></textarea>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight border-b border-secondary/10 pb-2 mb-4">3. Estado y Mano de Obra</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-neutral/40 p-4 rounded-lg border border-secondary/10">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Estado de Reparación</label>
                            <select name="status" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden font-bold">
                                <option value="received" <?php echo $order['status'] === 'received' ? 'selected' : ''; ?>>Recibido</option>
                                <option value="budgeting" <?php echo $order['status'] === 'budgeting' ? 'selected' : ''; ?>>En Presupuesto</option>
                                <option value="waiting_parts" <?php echo $order['status'] === 'waiting_parts' ? 'selected' : ''; ?>>Esperando Piezas</option>
                                <option value="repairing" <?php echo $order['status'] === 'repairing' ? 'selected' : ''; ?>>Reparando</option>
                                <option value="finished" <?php echo $order['status'] === 'finished' ? 'selected' : ''; ?>>Terminado</option>
                                <option value="delivered" <?php echo $order['status'] === 'delivered' ? 'selected' : ''; ?>>Entregado</option>
                                <option value="cancelled" <?php echo $order['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelado</option>
                            </select>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Mano de Obra (€)</label>
                            <input type="number" step="0.01" name="labor_cost" value="<?php echo number_format((float)$order['labor_cost'], 2, '.', ''); ?>" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden font-bold text-tertiary">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">F. Entrega Estimada</label>
                            <input type="text" name="estimated_delivery" value="<?php echo s($order['estimated_delivery']); ?>" data-core-datepicker data-core-datepicker-placeholder="Entrega estimada" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        </div>
                    </div>
                </div>

                <div class="flex justify-between items-center pt-4 border-t border-secondary/10">
                    <?php if ($id > 0): ?>
                        <button type="button" hx-post="router.php?view=sat_panel&action=delete_order" hx-vals='{"redirect_to_panel": 1, "id": <?php echo $id; ?>}' hx-confirm="¿Borrar esta orden? El stock de las piezas volverá al inventario." class="px-4 py-2 text-red-600 hover:bg-red-50 text-sm font-bold rounded">Eliminar Ficha</button>
                    <?php else: ?>
                        <div></div>
                    <?php endif; ?>
                    <button type="submit" class="px-6 py-2 rounded-md bg-primary text-surface font-display font-bold text-sm uppercase tracking-tight shadow-md hover:shadow-lg transition-all">Guardar Ficha Técnica</button>
                </div>
            </form>
        </div>

        <!-- COLUMNA LATERAL: Piezas y Presupuesto (Solo visible si ya está creada) -->
        <div class="lg:col-span-1 space-y-6">
            <?php if ($id === 0): ?>
                <div class="bg-amber-500/10 border border-amber-500/30 rounded-lg p-6 text-center h-full flex flex-col justify-center">
                    <p class="text-amber-500 mb-2"><i data-core-icon="boxes" class="w-7 h-7"></i></p>
                    <h3 class="font-display font-bold text-amber-700 uppercase tracking-tight mb-2">Piezas y Recambios</h3>
                    <p class="label-mono text-[10px] text-amber-600/80">Guarda primero la ficha técnica a la izquierda para poder asignarle piezas del inventario a esta reparación.</p>
                </div>
            <?php else: ?>
                <section class="bg-surface rounded-lg border border-secondary/10 p-5 flex flex-col h-full">
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight border-b border-secondary/10 pb-2 mb-4">Piezas Asignadas</h3>
                    
                    <?php if (empty($inventory)): ?>
                        <div class="bg-neutral/50 p-3 text-center rounded text-xs text-secondary mb-4">No hay piezas en stock en tu inventario.</div>
                    <?php else: ?>
                        <form hx-post="router.php?view=sat_order_form&action=add_order_part" hx-target="#main-content" class="flex gap-2 mb-4">
                            <input type="hidden" name="order_id" value="<?php echo $id; ?>">
                            <select name="inventory_id" required class="flex-1 bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20 outline-hidden">
                                <option value="">Añadir pieza al parte...</option>
                                <?php foreach ($inventory as $inv): ?>
                                    <option value="<?php echo $inv['id']; ?>">
                                        <?php echo s($inv['name']); ?> (<?php echo $inv['stock_quantity']; ?> disp) - <?php echo $inv['sale_price']; ?>€
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" name="quantity" value="1" min="1" required class="w-14 bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20 text-center outline-hidden" title="Cantidad">
                            <button type="submit" class="bg-tertiary text-white px-3 rounded-xs font-bold text-xs"><i data-core-icon="plus" class="w-4 h-4"></i></button>
                        </form>
                    <?php endif; ?>

                    <div class="flex-1 overflow-y-auto pr-2 custom-scrollbar mb-4 border-t border-secondary/10 pt-4 space-y-2">
                        <?php if (empty($parts)): ?>
                            <p class="label-mono text-[9px] text-secondary text-center">No se ha utilizado ninguna pieza.</p>
                        <?php else: ?>
                            <?php foreach ($parts as $p): ?>
                                <div class="bg-neutral/40 border border-secondary/10 p-2 rounded flex justify-between items-center">
                                    <div>
                                        <p class="text-xs font-bold text-primary"><?php echo (int)$p['quantity']; ?>x <?php echo s($p['item_name']); ?></p>
                                        <p class="label-mono text-[8px] text-secondary"><?php echo s($p['item_sku'] ?: 'Sin SKU'); ?> | <?php echo number_format($p['unit_price'], 2); ?> €/u</p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <span class="font-mono font-bold text-xs text-primary"><?php echo number_format($p['quantity'] * $p['unit_price'], 2); ?> €</span>
                                        <form hx-post="router.php?view=sat_order_form&action=delete_order_part" hx-target="#main-content" class="inline">
                                            <input type="hidden" name="order_id" value="<?php echo $id; ?>">
                                            <input type="hidden" name="part_id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="text-red-500 hover:text-red-700 transition-colors"><i data-core-icon="circle-minus" class="w-4 h-4"></i></button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Presupuesto / Total Box -->
                    <div class="bg-slate-900 rounded-xl p-4 text-white shadow-lg mt-auto">
                        <p class="text-xs text-slate-400 font-bold uppercase tracking-widest mb-3">Presupuesto Actual</p>
                        <div class="flex justify-between items-center mb-1">
                            <span class="text-sm text-slate-300">Mano de Obra</span>
                            <span class="text-sm font-mono"><?php echo number_format($order['labor_cost'], 2); ?> €</span>
                        </div>
                        <div class="flex justify-between items-center mb-3 pb-3 border-b border-slate-700">
                            <span class="text-sm text-slate-300">Piezas y Recambios</span>
                            <span class="text-sm font-mono"><?php echo number_format($partsTotal, 2); ?> €</span>
                        </div>
                        <div class="flex justify-between items-end">
                            <span class="text-sm font-bold text-slate-100">TOTAL</span>
                            <span class="text-3xl font-display font-bold text-emerald-400"><?php echo number_format($grandTotal, 2); ?> €</span>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
