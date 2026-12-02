<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';

$actionOk    = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk    = $module_action_result['ok']    ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$q            = trim($_GET['q'] ?? '');
$simulaciones = [];
$kpis         = ['total' => 0, 'borrador' => 0, 'validada' => 0, 'convertida' => 0];

$estadoMap = [
    'borrador'   => ['label' => 'Borrador',   'class' => 'bg-secondary/10 text-secondary border-secondary/30'],
    'validada'   => ['label' => 'Validada',   'class' => 'bg-blue-500/10 text-blue-700 border-blue-500/30'],
    'convertida' => ['label' => 'Convertida', 'class' => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30'],
];

try {
    $kpiRows = $pdo->query('SELECT estado, COUNT(*) AS n FROM broker_simulaciones GROUP BY estado')->fetchAll() ?: [];
    foreach ($kpiRows as $row) {
        $kpis[$row['estado']] = (int) $row['n'];
        $kpis['total']       += (int) $row['n'];
    }

    $where  = '1=1';
    $params = [];
    if ($q !== '') {
        $where  = '(s.codigo LIKE ? OR s.titulo LIKE ? OR c.name LIKE ?)';
        $like   = "%{$q}%";
        $params = [$like, $like, $like];
    }

    $stmt = $pdo->prepare("
        SELECT s.id, s.codigo, s.titulo, s.precio_inmueble, s.hipoteca,
               s.cuota_mensual, s.tin, s.plazo_anios, s.ltv, s.dti, s.estado, s.creado_en,
               GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ') AS titulares
        FROM broker_simulaciones s
        LEFT JOIN broker_simulacion_clientes sc ON sc.simulacion_id = s.id
        LEFT JOIN clients c ON c.id = sc.client_id
        WHERE {$where}
        GROUP BY s.id
        ORDER BY s.creado_en DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $simulaciones = $stmt->fetchAll() ?: [];

} catch (Throwable $e) {
    $actionError = 'Error al cargar simulaciones.';
    error_log('broker simulador: ' . $e->getMessage());
}

?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Simulador';
    $moduleHeroDescription = 'Gestión operativa de Simulador.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Simulación guardada.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?= s((string) $actionError) ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <button hx-get="router.php?view=broker_simulador_form" hx-target="#main-content"
                class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">
            + Nueva simulación
        </button>
    </div>

    <!-- KPIs -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Total</p>
            <p class="text-3xl font-display font-bold text-primary"><?= (int) $kpis['total'] ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Borradores</p>
            <p class="text-3xl font-display font-bold text-secondary"><?= (int) $kpis['borrador'] ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Validadas</p>
            <p class="text-3xl font-display font-bold text-blue-700"><?= (int) $kpis['validada'] ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Convertidas</p>
            <p class="text-3xl font-display font-bold text-emerald-700"><?= (int) $kpis['convertida'] ?></p>
        </article>
    </div>

    <!-- Búsqueda -->
    <input type="search" name="q" value="<?= s($q) ?>"
        placeholder="Buscar por código, título o titular..."
        hx-get="router.php?view=broker_simulador"
        hx-trigger="keyup changed delay:400ms"
        hx-target="#main-content" hx-swap="innerHTML"
        class="w-full md:w-80 bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">

    <!-- Tabla -->
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[860px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-5 py-4 label-mono text-secondary">Código</th>
                        <th class="px-5 py-4 label-mono text-secondary">Titular(es)</th>
                        <th class="px-5 py-4 label-mono text-secondary">Hipoteca</th>
                        <th class="px-5 py-4 label-mono text-secondary">Plazo / TIN</th>
                        <th class="px-5 py-4 label-mono text-secondary">Cuota</th>
                        <th class="px-5 py-4 label-mono text-secondary">LTV</th>
                        <th class="px-5 py-4 label-mono text-secondary">Estado</th>
                        <th class="px-5 py-4 label-mono text-secondary text-right">Acc.</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($simulaciones)): ?>
                        <tr>
                            <td colspan="8" class="px-5 py-10 text-center label-mono text-[10px] text-secondary">
                                No hay simulaciones. Crea la primera.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($simulaciones as $sim): ?>
                            <?php $badge = $estadoMap[$sim['estado']] ?? $estadoMap['borrador']; ?>
                            <tr class="hover:bg-neutral/20 transition-colors cursor-pointer"
                                hx-get="router.php?view=broker_simulacion_detalle&id=<?= (int) $sim['id'] ?>"
                                hx-target="#main-content" hx-swap="innerHTML">
                                <td class="px-5 py-4 label-mono text-[10px] text-tertiary font-bold">
                                    <?= s((string) $sim['codigo']) ?>
                                </td>
                                <td class="px-5 py-4 text-sm text-primary max-w-[160px] truncate">
                                    <?= s((string) ($sim['titulares'] ?: '—')) ?>
                                </td>
                                <td class="px-5 py-4 label-mono text-[10px] text-secondary">
                                    <?= $sim['hipoteca']
                                        ? number_format((float) $sim['hipoteca'], 0, ',', '.') . ' €'
                                        : '—' ?>
                                </td>
                                <td class="px-5 py-4 label-mono text-[10px] text-secondary">
                                    <?= (int) $sim['plazo_anios'] ?>a · <?= number_format((float) $sim['tin'], 2, ',', '.') ?>%
                                </td>
                                <td class="px-5 py-4 label-mono text-[10px] font-bold text-primary">
                                    <?= $sim['cuota_mensual']
                                        ? number_format((float) $sim['cuota_mensual'], 2, ',', '.') . ' €'
                                        : '—' ?>
                                </td>
                                <td class="px-5 py-4 label-mono text-[10px]
                                    <?= ($sim['ltv'] ?? 0) > 80 ? 'text-red-700' : 'text-secondary' ?>">
                                    <?= $sim['ltv'] ? number_format((float) $sim['ltv'], 1, ',', '.') . '%' : '—' ?>
                                </td>
                                <td class="px-5 py-4">
                                    <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?= $badge['class'] ?>">
                                        <?= $badge['label'] ?>
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-right" onclick="event.stopPropagation()">
                                    <div class="flex items-center justify-end gap-1">
                                        <button hx-get="router.php?view=broker_simulador_form&id=<?= (int) $sim['id'] ?>"
                                            hx-target="#main-content" hx-swap="innerHTML"
                                            class="px-2 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary">
                                            Editar
                                        </button>
                                        <form hx-post="router.php?view=broker_simulador&action=delete_simulacion"
                                              hx-target="#main-content" hx-swap="innerHTML"
                                              hx-confirm="¿Eliminar esta simulación?" class="inline">
                                            <input type="hidden" name="id" value="<?= (int) $sim['id'] ?>">
                                            <button type="submit"
                                                class="px-2 py-1 rounded-xs label-mono text-[9px] border border-red-500/20 text-red-700 hover:bg-red-500/10">
                                                ✕
                                            </button>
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
</div>
