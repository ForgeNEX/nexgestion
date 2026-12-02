<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$sim_id = (int) ($_GET['id'] ?? 0);

if ($sim_id <= 0) {
    echo '<div class="p-8 text-center text-secondary">ID de simulación no válido.</div>';
    return;
}

$actionOk    = $module_action_result['ok']    ?? null;
$actionError = $module_action_result['error'] ?? null;

try {
    $stmt = $pdo->prepare('
        SELECT s.*,
               i.referencia AS inmueble_ref, i.direccion AS inmueble_dir,
               n.nombre AS notaria_nombre
        FROM broker_simulaciones s
        LEFT JOIN broker_inmuebles i ON i.id = s.inmueble_id
        LEFT JOIN broker_notarias n ON n.id = s.notaria_id
        WHERE s.id = ?
    ');
    $stmt->execute([$sim_id]);
    $sim = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $sim = null;
}

if (!$sim) {
    echo '<div class="p-8 text-center text-secondary">Simulación no encontrada.</div>';
    return;
}

// Titulares
$titulares = [];
try {
    $st = $pdo->prepare('
        SELECT c.id, c.name, sc.es_titular
        FROM broker_simulacion_clientes sc
        JOIN clients c ON c.id = sc.client_id
        WHERE sc.simulacion_id = ?
        ORDER BY sc.es_titular DESC, c.name ASC
    ');
    $st->execute([$sim_id]);
    $titulares = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $titulares = []; }

// Perfil financiero por titular
$perfiles = [];
foreach ($titulares as $t) {
    $cid = (int)$t['id'];
    try {
        $si = $pdo->prepare('SELECT * FROM broker_ingresos WHERE client_id=?');
        $si->execute([$cid]);
        $ing = $si->fetchAll(PDO::FETCH_ASSOC);

        $sd = $pdo->prepare('SELECT * FROM broker_deudas WHERE client_id=?');
        $sd->execute([$cid]);
        $deu = $sd->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $ing = []; $deu = []; }

    $total_ing = array_sum(array_column($ing, 'prorrateo_mensual'));
    $total_deu = array_sum(array_column($deu, 'cuota_mensual'));
    $dti       = ($total_ing > 0) ? round($total_deu / $total_ing * 100, 1) : null;

    $perfiles[$cid] = [
        'ingresos'       => $ing,
        'deudas'         => $deu,
        'total_ingresos' => $total_ing,
        'total_deudas'   => $total_deu,
        'dti'            => $dti,
    ];
}

// DTI combinado (todos los titulares)
$total_ing_comb = array_sum(array_column($perfiles, 'total_ingresos'));
$total_deu_comb = array_sum(array_column($perfiles, 'total_deudas'));
$dti_comb       = ($total_ing_comb > 0) ? round($total_deu_comb / $total_ing_comb * 100, 1) : null;

$estado_sim_meta = [
    'borrador'   => ['label' => 'Borrador',   'cls' => 'bg-gray-500/10 text-gray-600 border-gray-500/30'],
    'validada'   => ['label' => 'Validada',   'cls' => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30'],
    'convertida' => ['label' => 'Convertida', 'cls' => 'bg-blue-500/10 text-blue-700 border-blue-500/30'],
];
$estado_meta = $estado_sim_meta[$sim['estado']] ?? ['label' => $sim['estado'], 'cls' => 'bg-gray-500/10 text-gray-600 border-gray-500/30'];

$ltv = $sim['ltv'] ?? (($sim['precio_inmueble'] > 0) ? round($sim['hipoteca'] / $sim['precio_inmueble'] * 100, 1) : null);

$gastos = [];
try {
    $rawGastos = [];
    if (!empty($sim['gastos_json'])) {
        $rawGastos = json_decode((string)$sim['gastos_json'], true) ?: [];
    }
    if (empty($rawGastos) && !empty($sim['datos_json'])) {
        $datos = json_decode((string)$sim['datos_json'], true);
        if (is_array($datos) && !empty($datos['gastos']) && is_array($datos['gastos'])) {
            $rawGastos = $datos['gastos'];
        }
    }
    foreach ((array)$rawGastos as $g) {
        if (!is_array($g)) continue;
        $nombre = trim((string)($g['nombre'] ?? $g['name'] ?? 'Gasto'));
        $valor = (float)($g['valor'] ?? $g['amount'] ?? $g['importe'] ?? 0);
        if ($nombre === '' || $valor <= 0) continue;
        $gastos[] = ['nombre' => $nombre, 'valor' => $valor];
    }
} catch (Throwable $e) {
    $gastos = [];
}
$totalGastos = array_sum(array_column($gastos, 'valor'));
$costeTotal  = (float)($sim['precio_inmueble'] ?? 0) + $totalGastos;
?>

<div class="p-6 space-y-6">

    <?php if ($actionError): ?>
        <div class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></div>
    <?php endif; ?>

    <!-- Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-3 mb-1">
                <button hx-get="router.php?view=broker_simulador" hx-target="#main-content"
                        class="label-mono text-[9px] text-tertiary hover:text-primary">← Simulaciones</button>
                <span class="label-mono text-[9px] text-tertiary">·</span>
                <span class="label-mono text-[10px] text-secondary"><?php echo s($sim['codigo']); ?></span>
            </div>
            <h1 class="font-display text-2xl font-bold text-primary tracking-tight">
                <?php echo $sim['titulo'] ? s($sim['titulo']) : s($sim['codigo']); ?>
            </h1>
            <p class="label-mono text-[10px] text-secondary mt-1">
                <?php echo implode(', ', array_map(fn($t) => s($t['name']), $titulares)); ?>
            </p>
        </div>
        <div class="flex items-center gap-3">
            <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo $estado_meta['cls']; ?>">
                <?php echo $estado_meta['label']; ?>
            </span>
            <?php if ($sim['estado'] !== 'convertida'): ?>
            <button hx-get="router.php?view=broker_expedientes&convert=<?php echo $sim_id; ?>" hx-target="#main-content"
                    class="label-mono text-[9px] text-white bg-primary hover:bg-primary/90 px-3 py-1.5 rounded">
                Convertir a expediente →
            </button>
            <?php else: ?>
            <button hx-get="router.php?view=broker_expediente_detalle&id=<?php echo (int)$sim['expediente_id']; ?>" hx-target="#main-content"
                    class="label-mono text-[9px] text-blue-700 border border-blue-500/30 bg-blue-500/5 hover:bg-blue-500/10 px-3 py-1.5 rounded">
                Ver expediente →
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- KPIs -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <?php
        $kpis = [
            ['Precio Inmueble',  '€' . number_format((float)$sim['precio_inmueble'], 0, ',', '.')],
            ['Hipoteca',         '€' . number_format((float)$sim['hipoteca'], 0, ',', '.')],
            ['Plazo',            (int)$sim['plazo_anios'] . ' años'],
            ['TIN',              number_format((float)$sim['tin'], 3) . '%'],
            ['Cuota/mes',        '€' . number_format((float)$sim['cuota_mensual'], 2, ',', '.')],
        ];
        foreach ($kpis as [$label, $value]):
        ?>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1"><?php echo $label; ?></p>
            <p class="text-lg font-display font-bold text-primary"><?php echo $value; ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- LTV + DTI combinado -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">LTV</p>
            <p class="text-lg font-display font-bold <?php echo ($ltv !== null && $ltv > 80) ? 'text-amber-600' : 'text-primary'; ?>">
                <?php echo $ltv !== null ? $ltv . '%' : '—'; ?>
            </p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">DTI combinado</p>
            <p class="text-lg font-display font-bold <?php echo ($dti_comb !== null && $dti_comb > 40) ? 'text-red-600' : 'text-emerald-600'; ?>">
                <?php echo $dti_comb !== null ? $dti_comb . '%' : '—'; ?>
            </p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">Ingresos combinados</p>
            <p class="text-lg font-display font-bold text-primary">€<?php echo number_format($total_ing_comb, 0, ',', '.'); ?>/mes</p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">Deudas combinadas</p>
            <p class="text-lg font-display font-bold text-primary">€<?php echo number_format($total_deu_comb, 0, ',', '.'); ?>/mes</p>
        </div>
    </div>

    <!-- Gastos y coste -->
    <div class="bg-surface rounded-lg border border-secondary/10 p-4">
        <div class="flex items-center justify-between mb-3">
            <p class="label-mono text-[9px] text-secondary">Gastos de la simulación</p>
            <p class="label-mono text-[10px] text-primary font-bold">
                Total: €<?php echo number_format($totalGastos, 0, ',', '.'); ?>
            </p>
        </div>
        <?php if (empty($gastos)): ?>
            <p class="label-mono text-[9px] text-tertiary">No hay gastos guardados en esta simulación.</p>
        <?php else: ?>
            <div class="space-y-1">
                <?php foreach ($gastos as $g): ?>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-secondary"><?php echo s($g['nombre']); ?></span>
                        <span class="text-primary font-semibold">€<?php echo number_format((float)$g['valor'], 0, ',', '.'); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="mt-3 pt-3 border-t border-secondary/10 flex items-center justify-between">
            <p class="label-mono text-[9px] text-secondary">Coste total (precio + gastos)</p>
            <p class="text-sm font-bold text-primary">€<?php echo number_format($costeTotal, 0, ',', '.'); ?></p>
        </div>
    </div>

    <!-- Perfil financiero por titular -->
    <div class="space-y-4">
        <?php foreach ($titulares as $t):
            $cid  = (int)$t['id'];
            $perf = $perfiles[$cid];
        ?>
        <div class="bg-surface rounded-lg border border-secondary/10 p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <p class="font-semibold text-primary"><?php echo s($t['name']); ?></p>
                    <p class="label-mono text-[9px] text-secondary"><?php echo $t['es_titular'] ? 'Titular' : 'Cotitular'; ?></p>
                </div>
                <div class="flex items-center gap-4">
                    <div class="text-right">
                        <p class="label-mono text-[9px] text-secondary">Ingresos/mes</p>
                        <p class="text-sm font-bold text-primary">€<?php echo number_format($perf['total_ingresos'], 0, ',', '.'); ?></p>
                    </div>
                    <div class="text-right">
                        <p class="label-mono text-[9px] text-secondary">DTI</p>
                        <p class="text-sm font-bold <?php echo ($perf['dti'] !== null && $perf['dti'] > 40) ? 'text-red-600' : 'text-emerald-600'; ?>">
                            <?php echo $perf['dti'] !== null ? $perf['dti'] . '%' : '—'; ?>
                        </p>
                    </div>
                </div>
            </div>

            <?php if (!empty($perf['ingresos']) || !empty($perf['deudas'])): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <p class="label-mono text-[9px] text-secondary mb-2">Ingresos</p>
                    <?php if (empty($perf['ingresos'])): ?>
                        <p class="label-mono text-[9px] text-tertiary">Sin ingresos registrados.</p>
                    <?php else: ?>
                    <div class="space-y-1">
                        <?php foreach ($perf['ingresos'] as $ing): ?>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-secondary truncate"><?php echo s($ing['descripcion'] ?? $ing['tipo']); ?></span>
                            <span class="text-primary font-semibold ml-2 shrink-0">€<?php echo number_format((float)$ing['prorrateo_mensual'], 0, ',', '.'); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div>
                    <p class="label-mono text-[9px] text-secondary mb-2">Deudas</p>
                    <?php if (empty($perf['deudas'])): ?>
                        <p class="label-mono text-[9px] text-tertiary">Sin deudas registradas.</p>
                    <?php else: ?>
                    <div class="space-y-1">
                        <?php foreach ($perf['deudas'] as $deu): ?>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-secondary truncate"><?php echo s($deu['descripcion'] ?? $deu['tipo']); ?></span>
                            <span class="text-red-600 font-semibold ml-2 shrink-0">€<?php echo number_format((float)$deu['cuota_mensual'], 0, ',', '.'); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <p class="label-mono text-[9px] text-tertiary">Sin perfil financiero registrado. Añade ingresos y deudas en la
                <button hx-get="router.php?view=client_detail&id=<?php echo $cid; ?>" hx-target="#main-content"
                        class="underline hover:text-secondary">ficha del cliente</button>.
            </p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($sim['notas']): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
        <p class="label-mono text-[9px] text-secondary mb-1">Notas de la simulación</p>
        <p class="text-sm text-primary whitespace-pre-wrap"><?php echo s($sim['notas']); ?></p>
    </div>
    <?php endif; ?>

</div>
