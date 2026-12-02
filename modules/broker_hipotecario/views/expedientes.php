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

$q             = trim($_GET['q'] ?? '');
$filtro_estado = $_GET['estado'] ?? '';
$convert_id    = (int)($_GET['convert'] ?? 0);
$expedientes   = [];
$kpis          = [];
$clients       = [];
$bancos        = [];
$notarias      = [];
$colaboradores = [];
$prefill       = [
    'simulacion_id' => null,
    'client_id' => null,
    'precio_compraventa' => null,
    'hipoteca_solicitada' => null,
    'plazo_anios' => 30,
    'notaria_id' => null,
    'inmueble_id' => null,
    'honorarios_fijos' => null,
    'honorarios_porcentaje' => null,
    'cesion_honorarios' => null,
    'notas' => '',
];

$estados = [
    'nuevo'         => ['label' => 'Nuevo',           'class' => 'bg-blue-500/10 text-blue-700 border-blue-500/30'],
    'documentacion' => ['label' => 'Documentación',   'class' => 'bg-amber-500/10 text-amber-700 border-amber-500/30'],
    'analisis'      => ['label' => 'Análisis banco',  'class' => 'bg-orange-500/10 text-orange-700 border-orange-500/30'],
    'aprobado'      => ['label' => 'Aprobado',        'class' => 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30'],
    'firma'         => ['label' => 'Firma',           'class' => 'bg-purple-500/10 text-purple-700 border-purple-500/30'],
    'cerrado'       => ['label' => 'Cerrado',         'class' => 'bg-secondary/10 text-secondary border-secondary/30'],
    'cancelado'     => ['label' => 'Cancelado',       'class' => 'bg-red-500/10 text-red-700 border-red-500/30'],
];

try {
    $kpiRows = $pdo->query('SELECT estado, COUNT(*) AS n FROM broker_expedientes GROUP BY estado')->fetchAll() ?: [];
    foreach ($kpiRows as $row) {
        $kpis[$row['estado']] = (int) $row['n'];
    }

    $conds  = ['1=1'];
    $params = [];
    if ($q !== '') {
        $conds[] = '(e.codigo LIKE ? OR c.name LIKE ?)';
        $like    = "%{$q}%";
        $params  = array_merge($params, [$like, $like]);
    }
    if ($filtro_estado !== '' && isset($estados[$filtro_estado])) {
        $conds[] = 'e.estado = ?';
        $params[] = $filtro_estado;
    }
    $where = implode(' AND ', $conds);

    $stmt = $pdo->prepare("
        SELECT e.id, e.codigo, e.estado, e.hipoteca_solicitada, e.creado_en,
               c.name   AS cliente_nombre,
               b.nombre AS banco_nombre
        FROM broker_expedientes e
        INNER JOIN clients c ON c.id = e.client_id
        LEFT  JOIN broker_bancos b ON b.id = e.banco_id
        WHERE {$where}
        ORDER BY e.creado_en DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    $expedientes = $stmt->fetchAll() ?: [];

    $clients       = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500')->fetchAll() ?: [];
    $bancos        = $pdo->query('SELECT id, nombre FROM broker_bancos WHERE activo = 1 ORDER BY nombre ASC')->fetchAll() ?: [];
    $notarias      = $pdo->query('SELECT id, nombre FROM broker_notarias ORDER BY nombre ASC')->fetchAll() ?: [];
    $colaboradores = $pdo->query("
        SELECT bc.id, COALESCE(NULLIF(p.name, ''), bc.nombre) AS nombre
        FROM broker_colaboradores bc
        LEFT JOIN prospects p ON p.id = bc.prospect_id
        WHERE bc.activo = 1
        ORDER BY nombre ASC
    ")->fetchAll() ?: [];

    if ($convert_id > 0) {
        $stSim = $pdo->prepare('
            SELECT id, precio_inmueble, hipoteca, plazo_anios, notaria_id, inmueble_id, datos_json
            FROM broker_simulaciones
            WHERE id = ?
            LIMIT 1
        ');
        $stSim->execute([$convert_id]);
        $sim = $stSim->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($sim) {
            $stTit = $pdo->prepare('
                SELECT client_id
                FROM broker_simulacion_clientes
                WHERE simulacion_id = ?
                ORDER BY es_titular DESC, id ASC
                LIMIT 1
            ');
            $stTit->execute([$convert_id]);
            $clientFromSim = (int)($stTit->fetchColumn() ?: 0);

            $prefill['simulacion_id'] = (int)$sim['id'];
            $prefill['client_id'] = $clientFromSim > 0 ? $clientFromSim : null;
            $prefill['precio_compraventa'] = (float)($sim['precio_inmueble'] ?? 0) ?: null;
            $prefill['hipoteca_solicitada'] = (float)($sim['hipoteca'] ?? 0) ?: null;
            $prefill['plazo_anios'] = (int)($sim['plazo_anios'] ?? 30) ?: 30;
            $prefill['notaria_id'] = (int)($sim['notaria_id'] ?? 0) ?: null;
            $prefill['inmueble_id'] = (int)($sim['inmueble_id'] ?? 0) ?: null;
            $prefill['notas'] = 'Creado desde simulación SIM-' . str_pad((string)$convert_id, 4, '0', STR_PAD_LEFT);

            $datos = json_decode((string)($sim['datos_json'] ?? ''), true);
            if (is_array($datos)) {
                $honFijos = (float)($datos['honorarios'] ?? $datos['honorarios_inmo'] ?? 0);
                $prefill['honorarios_fijos'] = $honFijos > 0 ? $honFijos : null;
                if (!empty($datos['precio'])) {
                    $precioBase = (float)$datos['precio'];
                    if ($precioBase > 0 && $honFijos > 0) {
                        $prefill['honorarios_porcentaje'] = round(($honFijos / $precioBase) * 100, 2);
                    }
                }
            }
        }
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar expedientes.';
    error_log('broker expedientes: ' . $e->getMessage());
}

$estadoQs = $filtro_estado ? '&estado=' . urlencode($filtro_estado) : '';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Expedientes';
    $moduleHeroDescription = 'Gestión operativa de Expedientes.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Expediente guardado correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?= s((string) $actionError) ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <button type="button" id="broker-exp-open-new"
            class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">
            + Nuevo expediente
        </button>
    </div>

    <!-- KPIs por estado (filtrables) -->
    <div class="flex flex-wrap gap-3">
        <button hx-get="router.php?view=broker_expedientes" hx-target="#main-content" hx-swap="innerHTML"
            class="bg-surface rounded-lg border px-4 py-3 text-left transition-colors hover:border-tertiary/40
                   <?= $filtro_estado === '' ? 'border-tertiary/60' : 'border-secondary/10' ?>">
            <p class="label-mono text-[10px] text-secondary mb-1">Total</p>
            <p class="text-2xl font-display font-bold text-primary"><?= array_sum($kpis) ?></p>
        </button>
        <?php foreach ($estados as $slug => $meta): ?>
            <button hx-get="router.php?view=broker_expedientes&estado=<?= $slug ?>"
                hx-target="#main-content" hx-swap="innerHTML"
                class="bg-surface rounded-lg border px-4 py-3 text-left transition-colors hover:border-tertiary/40
                       <?= $filtro_estado === $slug ? 'border-tertiary/60' : 'border-secondary/10' ?>">
                <p class="label-mono text-[10px] text-secondary mb-1"><?= $meta['label'] ?></p>
                <p class="text-2xl font-display font-bold text-primary"><?= (int) ($kpis[$slug] ?? 0) ?></p>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Búsqueda -->
    <input type="search" name="q" value="<?= s($q) ?>"
        placeholder="Buscar por código o cliente..."
        hx-get="router.php?view=broker_expedientes<?= $estadoQs ?>"
        hx-trigger="keyup changed delay:400ms"
        hx-target="#main-content" hx-swap="innerHTML"
        class="w-full md:w-80 bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">

    <!-- Modal Nuevo Expediente -->
    <div id="broker-exp-new-modal" class="<?php echo $convert_id > 0 ? '' : 'hidden '; ?>fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs">
        <div class="bg-surface border border-secondary/20 rounded-xl p-6 w-full max-w-lg shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <p class="font-display font-bold text-primary uppercase tracking-tight">Nuevo expediente</p>
                <button type="button" id="broker-exp-close-new-top"
                    class="label-mono text-[10px] text-secondary hover:text-primary">✕</button>
            </div>
            <form hx-post="router.php?view=broker_expedientes&action=save_expediente"
                  hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
                <input type="hidden" name="simulacion_id" value="<?= (int)($prefill['simulacion_id'] ?? 0) ?>">
                <input type="hidden" name="inmueble_id" value="<?= (int)($prefill['inmueble_id'] ?? 0) ?>">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Cliente *</label>
                    <select name="client_id" required
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="">Seleccionar cliente</option>
                        <?php foreach ($clients as $cl): ?>
                            <option value="<?= (int) $cl['id'] ?>" <?= ((int)$prefill['client_id'] === (int)$cl['id']) ? 'selected' : '' ?>><?= s((string) $cl['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Precio compraventa €</label>
                        <input type="number" name="precio_compraventa" step="0.01" min="0"
                            value="<?= $prefill['precio_compraventa'] !== null ? s((string)$prefill['precio_compraventa']) : '' ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Hipoteca solicitada €</label>
                        <input type="number" name="hipoteca_solicitada" step="0.01" min="0"
                            value="<?= $prefill['hipoteca_solicitada'] !== null ? s((string)$prefill['hipoteca_solicitada']) : '' ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Plazo (años)</label>
                        <input type="number" name="plazo_anios" min="1" max="40" value="<?= (int)$prefill['plazo_anios'] ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Banco</label>
                        <select name="banco_id"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="">Sin banco</option>
                            <?php foreach ($bancos as $b): ?>
                                <option value="<?= (int) $b['id'] ?>"><?= s((string) $b['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if (!empty($notarias)): ?>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Notaría</label>
                        <select name="notaria_id"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="">Sin notaría</option>
                            <?php foreach ($notarias as $not): ?>
                                <option value="<?= (int) $not['id'] ?>" <?= ((int)$prefill['notaria_id'] === (int)$not['id']) ? 'selected' : '' ?>><?= s((string) $not['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Honorarios fijos €</label>
                        <input type="number" name="honorarios_fijos" step="0.01" min="0"
                            value="<?= $prefill['honorarios_fijos'] !== null ? s((string)$prefill['honorarios_fijos']) : '' ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Honorarios %</label>
                        <input type="number" name="honorarios_porcentaje" step="0.01" min="0" max="100"
                            value="<?= $prefill['honorarios_porcentaje'] !== null ? s((string)$prefill['honorarios_porcentaje']) : '' ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Cesión honorarios %</label>
                        <input type="number" name="cesion_honorarios" step="0.01" min="0" max="100"
                            value="<?= $prefill['cesion_honorarios'] !== null ? s((string)$prefill['cesion_honorarios']) : '' ?>"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Notas</label>
                    <textarea name="notas" rows="2"
                        class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><?= s((string)$prefill['notas']) ?></textarea>
                </div>
                <?php if (!empty($colaboradores)): ?>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Colaborador</label>
                        <select name="colaborador_id"
                            class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="">Sin colaborador</option>
                            <?php foreach ($colaboradores as $col): ?>
                                <option value="<?= (int) $col['id'] ?>"><?= s((string) $col['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="flex gap-3 justify-end pt-2">
                    <button type="button" id="broker-exp-close-new-bottom"
                        class="px-4 py-2 text-sm rounded-md border border-secondary/20 text-secondary hover:text-primary">
                        Cancelar
                    </button>
                    <button type="submit"
                        class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">
                        Crear expediente
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla -->
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[720px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Código</th>
                        <th class="px-6 py-4 label-mono text-secondary">Cliente</th>
                        <th class="px-6 py-4 label-mono text-secondary">Banco</th>
                        <th class="px-6 py-4 label-mono text-secondary">Hipoteca</th>
                        <th class="px-6 py-4 label-mono text-secondary">Estado</th>
                        <th class="px-6 py-4 label-mono text-secondary">Fecha</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($expedientes)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">
                                No hay expedientes<?= $filtro_estado ? ' con estado "' . s($estados[$filtro_estado]['label']) . '"' : '' ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($expedientes as $exp): ?>
                            <?php $badge = $estados[$exp['estado']] ?? $estados['nuevo']; ?>
                            <tr class="hover:bg-neutral/20 transition-colors cursor-pointer"
                                hx-get="router.php?view=broker_expediente_detalle&id=<?= (int) $exp['id'] ?>"
                                hx-target="#main-content" hx-swap="innerHTML">
                                <td class="px-6 py-4 label-mono text-[10px] text-tertiary font-bold">
                                    <?= s((string) $exp['codigo']) ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-primary"><?= s((string) $exp['cliente_nombre']) ?></td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary">
                                    <?= $exp['banco_nombre'] ? s((string) $exp['banco_nombre']) : '—' ?>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary">
                                    <?= $exp['hipoteca_solicitada']
                                        ? number_format((float) $exp['hipoteca_solicitada'], 0, ',', '.') . ' €'
                                        : '—' ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?= $badge['class'] ?>">
                                        <?= $badge['label'] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary">
                                    <?= s(substr((string) $exp['creado_en'], 0, 10)) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
(() => {
    const modal = document.getElementById('broker-exp-new-modal');
    const openBtn = document.getElementById('broker-exp-open-new');
    const closeTop = document.getElementById('broker-exp-close-new-top');
    const closeBottom = document.getElementById('broker-exp-close-new-bottom');
    if (!modal || !openBtn) return;

    const open = () => modal.classList.remove('hidden');
    const close = () => modal.classList.add('hidden');

    openBtn.addEventListener('click', open);
    closeTop?.addEventListener('click', close);
    closeBottom?.addEventListener('click', close);
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            close();
        }
    });
    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            close();
        }
    });
})();
</script>
