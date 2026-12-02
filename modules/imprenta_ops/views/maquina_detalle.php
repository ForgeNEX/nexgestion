<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

$machineId = (int) ($_GET['id'] ?? ($_POST['machine_id'] ?? 0));
if ($machineId <= 0) {
    echo '<div class="p-4 text-red-500">ID de máquina inválido.</div>';
    return;
}

$machine = null;
try {
    $stmt = $pdo->prepare('SELECT * FROM mod_print_machines WHERE id = ?');
    $stmt->execute([$machineId]);
    $machine = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

if (!$machine) {
    echo '<div class="p-4 text-red-500">Máquina no encontrada.</div>';
    return;
}

// Fetch assigned consumables
$assigned = [];
try {
    $stmt = $pdo->prepare('
        SELECT mc.*, c.name, c.consumable_type, c.cost 
        FROM mod_print_machine_consumables mc
        JOIN mod_print_consumables c ON mc.consumable_id = c.id
        WHERE mc.machine_id = ?
        ORDER BY mc.id ASC
    ');
    $stmt->execute([$machineId]);
    $assigned = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Fetch available consumables to assign
$available = [];
try {
    $stmt = $pdo->query('SELECT * FROM mod_print_consumables ORDER BY name ASC');
    $available = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {}

// Fetch assigned inks
$assignedInks = [];
try {
    $stmt = $pdo->prepare('
        SELECT mi.*, i.name, i.color_hex, i.stock_qty, i.min_stock_qty, i.unit_code 
        FROM mod_print_machine_inks mi
        JOIN mod_print_inks i ON mi.ink_id = i.id
        WHERE mi.machine_id = ?
        ORDER BY mi.id ASC
    ');
    $stmt->execute([$machineId]);
    $assignedInks = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Fetch available inks to assign
$availableInks = [];
try {
    $stmt = $pdo->query('SELECT * FROM mod_print_inks ORDER BY name ASC');
    $availableInks = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {}

if (!function_exists('dashboard_tooltip_trigger')) {
    function dashboard_tooltip_trigger(string $message, string $placement = 'top'): string {
        $safeMessage = s($message);
        $safePlacement = s($placement);
        return '<span class="core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="' . $safeMessage . '" data-tooltip-placement="' . $safePlacement . '" aria-label="' . $safeMessage . '" tabindex="0" role="button"><span class="core-pines-tooltip-trigger__icon">?</span></span>';
    }
}
?>
<div data-module-root="imprenta_ops" class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between px-2">
        <div>
            <a href="#" hx-get="router.php?view=imprenta_ops_maquinas" hx-target="#main-content" class="text-xs font-medium text-tertiary hover:underline flex items-center gap-1 mb-2">← Volver a máquinas</a>
            <h2 class="text-2xl font-display font-semibold tracking-tight text-primary flex items-center gap-2">
                <?php echo s((string)$machine['name']); ?>
                <?php echo dashboard_tooltip_trigger('Detalle de la máquina y sus componentes vinculados (consumibles, cabezales, etc) con su vida útil en tiempo real.'); ?>
            </h2>
        </div>
        <div class="flex gap-4 items-center bg-white border border-secondary/15 rounded-lg px-4 py-2 shadow-xs">
            <div>
                <p class="text-[10px] text-secondary font-medium">CONTADOR TOTAL</p>
                <p class="text-sm font-semibold text-primary"><?php echo number_format((int)$machine['total_counter'], 0, ',', '.'); ?></p>
            </div>
            <div class="w-px h-8 bg-secondary/15"></div>
            <div>
                <p class="text-[10px] text-secondary font-medium">ESTADO</p>
                <p class="text-sm font-semibold text-primary"><?php echo s((string)$machine['status']); ?></p>
            </div>
        </div>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="rounded-md border border-secondary/20 bg-surface px-4 py-3 text-sm font-medium text-primary"><?php echo s((string) ($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/40 px-4 py-3 text-sm font-medium text-primary"><?php echo s((string) ($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2 space-y-6">
            <section class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-secondary">Estado de vida útil</p>
                        <h3 class="text-lg font-display font-semibold text-primary">Consumibles Asignados</h3>
                    </div>
                </div>
                
                <?php if ($assigned === []): ?>
                    <div class="rounded-lg border border-dashed border-secondary/25 p-6 text-sm text-secondary">
                        No hay consumibles asignados a esta máquina. Asígnalos en el panel derecho.
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($assigned as $item): 
                            $lifespan = (int)$item['expected_lifespan'];
                            $usage = (int)$item['current_usage'];
                            $progress = $lifespan > 0 ? min(100, max(0, ($usage / $lifespan) * 100)) : 0;
                            $remaining = max(0, $lifespan - $usage);
                            
                            $barColor = 'bg-green-500';
                            if ($progress > 75) $barColor = 'bg-yellow-500';
                            if ($progress > 90) $barColor = 'bg-red-500';
                        ?>
                            <div class="rounded-lg border border-secondary/15 p-4 bg-neutral/20">
                                <div class="flex justify-between items-end mb-2">
                                    <div>
                                        <p class="font-semibold text-primary"><?php echo s($item['name']); ?></p>
                                        <p class="text-[11px] text-secondary">Desgaste: <?php echo number_format($usage, 0, ',', '.'); ?> / <?php echo number_format($lifespan, 0, ',', '.'); ?> (Restan <?php echo number_format($remaining, 0, ',', '.'); ?>)</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-lg font-bold <?php echo $progress > 90 ? 'text-red-500' : 'text-primary'; ?>"><?php echo number_format($progress, 1); ?>%</p>
                                    </div>
                                </div>
                                <div class="h-2 w-full bg-secondary/20 rounded-full overflow-hidden">
                                    <div class="h-full <?php echo $barColor; ?> transition-all duration-500" style="width: <?php echo $progress; ?>%"></div>
                                </div>
                                <div class="mt-3 flex justify-end">
                                    <form hx-post="router.php?view=imprenta_ops_maquina_detalle&action=reset_consumable" hx-target="#main-content" hx-confirm="¿Resetear contador de este consumible? (Registrará como cambiado)">
                                        <input type="hidden" name="machine_id" value="<?php echo $machineId; ?>">
                                        <input type="hidden" name="mc_id" value="<?php echo (int)$item['id']; ?>">
                                        <button type="submit" class="text-xs font-medium text-tertiary hover:underline">Reiniciar (Nuevo repuesto)</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-secondary">Configuración de Tinta</p>
                        <h3 class="text-lg font-display font-semibold text-primary">Tintas Asignadas</h3>
                    </div>
                </div>
                
                <?php if ($assignedInks === []): ?>
                    <div class="rounded-lg border border-dashed border-secondary/25 p-6 text-sm text-secondary">
                        No hay tintas asignadas a esta máquina. Asígnalas en el panel derecho.
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($assignedInks as $item): 
                            $stock = (float)$item['stock_qty'];
                            $minStock = (float)$item['min_stock_qty'];
                            $isLowStock = $stock <= $minStock;
                        ?>
                            <div class="rounded-lg border border-secondary/15 p-4 bg-neutral/20 flex items-center justify-between gap-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-full border border-secondary/20 shadow-inner shrink-0" style="background-color: <?php echo htmlspecialchars($item['color_hex'] ?: '#e5e7eb'); ?>;"></div>
                                    <div>
                                        <p class="font-semibold text-primary"><?php echo s($item['name']); ?></p>
                                        <p class="text-[11px] text-secondary">Consumo: <?php echo number_format((float)$item['consumption_rate'], 4, ',', '.'); ?> <?php echo s($item['unit_code']); ?> / imp.</p>
                                    </div>
                                </div>
                                <div class="text-right flex flex-col items-end gap-2">
                                    <p class="text-xs font-medium <?php echo $isLowStock ? 'text-red-500' : 'text-primary'; ?>">
                                        Stock: <?php echo number_format($stock, 2, ',', '.'); ?> <?php echo s($item['unit_code']); ?>
                                        <?php if ($isLowStock): ?>
                                            <span class="block text-[10px]">¡Stock bajo!</span>
                                        <?php endif; ?>
                                    </p>
                                    <form hx-post="router.php?view=imprenta_ops_maquina_detalle&action=remove_ink" hx-target="#main-content" hx-confirm="¿Desvincular esta tinta de la máquina?">
                                        <input type="hidden" name="machine_id" value="<?php echo $machineId; ?>">
                                        <input type="hidden" name="mi_id" value="<?php echo (int)$item['id']; ?>">
                                        <button type="submit" class="text-xs font-medium text-red-500 hover:underline">Desvincular</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <div class="space-y-6">
            <section class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
                <div>
                    <p class="text-xs font-medium text-secondary">Gestión</p>
                    <h3 class="text-lg font-display font-semibold text-primary">Asignar Consumible</h3>
                </div>
                <form hx-post="router.php?view=imprenta_ops_maquina_detalle&action=assign_consumable" hx-target="#main-content" class="grid gap-4">
                    <input type="hidden" name="machine_id" value="<?php echo $machineId; ?>">
                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Consumible / Repuesto</span>
                        <select name="consumable_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                            <?php foreach ($available as $av): ?>
                                <option value="<?php echo (int)$av['id']; ?>"><?php echo s($av['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Vida útil estimada (uds/impresiones)</span>
                        <input type="number" min="1" name="expected_lifespan" value="50000" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>
                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Uso inicial (si aplica)</span>
                        <input type="number" min="0" name="current_usage" value="0" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>
                    <div class="flex justify-end mt-2">
                        <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">Asignar a máquina</button>
                    </div>
                </form>
            </section>

            <section class="rounded-xl border border-secondary/15 bg-surface p-5 space-y-4">
                <div>
                    <p class="text-xs font-medium text-secondary">Gestión</p>
                    <h3 class="text-lg font-display font-semibold text-primary">Asignar Tinta</h3>
                </div>
                <form hx-post="router.php?view=imprenta_ops_maquina_detalle&action=assign_ink" hx-target="#main-content" class="grid gap-4">
                    <input type="hidden" name="machine_id" value="<?php echo $machineId; ?>">
                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Tinta</span>
                        <select name="ink_id" data-core-select class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                            <?php foreach ($availableInks as $av): ?>
                                <option value="<?php echo (int)$av['id']; ?>"><?php echo s($av['name']); ?> (Stock: <?php echo number_format((float)$av['stock_qty'], 2, ',', '.'); ?> <?php echo s($av['unit_code']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="text-xs font-medium text-secondary">Tasa de consumo por imp.</span>
                        <input type="number" step="0.0001" min="0" name="consumption_rate" value="0.05" class="w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    </label>
                    <div class="flex justify-end mt-2">
                        <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white hover:opacity-90">Vincular Tinta</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>
