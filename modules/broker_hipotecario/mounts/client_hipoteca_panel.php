<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;

if ($clientId <= 0) return;

$ingresos = [];
$deudas   = [];
$sims     = [];
$exps     = [];

try {
    $si = $pdo->prepare('SELECT * FROM broker_ingresos WHERE client_id=? ORDER BY creado_en');
    $si->execute([$clientId]);
    $ingresos = $si->fetchAll(PDO::FETCH_ASSOC);

    $sd = $pdo->prepare('SELECT * FROM broker_deudas WHERE client_id=? ORDER BY creado_en');
    $sd->execute([$clientId]);
    $deudas = $sd->fetchAll(PDO::FETCH_ASSOC);

    $ss = $pdo->prepare('
        SELECT s.id, s.codigo, s.titulo, s.precio_inmueble, s.hipoteca, s.cuota_mensual, s.estado, s.creado_en
        FROM broker_simulaciones s
        JOIN broker_simulacion_clientes sc ON sc.simulacion_id = s.id
        WHERE sc.client_id = ?
        ORDER BY s.creado_en DESC
        LIMIT 10
    ');
    $ss->execute([$clientId]);
    $sims = $ss->fetchAll(PDO::FETCH_ASSOC);

    $se = $pdo->prepare('
        SELECT e.id, e.codigo, e.precio_compraventa, e.hipoteca_solicitada, e.estado, e.creado_en,
               b.nombre AS banco_nombre
        FROM broker_expedientes e
        LEFT JOIN broker_bancos b ON b.id = e.banco_id
        WHERE e.client_id = ?
        ORDER BY e.creado_en DESC
        LIMIT 10
    ');
    $se->execute([$clientId]);
    $exps = $se->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$total_ingresos = array_sum(array_column($ingresos, 'prorrateo_mensual'));
$total_deudas   = array_sum(array_column($deudas,   'cuota_mensual'));
$dti = ($total_ingresos > 0) ? round($total_deudas / $total_ingresos * 100, 1) : null;

$estado_exp_badge = [
    'nuevo'         => 'bg-sky-500/10 text-sky-700 border-sky-500/30',
    'documentacion' => 'bg-amber-500/10 text-amber-700 border-amber-500/30',
    'analisis'      => 'bg-violet-500/10 text-violet-700 border-violet-500/30',
    'aprobado'      => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30',
    'firma'         => 'bg-blue-500/10 text-blue-700 border-blue-500/30',
    'cerrado'       => 'bg-gray-500/10 text-gray-600 border-gray-500/30',
    'cancelado'     => 'bg-red-500/10 text-red-700 border-red-500/30',
];
?>

<section x-data="{ tab: 'perfil' }" class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Módulo Hipotecario</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Broker Hipotecario</h3>
        </div>
        <button hx-get="router.php?view=broker_simulador" hx-target="#main-content"
                class="label-mono text-[9px] text-tertiary hover:text-primary">Abrir módulo</button>
    </div>

    <!-- KPIs financieros -->
    <div class="grid grid-cols-3 gap-2 mb-4">
        <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
            <p class="label-mono text-[9px] text-secondary">Ingresos/mes</p>
            <p class="text-base font-display font-bold text-primary">€<?php echo number_format($total_ingresos, 0, ',', '.'); ?></p>
        </div>
        <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
            <p class="label-mono text-[9px] text-secondary">Deudas/mes</p>
            <p class="text-base font-display font-bold text-primary">€<?php echo number_format($total_deudas, 0, ',', '.'); ?></p>
        </div>
        <div class="rounded-md border <?php echo ($dti !== null && $dti > 40) ? 'border-red-500/30 bg-red-500/10' : 'border-secondary/10 bg-neutral/30'; ?> px-3 py-2">
            <p class="label-mono text-[9px] text-secondary">DTI</p>
            <p class="text-base font-display font-bold <?php echo ($dti !== null && $dti > 40) ? 'text-red-600' : 'text-emerald-600'; ?>">
                <?php echo $dti !== null ? $dti . '%' : '—'; ?>
            </p>
        </div>
    </div>

    <!-- Sub-tabs -->
    <div class="border-b border-secondary/10 mb-4">
        <nav class="flex gap-1 -mb-px">
            <?php foreach (['perfil' => 'Perfil Financiero', 'sims' => 'Simulaciones (' . count($sims) . ')', 'exps' => 'Expedientes (' . count($exps) . ')'] as $key => $label): ?>
            <button @click="tab = '<?php echo $key; ?>'"
                    :class="tab === '<?php echo $key; ?>' ? 'border-b-2 border-primary text-primary' : 'text-secondary hover:text-primary'"
                    class="label-mono text-[9px] px-3 py-2 transition-colors whitespace-nowrap">
                <?php echo $label; ?>
            </button>
            <?php endforeach; ?>
        </nav>
    </div>

    <!-- Perfil financiero -->
    <div x-show="tab === 'perfil'" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <form hx-post="router.php?view=client_detail&id=<?php echo $clientId; ?>&action=save_ingreso"
                  hx-target="#main-content"
                  class="bg-neutral/30 border border-secondary/10 rounded-md p-3 space-y-2">
                <input type="hidden" name="client_id" value="<?php echo $clientId; ?>">
                <p class="label-mono text-[9px] text-secondary">Añadir ingreso</p>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="tipo" placeholder="tipo (nomina, alquiler...)"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                    <select name="periodicidad" class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                        <option value="mensual">mensual</option>
                        <option value="anual">anual</option>
                        <option value="puntual">puntual</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="descripcion" placeholder="descripción"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                    <input type="number" name="importe" min="0.01" step="0.01" required placeholder="importe"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                </div>
                <button type="submit" class="label-mono text-[9px] text-white bg-primary rounded px-2 py-1.5">Guardar ingreso</button>
            </form>

            <form hx-post="router.php?view=client_detail&id=<?php echo $clientId; ?>&action=save_deuda"
                  hx-target="#main-content"
                  class="bg-neutral/30 border border-secondary/10 rounded-md p-3 space-y-2">
                <input type="hidden" name="client_id" value="<?php echo $clientId; ?>">
                <p class="label-mono text-[9px] text-secondary">Añadir deuda/gasto fijo</p>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="tipo" placeholder="tipo (prestamo, tarjeta...)"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                    <input type="text" name="acreedor" placeholder="acreedor"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="descripcion" placeholder="descripción"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                    <input type="number" name="cuota_mensual" min="0.01" step="0.01" required placeholder="cuota mensual"
                           class="bg-surface border border-secondary/20 rounded px-2 py-1 text-xs text-primary focus:outline-hidden">
                </div>
                <button type="submit" class="label-mono text-[9px] text-white bg-primary rounded px-2 py-1.5">Guardar deuda</button>
            </form>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Ingresos</p>
                <?php if (empty($ingresos)): ?>
                    <p class="label-mono text-[9px] text-tertiary">Sin ingresos.</p>
                <?php else: ?>
                <div class="space-y-1">
                    <?php foreach ($ingresos as $ing): ?>
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-secondary truncate"><?php echo s($ing['descripcion'] ?? $ing['tipo']); ?></span>
                        <div class="flex items-center gap-2 ml-2 shrink-0">
                            <span class="text-primary font-semibold">€<?php echo number_format((float)$ing['prorrateo_mensual'], 0, ',', '.'); ?></span>
                            <form hx-post="router.php?view=client_detail&id=<?php echo $clientId; ?>&action=delete_ingreso"
                                  hx-target="#main-content"
                                  onsubmit="return confirm('¿Eliminar ingreso?')">
                                <input type="hidden" name="id" value="<?php echo (int)$ing['id']; ?>">
                                <input type="hidden" name="client_id" value="<?php echo $clientId; ?>">
                                <button type="submit" class="label-mono text-[9px] text-red-600 hover:text-red-800">✕</button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Deudas</p>
                <?php if (empty($deudas)): ?>
                    <p class="label-mono text-[9px] text-tertiary">Sin deudas.</p>
                <?php else: ?>
                <div class="space-y-1">
                    <?php foreach ($deudas as $deu): ?>
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-secondary truncate"><?php echo s($deu['descripcion'] ?? $deu['tipo']); ?></span>
                        <div class="flex items-center gap-2 ml-2 shrink-0">
                            <span class="text-red-600 font-semibold">€<?php echo number_format((float)$deu['cuota_mensual'], 0, ',', '.'); ?></span>
                            <form hx-post="router.php?view=client_detail&id=<?php echo $clientId; ?>&action=delete_deuda"
                                  hx-target="#main-content"
                                  onsubmit="return confirm('¿Eliminar deuda?')">
                                <input type="hidden" name="id" value="<?php echo (int)$deu['id']; ?>">
                                <input type="hidden" name="client_id" value="<?php echo $clientId; ?>">
                                <button type="submit" class="label-mono text-[9px] text-red-600 hover:text-red-800">✕</button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Simulaciones -->
    <div x-show="tab === 'sims'">
        <?php if (empty($sims)): ?>
            <p class="label-mono text-[9px] text-tertiary">Sin simulaciones.</p>
        <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($sims as $sim):
                $sim_estado_cls = ['borrador' => 'text-secondary', 'validada' => 'text-emerald-700', 'convertida' => 'text-blue-700'];
            ?>
            <button hx-get="router.php?view=broker_simulacion_detalle&id=<?php echo $sim['id']; ?>"
                    hx-target="#main-content"
                    class="w-full flex items-center justify-between rounded border border-secondary/10 px-3 py-2 hover:bg-neutral/40 transition-colors">
                <div class="text-left min-w-0">
                    <p class="label-mono text-[9px] text-secondary"><?php echo s($sim['codigo']); ?></p>
                    <p class="text-xs font-semibold text-primary">€<?php echo number_format((float)$sim['hipoteca'], 0, ',', '.'); ?> · €<?php echo number_format((float)$sim['cuota_mensual'], 0, ',', '.'); ?>/mes</p>
                </div>
                <span class="label-mono text-[9px] <?php echo $sim_estado_cls[$sim['estado']] ?? 'text-secondary'; ?> ml-2 shrink-0"><?php echo ucfirst($sim['estado']); ?></span>
            </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Expedientes -->
    <div x-show="tab === 'exps'">
        <?php if (empty($exps)): ?>
            <p class="label-mono text-[9px] text-tertiary">Sin expedientes.</p>
        <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($exps as $exp): ?>
            <button hx-get="router.php?view=broker_expediente_detalle&id=<?php echo $exp['id']; ?>"
                    hx-target="#main-content"
                    class="w-full flex items-center justify-between rounded border border-secondary/10 px-3 py-2 hover:bg-neutral/40 transition-colors">
                <div class="text-left min-w-0">
                    <p class="label-mono text-[9px] text-secondary"><?php echo s($exp['codigo']); ?><?php echo $exp['banco_nombre'] ? ' · ' . s($exp['banco_nombre']) : ''; ?></p>
                    <p class="text-xs font-semibold text-primary">
                        <?php echo $exp['hipoteca_solicitada'] ? '€' . number_format((float)$exp['hipoteca_solicitada'], 0, ',', '.') : '—'; ?>
                    </p>
                </div>
                <span class="inline-flex px-1.5 py-0.5 rounded-xs border label-mono text-[8px] ml-2 shrink-0 <?php echo $estado_exp_badge[$exp['estado']] ?? ''; ?>">
                    <?php echo ucfirst($exp['estado']); ?>
                </span>
            </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>
