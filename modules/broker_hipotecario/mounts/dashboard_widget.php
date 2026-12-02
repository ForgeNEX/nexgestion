<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$kpis = [
    'total_expedientes' => 0,
    'activos'           => 0,
    'aprobados_mes'     => 0,
    'cerrados_mes'      => 0,
];
$recientes = [];

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $isSqlite = $driver === 'sqlite';
    $monthStartExpr = $isSqlite ? "DATE('now', 'start of month')" : "DATE_FORMAT(NOW(), '%Y-%m-01')";
    $nextMonthStartExpr = $isSqlite ? "DATE('now', 'start of month', '+1 month')" : "DATE_ADD(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 1 MONTH)";

    $r = $pdo->query('SELECT COUNT(*) FROM broker_expedientes')->fetchColumn();
    $kpis['total_expedientes'] = (int) $r;

    $r = $pdo->query("SELECT COUNT(*) FROM broker_expedientes WHERE estado NOT IN ('cerrado','cancelado')")->fetchColumn();
    $kpis['activos'] = (int) $r;

    $r = $pdo->query("SELECT COUNT(*) FROM broker_expedientes WHERE estado='aprobado' AND creado_en >= {$monthStartExpr} AND creado_en < {$nextMonthStartExpr}")->fetchColumn();
    $kpis['aprobados_mes'] = (int) $r;

    $r = $pdo->query("SELECT COUNT(*) FROM broker_expedientes WHERE estado='cerrado' AND actualizado_en >= {$monthStartExpr} AND actualizado_en < {$nextMonthStartExpr}")->fetchColumn();
    $kpis['cerrados_mes'] = (int) $r;

    $sr = $pdo->query("
        SELECT e.id, e.codigo, e.estado, c.name AS cliente_nombre, e.hipoteca_solicitada
        FROM broker_expedientes e
        JOIN clients c ON c.id = e.client_id
        WHERE e.estado NOT IN ('cerrado','cancelado')
        ORDER BY e.actualizado_en DESC
        LIMIT 5
    ");
    $recientes = $sr ? $sr->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {}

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

<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Broker Hipotecario</p>
    <button hx-get="router.php?view=broker_expedientes" hx-target="#main-content"
            class="label-mono text-[9px] text-tertiary hover:text-primary">Abrir módulo</button>
</div>

<div class="grid grid-cols-2 gap-2 mb-3">
    <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Activos</p>
        <p class="text-xl font-display font-bold text-primary"><?php echo $kpis['activos']; ?></p>
    </div>
    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-emerald-700">Aprobados mes</p>
        <p class="text-xl font-display font-bold text-emerald-700"><?php echo $kpis['aprobados_mes']; ?></p>
    </div>
    <div class="rounded-md border border-blue-500/30 bg-blue-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-blue-700">Cerrados mes</p>
        <p class="text-xl font-display font-bold text-blue-700"><?php echo $kpis['cerrados_mes']; ?></p>
    </div>
    <div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Total</p>
        <p class="text-xl font-display font-bold text-primary"><?php echo $kpis['total_expedientes']; ?></p>
    </div>
</div>

<?php if (!empty($recientes)): ?>
<div class="space-y-1.5">
    <p class="label-mono text-[9px] text-tertiary mb-1">Activos recientes</p>
    <?php foreach ($recientes as $exp): ?>
    <button hx-get="router.php?view=broker_expediente_detalle&id=<?php echo $exp['id'] ?? 0; ?>"
            hx-target="#main-content"
            class="w-full flex items-center justify-between rounded border border-secondary/10 px-3 py-1.5 hover:bg-neutral/40 transition-colors">
        <div class="text-left min-w-0">
            <p class="text-xs font-semibold text-primary truncate"><?php echo s($exp['cliente_nombre']); ?></p>
            <p class="label-mono text-[9px] text-secondary"><?php echo s($exp['codigo']); ?><?php echo $exp['hipoteca_solicitada'] ? ' · €' . number_format((float)$exp['hipoteca_solicitada'], 0, ',', '.') : ''; ?></p>
        </div>
        <span class="inline-flex px-1.5 py-0.5 rounded-xs border label-mono text-[8px] ml-2 shrink-0 <?php echo $estado_exp_badge[$exp['estado']] ?? ''; ?>">
            <?php echo ucfirst($exp['estado']); ?>
        </span>
    </button>
    <?php endforeach; ?>
</div>
<?php endif; ?>
