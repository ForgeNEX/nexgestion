<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$actionOk    = $module_action_result['ok']    ?? null;
$actionError = $module_action_result['error'] ?? null;

// Notarías
$notarias = [];
try {
    $notarias = $pdo->query('SELECT * FROM broker_notarias ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $notarias = []; }

// Colaboradores
$colaboradores = [];
$crmProspects = [];
try {
    $colaboradores = $pdo->query('
        SELECT bc.*, p.name AS prospect_name, p.email AS prospect_email, p.phone AS prospect_phone
        FROM broker_colaboradores bc
        LEFT JOIN prospects p ON p.id = bc.prospect_id
        ORDER BY COALESCE(NULLIF(p.name, \'\'), bc.nombre) ASC
    ')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $colaboradores = []; }
try {
    $crmProspects = $pdo->query('SELECT id, name, email, phone FROM prospects ORDER BY name ASC LIMIT 600')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $crmProspects = []; }

// Gastos predefinidos
$gastos = [];
try {
    $gastos = $pdo->query('SELECT * FROM broker_gastos_predefinidos ORDER BY orden, nombre')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $gastos = []; }

$edit_notaria    = null;
$edit_colaborador = null;
$edit_gasto      = null;

if (!empty($_GET['edit_notaria'])) {
    foreach ($notarias as $n) {
        if ((int)$n['id'] === (int)$_GET['edit_notaria']) { $edit_notaria = $n; break; }
    }
}
if (!empty($_GET['edit_colaborador'])) {
    foreach ($colaboradores as $c) {
        if ((int)$c['id'] === (int)$_GET['edit_colaborador']) { $edit_colaborador = $c; break; }
    }
}
if (!empty($_GET['edit_gasto'])) {
    foreach ($gastos as $g) {
        if ((int)$g['id'] === (int)$_GET['edit_gasto']) { $edit_gasto = $g; break; }
    }
}
?>

<div class="p-6 space-y-8">

    <?php if ($actionOk): ?>
        <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 label-mono text-[10px] text-emerald-700">Cambios guardados.</div>
    <?php elseif ($actionError): ?>
        <div class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></div>
    <?php endif; ?>

    <h1 class="font-display text-xl font-bold text-primary tracking-tight">Configuración · Broker Hipotecario</h1>

    <!-- ── NOTARÍAS ── -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display font-bold text-primary">Notarías</h2>
            <button hx-get="router.php?view=broker_config&section=notaria" hx-target="#main-content"
                    class="label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 rounded px-3 py-1.5">
                + Nueva notaría
            </button>
        </div>

        <?php if ($edit_notaria || isset($_GET['section']) && $_GET['section'] === 'notaria'): ?>
        <div class="mb-5 border border-secondary/10 rounded-lg p-4 bg-neutral/20">
            <h3 class="label-mono text-[10px] text-secondary mb-3"><?php echo $edit_notaria ? 'Editar notaría' : 'Nueva notaría'; ?></h3>
            <form hx-post="router.php?action=save_notaria&view=broker_config" hx-target="#main-content" class="grid grid-cols-2 gap-3">
                <?php if ($edit_notaria): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$edit_notaria['id']; ?>">
                <?php endif; ?>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Nombre *</label>
                    <input type="text" name="nombre" value="<?php echo s((string)($edit_notaria['nombre'] ?? '')); ?>" required
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Localidad</label>
                    <input type="text" name="localidad" value="<?php echo s((string)($edit_notaria['localidad'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Teléfono</label>
                    <input type="text" name="telefono" value="<?php echo s((string)($edit_notaria['telefono'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Email</label>
                    <input type="email" name="email" value="<?php echo s((string)($edit_notaria['email'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div class="col-span-2">
                    <label class="label-mono text-[9px] text-secondary block mb-1">Dirección</label>
                    <input type="text" name="direccion" value="<?php echo s((string)($edit_notaria['direccion'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div class="col-span-2 flex justify-end gap-2">
                    <button type="button"
                            hx-get="router.php?view=broker_config" hx-target="#main-content"
                            class="label-mono text-[9px] text-secondary px-3 py-1.5 rounded border border-secondary/20 hover:bg-neutral">Cancelar</button>
                    <button type="submit"
                            class="label-mono text-[9px] text-white bg-primary hover:bg-primary/90 px-3 py-1.5 rounded">Guardar</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if (empty($notarias)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin notarías registradas.</p>
        <?php else: ?>
        <div class="divide-y divide-secondary/10">
            <?php foreach ($notarias as $not): ?>
            <div class="flex items-center justify-between py-3">
                <div>
                    <p class="text-sm font-semibold text-primary"><?php echo s($not['nombre']); ?></p>
                    <p class="label-mono text-[9px] text-secondary"><?php echo implode(' · ', array_filter([$not['localidad'], $not['telefono'], $not['email']])); ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <button hx-get="router.php?view=broker_config&edit_notaria=<?php echo $not['id']; ?>"
                            hx-target="#main-content"
                            class="label-mono text-[9px] text-secondary hover:text-primary">Editar</button>
                    <form hx-post="router.php?action=delete_notaria&view=broker_config" hx-target="#main-content"
                          onsubmit="return confirm('¿Eliminar notaría?')">
                        <input type="hidden" name="id" value="<?php echo $not['id']; ?>">
                        <button type="submit" class="label-mono text-[9px] text-red-600 hover:text-red-800">Eliminar</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── COLABORADORES ── -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display font-bold text-primary">Colaboradores</h2>
            <button hx-get="router.php?view=broker_config&section=colaborador" hx-target="#main-content"
                    class="label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 rounded px-3 py-1.5">
                + Nuevo colaborador
            </button>
        </div>

        <?php if ($edit_colaborador || isset($_GET['section']) && $_GET['section'] === 'colaborador'): ?>
        <div class="mb-5 border border-secondary/10 rounded-lg p-4 bg-neutral/20">
            <h3 class="label-mono text-[10px] text-secondary mb-3"><?php echo $edit_colaborador ? 'Editar colaborador' : 'Nuevo colaborador'; ?></h3>
            <form hx-post="router.php?action=save_colaborador&view=broker_config" hx-target="#main-content" class="grid grid-cols-2 gap-3">
                <?php if ($edit_colaborador): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$edit_colaborador['id']; ?>">
                <?php endif; ?>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Prospecto CRM *</label>
                    <select name="prospect_id" required
                            class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                        <option value="">Seleccionar prospecto</option>
                        <?php foreach ($crmProspects as $pros): ?>
                        <option value="<?php echo (int) $pros['id']; ?>" <?php echo ((int)($edit_colaborador['prospect_id'] ?? 0) === (int)$pros['id']) ? 'selected' : ''; ?>>
                            <?php echo s((string)($pros['name'] ?? '')); ?><?php echo !empty($pros['email']) ? ' · ' . s((string)$pros['email']) : ''; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Empresa</label>
                    <input type="text" name="empresa" value="<?php echo s((string)($edit_colaborador['empresa'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Tipo</label>
                    <select name="tipo"
                            class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                        <?php foreach (['inmobiliaria', 'comercial', 'api', 'otro'] as $tipo): ?>
                        <option value="<?php echo $tipo; ?>" <?php if (($edit_colaborador['tipo'] ?? '') === $tipo) echo 'selected'; ?>>
                            <?php echo ucfirst($tipo); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Teléfono</label>
                    <input type="text" name="telefono" value="<?php echo s((string)($edit_colaborador['telefono'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Comisión %</label>
                    <input type="number" name="comision_porcentaje" step="0.01" min="0"
                           value="<?php echo s((string)($edit_colaborador['comision_porcentaje'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Comisión fija €</label>
                    <input type="number" name="comision_fija" step="0.01" min="0"
                           value="<?php echo s((string)($edit_colaborador['comision_fija'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div class="col-span-2 flex justify-end gap-2">
                    <button type="button"
                            hx-get="router.php?view=broker_config" hx-target="#main-content"
                            class="label-mono text-[9px] text-secondary px-3 py-1.5 rounded border border-secondary/20 hover:bg-neutral">Cancelar</button>
                    <button type="submit"
                            class="label-mono text-[9px] text-white bg-primary hover:bg-primary/90 px-3 py-1.5 rounded">Guardar</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if (empty($colaboradores)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin colaboradores registrados.</p>
        <?php else: ?>
        <div class="divide-y divide-secondary/10">
            <?php foreach ($colaboradores as $col): ?>
            <div class="flex items-center justify-between py-3">
                <div>
                    <div class="flex items-center gap-2">
                        <p class="text-sm font-semibold text-primary"><?php echo s((string)($col['prospect_name'] ?? $col['nombre'])); ?></p>
                        <span class="label-mono text-[8px] bg-neutral border border-secondary/10 rounded px-1.5 py-0.5 text-secondary"><?php echo ucfirst($col['tipo']); ?></span>
                        <?php if (!$col['activo']): ?>
                            <span class="label-mono text-[8px] bg-red-500/10 border border-red-500/20 rounded px-1.5 py-0.5 text-red-600">Inactivo</span>
                        <?php endif; ?>
                    </div>
                    <p class="label-mono text-[9px] text-secondary"><?php echo implode(' · ', array_filter([$col['empresa'], ($col['prospect_phone'] ?? $col['telefono']), ($col['prospect_email'] ?? $col['email'])])); ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <button hx-get="router.php?view=broker_config&edit_colaborador=<?php echo $col['id']; ?>"
                            hx-target="#main-content"
                            class="label-mono text-[9px] text-secondary hover:text-primary">Editar</button>
                    <form hx-post="router.php?action=delete_colaborador&view=broker_config" hx-target="#main-content"
                          onsubmit="return confirm('¿Eliminar colaborador?')">
                        <input type="hidden" name="id" value="<?php echo $col['id']; ?>">
                        <button type="submit" class="label-mono text-[9px] text-red-600 hover:text-red-800">Eliminar</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <!-- ── GASTOS PREDEFINIDOS ── -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="font-display font-bold text-primary">Gastos Predefinidos</h2>
                <p class="label-mono text-[9px] text-secondary mt-0.5">Se usan en el simulador para estimar costes de compraventa.</p>
            </div>
            <button hx-get="router.php?view=broker_config&section=gasto" hx-target="#main-content"
                    class="label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 rounded px-3 py-1.5">
                + Nuevo gasto
            </button>
        </div>

        <?php if ($edit_gasto || isset($_GET['section']) && $_GET['section'] === 'gasto'): ?>
        <div class="mb-5 border border-secondary/10 rounded-lg p-4 bg-neutral/20">
            <h3 class="label-mono text-[10px] text-secondary mb-3"><?php echo $edit_gasto ? 'Editar gasto' : 'Nuevo gasto predefinido'; ?></h3>
            <form hx-post="router.php?action=save_gasto&view=broker_config" hx-target="#main-content" class="grid grid-cols-2 gap-3">
                <?php if ($edit_gasto): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$edit_gasto['id']; ?>">
                <?php endif; ?>
                <div class="col-span-2">
                    <label class="label-mono text-[9px] text-secondary block mb-1">Nombre *</label>
                    <input type="text" name="nombre" value="<?php echo s((string)($edit_gasto['nombre'] ?? '')); ?>" required
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Tipo</label>
                    <select name="tipo"
                            class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                        <option value="fijo"       <?php if (($edit_gasto['tipo'] ?? '') === 'fijo') echo 'selected'; ?>>Importe fijo (€)</option>
                        <option value="porcentaje" <?php if (($edit_gasto['tipo'] ?? '') === 'porcentaje') echo 'selected'; ?>>Porcentaje (%)</option>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Valor</label>
                    <input type="number" name="valor" step="0.0001" min="0"
                           value="<?php echo s((string)($edit_gasto['valor'] ?? '')); ?>"
                           class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                </div>
                <div>
                    <label class="label-mono text-[9px] text-secondary block mb-1">Base de cálculo</label>
                    <?php $baseGasto = (string)($edit_gasto['base'] ?? 'escrituracion'); ?>
                    <select name="base"
                            class="w-full bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden focus:border-primary/40">
                        <option value="escrituracion" <?php if ($baseGasto === 'escrituracion') echo 'selected'; ?>>Precio escrituración</option>
                        <option value="hipoteca" <?php if ($baseGasto === 'hipoteca') echo 'selected'; ?>>Hipoteca solicitada</option>
                        <option value="compraventa" <?php if ($baseGasto === 'compraventa') echo 'selected'; ?>>Precio compraventa</option>
                    </select>
                </div>
                <div class="col-span-2 flex items-center gap-3">
                    <input type="number" name="orden" min="0" value="<?php echo s((string)($edit_gasto['orden'] ?? 100)); ?>"
                           class="w-20 bg-neutral border border-secondary/20 rounded px-3 py-1.5 text-sm text-primary focus:outline-hidden">
                    <label class="label-mono text-[9px] text-secondary">Orden de visualización</label>
                </div>
                <div class="col-span-2 flex items-center gap-2">
                    <input type="hidden" name="activo" value="0">
                    <input type="checkbox" name="activo" value="1" <?php if (!isset($edit_gasto['activo']) || (int)$edit_gasto['activo'] === 1) echo 'checked'; ?>
                           class="w-4 h-4 rounded border-secondary/30 text-primary focus:ring-primary/30">
                    <label class="label-mono text-[9px] text-secondary">Activo en simulador</label>
                </div>
                <div class="col-span-2 flex justify-end gap-2">
                    <button type="button"
                            hx-get="router.php?view=broker_config" hx-target="#main-content"
                            class="label-mono text-[9px] text-secondary px-3 py-1.5 rounded border border-secondary/20 hover:bg-neutral">Cancelar</button>
                    <button type="submit"
                            class="label-mono text-[9px] text-white bg-primary hover:bg-primary/90 px-3 py-1.5 rounded">Guardar</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if (empty($gastos)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin gastos predefinidos.</p>
        <?php else: ?>
        <div class="divide-y divide-secondary/10">
            <?php foreach ($gastos as $g): ?>
            <div class="flex items-center justify-between py-3">
                <div>
                    <p class="text-sm font-semibold text-primary"><?php echo s($g['nombre']); ?></p>
                    <p class="label-mono text-[9px] text-secondary">
                        <?php echo $g['tipo'] === 'porcentaje' ? number_format((float)$g['valor'], 4) . '%' : '€' . number_format((float)$g['valor'], 2, ',', '.'); ?>
                        <?php
                            $baseLabel = 'Precio escrituración';
                            if (($g['base'] ?? 'escrituracion') === 'hipoteca') $baseLabel = 'Hipoteca solicitada';
                            if (($g['base'] ?? 'escrituracion') === 'compraventa') $baseLabel = 'Precio compraventa';
                        ?>
                        · Base: <?php echo s($baseLabel); ?>
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <button hx-get="router.php?view=broker_config&edit_gasto=<?php echo $g['id']; ?>"
                            hx-target="#main-content"
                            class="label-mono text-[9px] text-secondary hover:text-primary">Editar</button>
                    <form hx-post="router.php?action=delete_gasto&view=broker_config" hx-target="#main-content"
                          onsubmit="return confirm('¿Eliminar gasto?')">
                        <input type="hidden" name="id" value="<?php echo $g['id']; ?>">
                        <button type="submit" class="label-mono text-[9px] text-red-600 hover:text-red-800">Eliminar</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

</div>
